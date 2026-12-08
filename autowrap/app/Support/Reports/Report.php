<?php

namespace App\Support\Reports;

use App\Enums\ReportPeriod;
use App\Enums\Stage;
use Carbon\CarbonImmutable;

/**
 * Hasil ReportService untuk layar S8 Laporan Operasional (FR-20) dan sumber TUNGGAL berkas ekspor (FR-21).
 * Layar dan ReportExporter sama-sama membaca objek ini (tables()), jadi berkas Excel/CSV selalu berisi data
 * yang sama dengan layar (UC-16 langkah 4).
 *
 * Semua uang adalah rupiah bulat (int). Semua tanggal dalam zona Asia/Jakarta. Rentang periode setengah
 * terbuka: $from (00:00, termasuk) sampai $to (00:00 hari/bulan berikutnya, tidak termasuk).
 *
 * Arti angkanya (keputusan desain, SDD 3.10.10 dan UC-16 alur alternatif):
 *  - $revenue       jumlah total nota LUNAS yang pelunasannya (pembayaran berhasil terakhir) jatuh di periode;
 *                   pesanan Batal dan nota yang belum lunas tidak dihitung. Satu nota dihitung tepat satu kali,
 *                   jadi total bulanan sama dengan jumlah total harian.
 *  - $carCount      pesanan berstatus Selesai atau Diambil yang jadwal mulainya jatuh di periode.
 *  - $topService    layanan dengan mobil terbanyak di periode (seri: pendapatan terbesar, lalu nama), null bila
 *                   belum ada mobil.
 *
 * @phpstan-type ServiceRow array{service_id: int, name: string, cars: int, revenue: int}
 * @phpstan-type SeriesPoint array{date: string, label: string, full_label: string, cars: int, revenue: int, is_selected: bool}
 * @phpstan-type StockRow array{material_id: int, name: string, unit: string, stock: string, min_stock: string, stock_label: string, min_label: string, ratio_label: string, is_negative: bool}
 */
