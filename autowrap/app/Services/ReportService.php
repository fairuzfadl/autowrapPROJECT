<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\ReportPeriod;
use App\Enums\Stage;
use App\Models\Material;
use App\Models\Service;
use App\Models\User;
use App\Services\Concerns\RequiresPemilik;
use App\Support\BusinessSettings;
use App\Support\IndonesianDate;
use App\Support\Quantity;
use App\Support\Reports\Report;
use App\Support\Rupiah;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M7 Laporan operasional harian dan bulanan untuk layar S8 (FR-20, UC-16). Hanya Pemilik.
 *
 * ARTI ANGKA (keputusan desain; SDD 3.10.10 hanya membuat sketsa dan UC-16 menetapkan alur alternatif):
 *  - Pendapatan  = jumlah TOTAL nota yang LUNAS (jumlah pembayaran berhasil >= total nota), pesanan Batal
 *                  dikecualikan (UC-16 alur alternatif). Nota dicatat pada hari PELUNASANNYA, yaitu waktu bayar
 *                  pembayaran berhasil yang terakhir. Pembayaran sebagian (DP) belum dihitung sampai nota lunas.
 *                  Setiap nota masuk tepat satu hari, sehingga total bulanan = jumlah total harian bulan itu.
 *  - Jumlah mobil = pesanan Selesai atau Diambil menurut tanggal jadwal mulai (`bookings.start_at`).
 *  - Layanan terlaris = layanan dengan mobil terbanyak (seri: pendapatan lebih besar, lalu nama menurut abjad).
 *  Karena pendapatan mengikuti hari pelunasan dan mobil mengikuti hari jadwal, mobil yang selesai malam ini dan
 *  dibayar besok pagi muncul di dua hari berbeda; catatan itu ikut tampil di laporan (`notes`).
 *
 * PERIODE: [00:00, 00:00 berikutnya) menurut waktu Asia/Jakarta. Kolom DATETIME sudah berisi jam Jakarta, jadi
 * batas bulan (23:59:59 tanggal terakhir, 00:00:00 tanggal 1) tidak bergeser oleh zona waktu server basis data.
 * Laporan harian membawa grafik satu pekan (Senin-Minggu yang memuat tanggal itu, sesuai mockup S8: Sen...Min);
 * laporan bulanan membawa grafik satu titik per tanggal pada bulan itu.
 *
 * KINERJA: jumlah kueri tetap (agregat pesanan, agregat nota lunas, nama layanan, daftar stok menipis) berapa pun
 * banyaknya data; semua pengelompokan harian dan per layanan dilakukan di basis data lalu disusun di PHP.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException  pelaku bukan Pemilik aktif (403)
 *  - ValidationException     tanggal, tahun, atau bulan tidak sah (kunci: date, year, month)
 */
class ReportService
{
    use RequiresPemilik;

    public const YEAR_MIN = 2000;

    public const YEAR_MAX = 2100;

    private const DENIED = 'Hanya Pemilik yang dapat melihat laporan.';

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * Laporan satu hari. Tanggal boleh Carbon (dibaca menurut waktu Jakarta) atau teks "2026-12-07" yang ketat:
     * tanggal fiktif seperti "2026-02-31" ditolak. Hari tanpa transaksi menghasilkan laporan kosong (isEmpty()).
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException tanggal tidak sah (kunci: date)
     */
    public function daily(CarbonInterface|string $date, User $actor): Report
    {
        $this->requirePemilik($actor, self::DENIED);

        $day = $this->resolveDay($date);
        $weekStart = $day->startOfWeek(CarbonInterface::MONDAY);
        $weekEnd = $weekStart->addDays(6);

        return $this->build(
            period: ReportPeriod::Harian,
            title: 'Laporan Operasional Harian',
            periodLabel: IndonesianDate::dateWithWeekday($day),
            from: $day,
            to: $day->addDay(),
            chartFrom: $weekStart,
            chartTo: $weekStart->addDays(7),
            seriesTitle: 'Pendapatan per hari, '.IndonesianDate::date($weekStart).' s.d. '.IndonesianDate::date($weekEnd),
            selectedDay: $day,
        );
    }

    /**
     * Laporan satu bulan penuh (tanggal 1 sampai tanggal terakhir).
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException tahun di luar 2000-2100 (kunci: year) atau bulan di luar 1-12 (kunci: month)
     */
    public function monthly(int $year, int $month, User $actor): Report
    {
        $this->requirePemilik($actor, self::DENIED);

        $errors = [];
        if ($year < self::YEAR_MIN || $year > self::YEAR_MAX) {
            $errors['year'] = 'Tahun laporan harus antara '.self::YEAR_MIN.' dan '.self::YEAR_MAX.'.';
        }
        if ($month < 1 || $month > 12) {
            $errors['month'] = 'Bulan laporan harus antara 1 dan 12.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $from = CarbonImmutable::create($year, $month, 1, 0, 0, 0, TimeHelper::TIMEZONE);
        $to = $from->addMonth();

        return $this->build(
            period: ReportPeriod::Bulanan,
            title: 'Laporan Operasional Bulanan',
            periodLabel: IndonesianDate::monthYear($from),
            from: $from,
            to: $to,
            chartFrom: $from,
            chartTo: $to,
            seriesTitle: 'Pendapatan per hari, '.IndonesianDate::monthYear($from),
            selectedDay: null,
        );
    }

    private function build(
        ReportPeriod $period,
        string $title,
        string $periodLabel,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $chartFrom,
        CarbonImmutable $chartTo,
        string $seriesTitle,
        ?CarbonImmutable $selectedDay,
    ): Report {
        $bookingRows = $this->bookingRows($chartFrom, $chartTo);
        $revenueRows = $this->revenueRows($chartFrom, $chartTo);

        $firstDay = $from->format('Y-m-d');
        $lastDay = $to->subDay()->format('Y-m-d');

        $stageCounts = array_fill_keys(Stage::values(), 0);
        $carsByDay = [];
        $revenueByDay = [];
        $perService = [];
        $carCount = 0;
        $revenue = 0;
        $paidInvoices = 0;

        foreach ($bookingRows as $row) {
            $day = (string) $row->day;
            $stage = (string) $row->stage;
            $count = (int) $row->total;
            $isCar = $stage === Stage::Selesai->value || $stage === Stage::Diambil->value;

            if ($isCar) {
                $carsByDay[$day] = ($carsByDay[$day] ?? 0) + $count;
            }

            if ($day < $firstDay || $day > $lastDay) {
                continue;
            }

            if (isset($stageCounts[$stage])) {
                $stageCounts[$stage] += $count;
            }

            if ($isCar) {
                $carCount += $count;
                $serviceId = (int) $row->service_id;
                $perService[$serviceId]['cars'] = ($perService[$serviceId]['cars'] ?? 0) + $count;
            }
        }

        foreach ($revenueRows as $row) {
            $day = (string) $row->day;
            $amount = Rupiah::fromDecimal($row->revenue);

            $revenueByDay[$day] = ($revenueByDay[$day] ?? 0) + $amount;

            if ($day < $firstDay || $day > $lastDay) {
                continue;
            }

            $revenue += $amount;
            $paidInvoices += (int) $row->invoices;
            $serviceId = (int) $row->service_id;
            $perService[$serviceId]['revenue'] = ($perService[$serviceId]['revenue'] ?? 0) + $amount;
        }

        $services = $this->serviceRows($perService);

        $topService = ($services !== [] && $services[0]['cars'] > 0) ? $services[0] : null;

        return new Report(
            period: $period,
            businessName: $this->settings->businessName(),
            title: $title,
            periodLabel: $periodLabel,
            from: $from,
            to: $to,
            revenue: $revenue,
            paidInvoices: $paidInvoices,
            carCount: $carCount,
            topService: $topService,
            stageCounts: $stageCounts,
            services: $services,
            seriesTitle: $seriesTitle,
            series: $this->seriesPoints($period, $chartFrom, $chartTo, $selectedDay, $carsByDay, $revenueByDay),
            lowStock: $this->lowStockRows(),
            notes: [
                'Pendapatan dihitung dari nota yang sudah lunas menurut tanggal pelunasan. Pesanan Batal dan nota yang belum lunas tidak dihitung.',
                'Jumlah mobil dihitung dari pesanan berstatus Selesai atau Diambil menurut tanggal jadwal pengerjaan.',
            ],
            generatedAt: CarbonImmutable::now(TimeHelper::TIMEZONE),
        );
    }

    /**
     * Jumlah pesanan per (layanan, tahap, tanggal jadwal) dalam rentang. Memakai indeks `bookings.start_at`.
     *
     * @return Collection<int, object>
     */
    private function bookingRows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('bookings')
            ->selectRaw('service_id, stage, DATE(start_at) AS day, COUNT(*) AS total')
            ->where('start_at', '>=', $this->stamp($from))
            ->where('start_at', '<', $this->stamp($to))
            ->groupBy('service_id', 'stage')
            ->groupByRaw('DATE(start_at)')
            ->get();
    }

    /**
     * Total nota LUNAS yang pelunasannya jatuh dalam rentang, dikelompokkan per (tanggal pelunasan, layanan).
     *
     * Nota lunas = jumlah pembayaran berhasil >= total nota (sama dengan InvoiceBalance: sisa tagihan Rp0).
     * Tanggal pelunasan = waktu bayar terbesar di antara pembayaran berhasil nota itu (waktu dibuat bila `paid_at`
     * kosong). Pesanan Batal dikecualikan. Nota tanpa satu pun pembayaran berhasil tidak ikut (total mereka bukan
     * pendapatan; nota senilai Rp0 menyumbang Rp0 sehingga tidak berpengaruh).
     *
     * @return Collection<int, object>
     */
    private function revenueRows(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $rows = DB::select(
            <<<'SQL'
            SELECT DATE(settle.settled_at) AS day, b.service_id AS service_id,
                   SUM(i.total) AS revenue, COUNT(*) AS invoices
            FROM invoices i
            JOIN bookings b ON b.id = i.booking_id
            JOIN (
                SELECT p.invoice_id,
                       SUM(p.amount) AS paid_total,
                       MAX(COALESCE(p.paid_at, p.created_at)) AS settled_at
                FROM payments p
                WHERE p.status = ?
                GROUP BY p.invoice_id
            ) settle ON settle.invoice_id = i.id
            WHERE b.stage <> ?
              AND settle.paid_total >= i.total
              AND settle.settled_at >= ?
              AND settle.settled_at < ?
            GROUP BY DATE(settle.settled_at), b.service_id
            SQL,
            [PaymentStatus::Berhasil->value, Stage::Batal->value, $this->stamp($from), $this->stamp($to)],
        );

        return new Collection($rows);
    }