final readonly class Report
{
    public const EMPTY_MESSAGE = 'Belum ada transaksi pada periode ini.';

    /**
     * @param  array<string, int>  $stageCounts  nilai Stage => jumlah pesanan yang jadwalnya jatuh di periode (enam tahap, semuanya ada)
     * @param  list<ServiceRow>  $services  urut dari terlaris; hanya layanan yang punya mobil atau pendapatan di periode
     * @param  ServiceRow|null  $topService
     * @param  list<SeriesPoint>  $series  satu titik per hari: bulan penuh (Bulanan) atau pekan Senin-Minggu (Harian)
     * @param  list<StockRow>  $lowStock  bahan di bawah batas minimum, paling kurang dulu
     * @param  list<string>  $notes  catatan cara hitung (tampil di bawah laporan dan di berkas)
     */
    public function __construct(
        public ReportPeriod $period,
        public string $businessName,
        public string $title,
        public string $periodLabel,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public int $revenue,
        public int $paidInvoices,
        public int $carCount,
        public ?array $topService,
        public array $stageCounts,
        public array $services,
        public string $seriesTitle,
        public array $series,
        public array $lowStock,
        public array $notes,
        public CarbonImmutable $generatedAt,
    ) {}

    /**
     * Tidak ada satu pun pesanan terjadwal dan tidak ada nota lunas di periode: layar menampilkan
     * emptyMessage() alih-alih deretan angka nol.
     */
    public function isEmpty(): bool
    {
        return $this->paidInvoices === 0 && array_sum($this->stageCounts) === 0;
    }

    public function emptyMessage(): ?string
    {
        return $this->isEmpty() ? self::EMPTY_MESSAGE : null;
    }

    /**
     * Nama layanan terlaris untuk kartu "Layanan terlaris", atau null.
     */
    public function topServiceName(): ?string
    {
        return $this->topService['name'] ?? null;
    }

    /**
     * Pendapatan tertinggi pada grafik (untuk menskalakan batang); 0 bila semua hari kosong.
     */
    public function seriesMaxRevenue(): int
    {
        return $this->series === [] ? 0 : max(array_column($this->series, 'revenue'));
    }

    /**
     * Dasar nama berkas unduhan tanpa ekstensi: "laporan-harian-2026-12-08" atau "laporan-bulanan-2026-12".
     */
    public function fileSlug(): string
    {
        return match ($this->period) {
            ReportPeriod::Harian => 'laporan-harian-'.$this->from->format('Y-m-d'),
            ReportPeriod::Bulanan => 'laporan-bulanan-'.$this->from->format('Y-m'),
        };
    }

    /**
     * Seluruh tabel rincian dalam urutan tampil/berkas: ringkasan, pendapatan per hari, rincian per layanan,
     * pesanan per tahap, peringatan stok. Inilah isi berkas ekspor (ReportExporter) dan sekaligus bahan layar.
     *
     * @return list<ReportTable>
     */
    public function tables(): array
    {
        return [
            $this->summaryTable(),
            $this->seriesTable(),
            $this->servicesTable(),
            $this->stagesTable(),
            $this->stockTable(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'period' => $this->period->value,
            'business_name' => $this->businessName,
            'title' => $this->title,
            'period_label' => $this->periodLabel,
            'from' => $this->from->format('Y-m-d H:i:s'),
            'to' => $this->to->format('Y-m-d H:i:s'),
            'revenue' => $this->revenue,
            'paid_invoices' => $this->paidInvoices,
            'car_count' => $this->carCount,
            'top_service' => $this->topService,
            'stage_counts' => $this->stageCounts,
            'services' => $this->services,
            'series_title' => $this->seriesTitle,
            'series' => $this->series,
            'low_stock' => $this->lowStock,
            'notes' => $this->notes,
            'is_empty' => $this->isEmpty(),
            'generated_at' => $this->generatedAt->format('Y-m-d H:i:s'),
            'tables' => array_map(static fn (ReportTable $table): array => $table->toArray(), $this->tables()),
        ];
    }

    private function summaryTable(): ReportTable
    {
        return new ReportTable(
            title: 'Ringkasan',
            headers: ['Periode', 'Total pendapatan (Rp)', 'Jumlah mobil', 'Nota lunas', 'Layanan terlaris'],
            rows: [[
                $this->periodLabel,
                $this->revenue,
                $this->carCount,
                $this->paidInvoices,
                $this->topServiceName() ?? '-',
            ]],
            moneyColumns: [1],
        );
    }

    private function seriesTable(): ReportTable
    {
        $rows = [];
        foreach ($this->series as $point) {
            $rows[] = [$point['full_label'], $point['cars'], $point['revenue']];
        }

        return new ReportTable(
            title: $this->seriesTitle,
            headers: ['Tanggal', 'Jumlah mobil', 'Pendapatan (Rp)'],
            rows: $rows,
            moneyColumns: [2],
        );
    }

    private function servicesTable(): ReportTable
    {
        $rows = [];
        foreach ($this->services as $service) {
            $rows[] = [$service['name'], $service['cars'], $service['revenue']];
        }

        return new ReportTable(
            title: 'Rincian per layanan',
            headers: ['Layanan', 'Jumlah mobil', 'Pendapatan (Rp)'],
            rows: $rows,
            moneyColumns: [2],
            footer: $rows === [] ? null : ['Total', $this->carCount, $this->revenue],
            emptyMessage: 'Belum ada mobil atau pembayaran pada periode ini.',
        );
    }

    private function stagesTable(): ReportTable
    {
        $rows = [];
        foreach (Stage::cases() as $stage) {
            $rows[] = [$stage->label(), $this->stageCounts[$stage->value] ?? 0];
        }

        return new ReportTable(
            title: 'Pesanan per tahap',
            headers: ['Tahap', 'Jumlah pesanan'],
            rows: $rows,
            footer: ['Total', array_sum($this->stageCounts)],
        );
    }

    private function stockTable(): ReportTable
    {
        $rows = [];
        foreach ($this->lowStock as $material) {
            $rows[] = [$material['name'], $material['unit'], $material['stock_label'], $material['min_label']];
        }

        return new ReportTable(
            title: 'Peringatan stok',
            headers: ['Bahan', 'Satuan', 'Stok', 'Batas minimum'],
            rows: $rows,
            emptyMessage: 'Tidak ada bahan di bawah batas minimum.',
        );
    }
}