    /**
     * Baris rincian per layanan, urut terlaris: mobil terbanyak, pendapatan terbesar, nama, lalu id.
     *
     * @param  array<int, array{cars?: int, revenue?: int}>  $perService
     * @return list<array{service_id: int, name: string, cars: int, revenue: int}>
     */
    private function serviceRows(array $perService): array
    {
        if ($perService === []) {
            return [];
        }

        $names = Service::query()->whereIn('id', array_keys($perService))->pluck('name', 'id');

        $rows = [];
        foreach ($perService as $serviceId => $totals) {
            $rows[] = [
                'service_id' => $serviceId,
                'name' => (string) ($names[$serviceId] ?? 'Layanan #'.$serviceId),
                'cars' => $totals['cars'] ?? 0,
                'revenue' => $totals['revenue'] ?? 0,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$b['cars'], $b['revenue'], mb_strtolower($a['name']), $a['service_id']]
            <=> [$a['cars'], $a['revenue'], mb_strtolower($b['name']), $b['service_id']]);

        return $rows;
    }

    /**
     * Satu titik per hari pada rentang grafik.
     *
     * @param  array<string, int>  $carsByDay
     * @param  array<string, int>  $revenueByDay
     * @return list<array{date: string, label: string, full_label: string, cars: int, revenue: int, is_selected: bool}>
     */
    private function seriesPoints(
        ReportPeriod $period,
        CarbonImmutable $chartFrom,
        CarbonImmutable $chartTo,
        ?CarbonImmutable $selectedDay,
        array $carsByDay,
        array $revenueByDay,
    ): array {
        $selected = $selectedDay?->format('Y-m-d');
        $points = [];

        for ($cursor = $chartFrom; $cursor->lessThan($chartTo); $cursor = $cursor->addDay()) {
            $key = $cursor->format('Y-m-d');

            $points[] = [
                'date' => $key,
                'label' => $period === ReportPeriod::Harian ? IndonesianDate::weekdayShort($cursor) : (string) $cursor->day,
                'full_label' => IndonesianDate::dateWithWeekday($cursor),
                'cars' => $carsByDay[$key] ?? 0,
                'revenue' => $revenueByDay[$key] ?? 0,
                'is_selected' => $selected === $key,
            ];
        }

        return $points;
    }

    /**
     * Panel peringatan stok S8 (bahan di bawah batas minimum, paling kurang dulu).
     *
     * @return list<array{material_id: int, name: string, unit: string, stock: string, min_stock: string, stock_label: string, min_label: string, ratio_label: string, is_negative: bool}>
     */
    private function lowStockRows(): array
    {
        return $this->inventory->lowStockList()
            ->map(static function (Material $material): array {
                $stockLabel = Quantity::display($material->stock_qty);
                $minLabel = Quantity::display($material->min_stock);

                return [
                    'material_id' => (int) $material->id,
                    'name' => (string) $material->name,
                    'unit' => (string) $material->unit,
                    'stock' => Quantity::fromUnits(Quantity::units($material->stock_qty)),
                    'min_stock' => Quantity::fromUnits(Quantity::units($material->min_stock)),
                    'stock_label' => $stockLabel,
                    'min_label' => $minLabel,
                    'ratio_label' => $stockLabel.' / '.$minLabel,
                    'is_negative' => $material->isOverdrawn(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @throws ValidationException tanggal bukan "Y-m-d" yang nyata, atau tahunnya di luar rentang
     */
    private function resolveDay(CarbonInterface|string $date): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            $day = CarbonImmutable::instance($date)->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($date), $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $day = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, TimeHelper::TIMEZONE);
        } else {
            throw ValidationException::withMessages([
                'date' => 'Tanggal laporan tidak valid. Gunakan format tahun-bulan-tanggal, contoh 2026-12-07.',
            ]);
        }

        if ($day->year < self::YEAR_MIN || $day->year > self::YEAR_MAX) {
            throw ValidationException::withMessages([
                'date' => 'Tahun laporan harus antara '.self::YEAR_MIN.' dan '.self::YEAR_MAX.'.',
            ]);
        }

        return $day;
    }

    private function stamp(CarbonImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }
}
