<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReportPeriod;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\ReportService;
use App\Support\BusinessSettings;
use App\Support\Rupiah;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-407: ReportService (laporan harian dan bulanan, S8)
|--------------------------------------------------------------------------
| Senin 7 Des 2026 adalah hari tes; pekan Senin-Minggu: 7-13 Des.
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    $this->reports = app(ReportService::class);
    $this->pemilik = Scenario::pemilik();
    $this->kasir = Scenario::kasir();
});

function reportService(string $name = 'Poles Body', bool $active = true): Service
{
    return Service::factory()->create(['name' => $name, 'is_active' => $active]);
}

function reportBooking(Service $service, int $price, string $start, Stage $stage = Stage::Diambil): Booking
{
    return Scenario::rawBookingAt($start, 60, ['service_id' => $service->id, 'price' => $price], $stage);
}

function reportInvoice(Booking $booking): Invoice
{
    $kasir = User::query()->where('role', 'kasir')->first() ?? Scenario::kasir();

    return app(InvoiceService::class)->issueInvoice($booking, $kasir);
}

/**
 * Catat satu pembayaran langsung ke tabel (menembus PaymentService supaya waktu bayarnya bisa diatur bebas).
 * Nominal bawaan: seluruh total nota. $paidAt null untuk pembayaran tanpa waktu bayar.
 */
function reportPay(
    Booking $booking,
    ?string $paidAt,
    ?int $amount = null,
    PaymentStatus $status = PaymentStatus::Berhasil,
    PaymentMethod $method = PaymentMethod::Tunai,
): Payment {
    $invoice = reportInvoice($booking);

    return Payment::query()->create([
        'invoice_id' => $invoice->id,
        'method' => $method,
        'amount' => $amount ?? Rupiah::fromDecimal($invoice->total),
        'status' => $status,
        'paid_at' => $paidAt === null ? null : jakarta($paidAt),
    ]);
}

/**
 * Pesanan dengan nota yang dilunasi sekaligus pada $paidAt (null = nota terbit tetapi belum dibayar).
 */
function reportSale(Service $service, int $price, string $start, ?string $paidAt, Stage $stage = Stage::Diambil): Booking
{
    $booking = reportBooking($service, $price, $start, $stage);

    if ($paidAt === null) {
        reportInvoice($booking);
    } else {
        reportPay($booking, $paidAt);
    }

    return $booking;
}

function reportActor(string $name): User
{
    return match ($name) {
        'kasir' => Scenario::kasir(),
        'teknisi' => Scenario::teknisi(),
        'pemilik nonaktif' => User::factory()->pemilik()->inactive()->create(),
    };
}

/**
 * @return list<string>
 */
function reportErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

function reportQueryCount(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

// Hak akses ---------------------------------------------------------------------------------------

it('hanya Pemilik aktif yang dapat melihat laporan harian maupun bulanan', function (string $who) {
    $actor = reportActor($who);

    expect(fn () => $this->reports->daily('2026-12-07', $actor))
        ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat melihat laporan.')
        ->and(fn () => $this->reports->monthly(2026, 12, $actor))
        ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat melihat laporan.');
})->with(['kasir', 'teknisi', 'pemilik nonaktif']);

// Pendapatan --------------------------------------------------------------------------------------

it('pendapatan harian adalah jumlah total nota lunas yang dilunasi pada hari itu', function () {
    $poles = reportService('Poles Body');
    $coating = reportService('Coating');

    reportSale($poles, 250_000, '2026-12-07 09:00', '2026-12-07 11:00');
    reportSale($coating, 1_200_000, '2026-12-07 10:00', '2026-12-07 15:30');
    reportSale($poles, 250_000, '2026-12-06 10:00', '2026-12-06 12:00');
    reportSale($poles, 250_000, '2026-12-08 10:00', '2026-12-08 12:00');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(1_450_000)
        ->and($report->paidInvoices)->toBe(2)
        ->and($report->carCount)->toBe(2);
});

it('tidak menghitung nota belum bayar, DP yang belum lunas, atau pembayaran menunggu dan gagal', function () {
    $service = reportService();

    reportSale($service, 300_000, '2026-12-07 08:00', null);

    $partial = reportBooking($service, 300_000, '2026-12-07 09:00');
    reportPay($partial, '2026-12-07 09:30', 100_000, method: PaymentMethod::Dp);

    $pending = reportBooking($service, 300_000, '2026-12-07 10:00');
    reportPay($pending, null, 300_000, PaymentStatus::Menunggu);

    $failed = reportBooking($service, 300_000, '2026-12-07 11:00');
    reportPay($failed, null, 300_000, PaymentStatus::Gagal);

    reportSale($service, 400_000, '2026-12-07 12:00', '2026-12-07 13:00');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(400_000)
        ->and($report->paidInvoices)->toBe(1)
        ->and($report->carCount)->toBe(5);
});

it('nota dicatat pada hari pelunasannya, bukan hari DP, dan hanya satu kali', function () {
    $booking = reportBooking(reportService(), 350_000, '2026-12-05 10:00');
    reportPay($booking, '2026-12-05 10:15', 100_000, method: PaymentMethod::Dp);
    reportPay($booking, '2026-12-07 16:00', 250_000);

    expect($this->reports->daily('2026-12-05', $this->pemilik)->revenue)->toBe(0)
        ->and($this->reports->daily('2026-12-06', $this->pemilik)->revenue)->toBe(0)
        ->and($this->reports->daily('2026-12-07', $this->pemilik)->revenue)->toBe(350_000)
        ->and($this->reports->daily('2026-12-07', $this->pemilik)->paidInvoices)->toBe(1)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->revenue)->toBe(350_000)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->paidInvoices)->toBe(1);
});

it('nota lunas yang dilunasi di bulan berikutnya tidak masuk bulan DP', function () {
    $booking = reportBooking(reportService(), 600_000, '2026-11-28 10:00');
    reportPay($booking, '2026-11-28 10:15', 200_000, method: PaymentMethod::Dp);
    reportPay($booking, '2026-12-02 09:00', 400_000);

    expect($this->reports->monthly(2026, 11, $this->pemilik)->revenue)->toBe(0)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->revenue)->toBe(600_000);
});

it('mengecualikan pesanan Batal walau notanya sudah lunas', function () {
    $service = reportService();
    $cancelled = reportSale($service, 500_000, '2026-12-07 10:00', '2026-12-07 11:00');
    reportSale($service, 200_000, '2026-12-07 12:00', '2026-12-07 13:00');
    $cancelled->update(['stage' => Stage::Batal]);

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(200_000)
        ->and($report->paidInvoices)->toBe(1)
        ->and($report->carCount)->toBe(1)
        ->and($report->stageCounts[Stage::Batal->value])->toBe(1)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->revenue)->toBe(200_000);
});

it('nota lunas dibayar di muka tetap pendapatan walau mobilnya belum selesai', function () {
    $service = reportService('Coating');
    reportSale($service, 300_000, '2026-12-07 14:00', '2026-12-07 09:00', Stage::Dikerjakan);

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(300_000)
        ->and($report->carCount)->toBe(0)
        ->and($report->topService)->toBeNull()
        ->and($report->services)->toBe([
            ['service_id' => $service->id, 'name' => 'Coating', 'cars' => 0, 'revenue' => 300_000],
        ]);
});

it('nota senilai Rp0 tanpa pembayaran tidak menyumbang apa pun dan tidak mengganggu', function () {
    reportSale(reportService(), 0, '2026-12-07 10:00', null);

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(0)
        ->and($report->paidInvoices)->toBe(0)
        ->and($report->carCount)->toBe(1);
});

it('pembayaran berhasil tanpa waktu bayar dicatat menurut waktu pencatatannya', function () {
    $booking = reportBooking(reportService(), 150_000, '2026-12-06 10:00');
    $payment = reportPay($booking, null, 150_000);
    DB::table('payments')->where('id', $payment->id)->update(['created_at' => '2026-12-06 15:00:00']);

    expect($this->reports->daily('2026-12-06', $this->pemilik)->revenue)->toBe(150_000)
        ->and($this->reports->daily('2026-12-07', $this->pemilik)->revenue)->toBe(0);
});

it('menjumlah total besar tanpa kehilangan ketelitian', function () {
    $service = reportService();
    foreach (['10:00', '11:00', '12:00'] as $time) {
        reportSale($service, 5_000_000_000, '2026-12-07 '.$time, '2026-12-07 '.$time);
    }

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(15_000_000_000)
        ->and($report->services[0]['revenue'])->toBe(15_000_000_000);
});

it('total bulanan sama dengan jumlah total harian bulan itu', function () {
    $poles = reportService('Poles Body');
    $coating = reportService('Coating');

    reportSale($poles, 250_000, '2026-12-01 10:00', '2026-12-01 12:00');
    reportSale($coating, 1_200_000, '2026-12-03 10:00', '2026-12-04 09:00');
    reportSale($poles, 250_000, '2026-12-15 10:00', '2026-12-15 12:00');
    reportSale($poles, 250_000, '2026-12-15 13:00', '2026-12-15 15:00');
    reportSale($coating, 900_000, '2026-12-31 10:00', '2026-12-31 23:59:59');
    reportSale($poles, 250_000, '2026-11-30 10:00', '2026-11-30 12:00');
    reportSale($poles, 250_000, '2027-01-01 10:00', '2027-01-01 12:00');

    $monthly = $this->reports->monthly(2026, 12, $this->pemilik);

    $dailyRevenue = 0;
    $dailyCars = 0;
    $dailyInvoices = 0;
    for ($day = 1; $day <= 31; $day++) {
        $daily = $this->reports->daily(sprintf('2026-12-%02d', $day), $this->pemilik);
        $dailyRevenue += $daily->revenue;
        $dailyCars += $daily->carCount;
        $dailyInvoices += $daily->paidInvoices;
    }

    expect($monthly->revenue)->toBe(2_850_000)
        ->and($dailyRevenue)->toBe($monthly->revenue)
        ->and($dailyCars)->toBe($monthly->carCount)
        ->and($dailyInvoices)->toBe($monthly->paidInvoices);
});

// Batas bulan dan zona waktu ---------------------------------------------------------------------

it('batas bulan mengikuti jam Jakarta: 23:59:59 masuk bulan itu, 00:00:00 masuk bulan berikutnya', function () {
    $service = reportService();
    reportSale($service, 100_000, '2026-11-30 10:00', '2026-11-30 23:59:59');
    reportSale($service, 200_000, '2026-12-01 10:00', '2026-12-01 00:00:00');
    reportSale($service, 400_000, '2026-12-31 10:00', '2026-12-31 23:59:59');
    reportSale($service, 800_000, '2027-01-01 10:00', '2027-01-01 00:00:00');

    expect($this->reports->monthly(2026, 11, $this->pemilik)->revenue)->toBe(100_000)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->revenue)->toBe(600_000)
        ->and($this->reports->monthly(2027, 1, $this->pemilik)->revenue)->toBe(800_000)
        ->and($this->reports->daily('2026-11-30', $this->pemilik)->revenue)->toBe(100_000)
        ->and($this->reports->daily('2026-12-01', $this->pemilik)->revenue)->toBe(200_000);
});

it('jadwal pukul 23:30 dan 00:00 jatuh ke hari dan bulan yang benar untuk jumlah mobil', function () {
    $service = reportService();
    reportBooking($service, 100_000, '2026-11-30 23:30');
    reportBooking($service, 100_000, '2026-12-01 00:00');
    reportBooking($service, 100_000, '2026-12-31 23:30');
    reportBooking($service, 100_000, '2027-01-01 00:00');

    expect($this->reports->monthly(2026, 11, $this->pemilik)->carCount)->toBe(1)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->carCount)->toBe(2)
        ->and($this->reports->monthly(2027, 1, $this->pemilik)->carCount)->toBe(1)
        ->and($this->reports->daily('2026-12-01', $this->pemilik)->carCount)->toBe(1)
        ->and($this->reports->daily('2026-11-30', $this->pemilik)->carCount)->toBe(1);
});

it('pembayaran pukul 00:30 WIB tanggal 1 masuk bulan itu walau masih tanggal sebelumnya di UTC', function () {
    $booking = reportBooking(reportService(), 300_000, '2026-12-01 08:00', Stage::Selesai);
    $invoice = reportInvoice($booking);

    // 00:30 WIB 1 Des = 17:30 UTC 30 Nov.
    $this->travelTo(jakarta('2026-12-01 00:30:00'));
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Tunai, 300_000, $this->kasir);

    expect(DB::table('payments')->value('paid_at'))->toBe('2026-12-01 00:30:00')
        ->and($this->reports->monthly(2026, 11, $this->pemilik)->revenue)->toBe(0)
        ->and($this->reports->monthly(2026, 12, $this->pemilik)->revenue)->toBe(300_000)
        ->and($this->reports->daily('2026-11-30', $this->pemilik)->revenue)->toBe(0)
        ->and($this->reports->daily('2026-12-01', $this->pemilik)->revenue)->toBe(300_000);
});

it('tanggal Carbon dari zona lain dibaca menurut waktu Jakarta', function () {
    reportSale(reportService(), 300_000, '2026-12-08 10:00', '2026-12-08 11:00');

    // 20:00 UTC 7 Des = 03:00 WIB 8 Des.
    $report = $this->reports->daily(CarbonImmutable::parse('2026-12-07 20:00:00', 'UTC'), $this->pemilik);

    expect($report->from->format('Y-m-d H:i:s'))->toBe('2026-12-08 00:00:00')
        ->and($report->revenue)->toBe(300_000)
        ->and($report->periodLabel)->toBe('Selasa, 8 Des 2026');
});

// Jumlah mobil dan tahap -------------------------------------------------------------------------

it('jumlah mobil hanya menghitung pesanan Selesai dan Diambil menurut tanggal jadwal', function () {
    $service = reportService();
    foreach (Stage::cases() as $stage) {
        reportBooking($service, 100_000, '2026-12-07 10:00', $stage);
    }
    reportBooking($service, 100_000, '2026-12-06 23:30');
    reportBooking($service, 100_000, '2026-12-08 00:00');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->carCount)->toBe(2)
        ->and($report->stageCounts)->toBe([
            'menunggu' => 1, 'dikerjakan' => 1, 'qc' => 1, 'selesai' => 1, 'diambil' => 1, 'batal' => 1,
        ]);
});

it('rincian tahap selalu memuat keenam tahap, nol bila kosong', function () {
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect(array_keys($report->stageCounts))->toBe(Stage::values())
        ->and(array_sum($report->stageCounts))->toBe(0);
});

// Layanan terlaris --------------------------------------------------------------------------------

it('layanan terlaris: mobil terbanyak, lalu pendapatan terbesar, lalu nama', function () {
    $poles = reportService('Poles Body');
    $coating = reportService('Coating');
    $wax = reportService('Wax');

    foreach (['08:00', '09:00', '10:00'] as $time) {
        reportSale($poles, 250_000, '2026-12-07 '.$time, '2026-12-07 '.$time);
        reportSale($wax, 100_000, '2026-12-07 '.$time, '2026-12-07 '.$time);
    }
    reportSale($coating, 1_500_000, '2026-12-07 11:00', '2026-12-07 11:00');
    reportSale($coating, 1_500_000, '2026-12-07 12:00', '2026-12-07 12:00');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect(array_column($report->services, 'name'))->toBe(['Poles Body', 'Wax', 'Coating'])
        ->and($report->topService)->toBe(['service_id' => $poles->id, 'name' => 'Poles Body', 'cars' => 3, 'revenue' => 750_000])
        ->and($report->topServiceName())->toBe('Poles Body')
        ->and(array_sum(array_column($report->services, 'cars')))->toBe($report->carCount)
        ->and(array_sum(array_column($report->services, 'revenue')))->toBe($report->revenue)
        ->and($report->revenue)->toBe(4_050_000);
});

it('layanan dengan mobil dan pendapatan sama diurutkan menurut nama tanpa membedakan huruf besar kecil', function () {
    $zebra = reportService('Zebra');
    $alfa = reportService('alfa');
    reportSale($zebra, 100_000, '2026-12-07 10:00', '2026-12-07 10:00');
    reportSale($alfa, 100_000, '2026-12-07 11:00', '2026-12-07 11:00');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect(array_column($report->services, 'name'))->toBe(['alfa', 'Zebra'])
        ->and($report->topServiceName())->toBe('alfa');
});

it('layanan terlaris kosong bila tidak ada mobil pada periode walau ada pendapatan', function () {
    // Mobil dikerjakan kemarin, dibayar hari ini.
    reportSale(reportService('Coating'), 400_000, '2026-12-06 10:00', '2026-12-07 09:00');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->revenue)->toBe(400_000)
        ->and($report->carCount)->toBe(0)
        ->and($report->topService)->toBeNull()
        ->and($report->topServiceName())->toBeNull()
        ->and($report->isEmpty())->toBeFalse();
});

it('layanan nonaktif yang pernah terpakai tetap tampil di laporan', function () {
    $old = reportService('Layanan lama', active: false);
    reportSale($old, 120_000, '2026-12-07 10:00', '2026-12-07 10:30');

    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($report->topServiceName())->toBe('Layanan lama')
        ->and($report->revenue)->toBe(120_000);
});

// Grafik ------------------------------------------------------------------------------------------

it('grafik harian memuat pekan Senin-Minggu yang memuat tanggal itu dan menandai hari terpilih', function () {
    $service = reportService();
    reportSale($service, 100_000, '2026-12-07 10:00', '2026-12-07 10:00');
    reportSale($service, 200_000, '2026-12-09 10:00', '2026-12-09 10:00');
    reportSale($service, 300_000, '2026-12-09 12:00', '2026-12-09 12:00');
    reportSale($service, 400_000, '2026-12-13 10:00', '2026-12-13 10:00');
    reportSale($service, 999_000, '2026-12-06 10:00', '2026-12-06 10:00');
    reportSale($service, 888_000, '2026-12-14 10:00', '2026-12-14 10:00');

    $report = $this->reports->daily('2026-12-09', $this->pemilik);

    expect(array_column($report->series, 'label'))->toBe(['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'])
        ->and(array_column($report->series, 'date'))->toBe([
            '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13',
        ])
        ->and(array_column($report->series, 'revenue'))->toBe([100_000, 0, 500_000, 0, 0, 0, 400_000])
        ->and(array_column($report->series, 'cars'))->toBe([1, 0, 2, 0, 0, 0, 1])
        ->and(array_column($report->series, 'is_selected'))->toBe([false, false, true, false, false, false, false])
        ->and($report->series[2]['full_label'])->toBe('Rabu, 9 Des 2026')
        ->and($report->seriesTitle)->toBe('Pendapatan per hari, 7 Des 2026 s.d. 13 Des 2026')
        ->and($report->seriesMaxRevenue())->toBe(500_000)
        ->and($report->revenue)->toBe(500_000)
        ->and($report->carCount)->toBe(2);
});

it('hari terpilih pada grafik harian sama dengan kartu ringkasan', function () {
    $service = reportService();
    reportSale($service, 250_000, '2026-12-08 10:00', '2026-12-08 12:00');
    reportSale($service, 150_000, '2026-12-08 13:00', '2026-12-08 14:00');

    $report = $this->reports->daily('2026-12-08', $this->pemilik);
    $selected = collect($report->series)->firstWhere('is_selected', true);

    expect($selected['revenue'])->toBe($report->revenue)
        ->and($selected['cars'])->toBe($report->carCount)
        ->and(collect($report->series)->where('is_selected', true))->toHaveCount(1);
});

it('pekan grafik untuk hari Minggu berakhir pada hari itu, bukan pekan berikutnya', function () {
    $report = $this->reports->daily('2026-12-13', $this->pemilik);

    expect($report->series[0]['date'])->toBe('2026-12-07')
        ->and($report->series[6]['date'])->toBe('2026-12-13')
        ->and($report->series[6]['is_selected'])->toBeTrue();
});

it('pekan grafik boleh melintasi pergantian bulan dan tahun', function () {
    $cross = $this->reports->daily('2026-12-02', $this->pemilik);
    $year = $this->reports->daily('2026-12-31', $this->pemilik);

    expect($cross->series[0]['date'])->toBe('2026-11-30')
        ->and($cross->series[6]['date'])->toBe('2026-12-06')
        ->and($cross->seriesTitle)->toBe('Pendapatan per hari, 30 Nov 2026 s.d. 6 Des 2026')
        ->and($year->series[0]['date'])->toBe('2026-12-28')
        ->and($year->series[6]['date'])->toBe('2027-01-03');
});

it('grafik bulanan memuat satu titik per tanggal dan jumlahnya sama dengan kartu', function () {
    $service = reportService();
    reportSale($service, 250_000, '2026-12-01 10:00', '2026-12-01 12:00');
    reportSale($service, 300_000, '2026-12-15 10:00', '2026-12-15 12:00');
    reportSale($service, 450_000, '2026-12-31 10:00', '2026-12-31 12:00');

    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    expect($report->series)->toHaveCount(31)
        ->and($report->series[0])->toBe([
            'date' => '2026-12-01', 'label' => '1', 'full_label' => 'Selasa, 1 Des 2026',
            'cars' => 1, 'revenue' => 250_000, 'is_selected' => false,
        ])
        ->and($report->series[30]['label'])->toBe('31')
        ->and($report->series[14]['revenue'])->toBe(300_000)
        ->and(array_sum(array_column($report->series, 'revenue')))->toBe($report->revenue)
        ->and(array_sum(array_column($report->series, 'cars')))->toBe($report->carCount)
        ->and(collect($report->series)->where('is_selected', true))->toHaveCount(0)
        ->and($report->seriesTitle)->toBe('Pendapatan per hari, Desember 2026');
});

it('panjang grafik bulanan mengikuti jumlah hari bulan itu, termasuk Februari kabisat', function (int $year, int $month, int $days) {
    expect($this->reports->monthly($year, $month, $this->pemilik)->series)->toHaveCount($days);
})->with([
    'Januari 2026' => [2026, 1, 31],
    'Februari 2026' => [2026, 2, 28],
    'Februari 2028 (kabisat)' => [2028, 2, 29],
    'April 2026' => [2026, 4, 30],
    'Desember 2026' => [2026, 12, 31],
]);

// Laporan kosong ----------------------------------------------------------------------------------

it('periode tanpa transaksi menghasilkan laporan kosong dengan pesan, bukan galat', function () {
    $daily = $this->reports->daily('2026-12-07', $this->pemilik);
    $monthly = $this->reports->monthly(2026, 12, $this->pemilik);

    foreach ([$daily, $monthly] as $report) {
        expect($report->isEmpty())->toBeTrue()
            ->and($report->emptyMessage())->toBe('Belum ada transaksi pada periode ini.')
            ->and($report->revenue)->toBe(0)
            ->and($report->paidInvoices)->toBe(0)
            ->and($report->carCount)->toBe(0)
            ->and($report->topService)->toBeNull()
            ->and($report->services)->toBe([])
            ->and($report->seriesMaxRevenue())->toBe(0)
            ->and(array_sum(array_column($report->series, 'revenue')))->toBe(0);
    }
});

it('laporan tidak kosong bila hanya ada pesanan terjadwal atau hanya ada pelunasan', function () {
    $service = reportService();
    reportBooking($service, 100_000, '2026-12-07 10:00', Stage::Menunggu);
    reportSale($service, 100_000, '2026-11-20 10:00', '2026-12-09 10:00');

    $bookingsOnly = $this->reports->daily('2026-12-07', $this->pemilik);
    $paymentOnly = $this->reports->daily('2026-12-09', $this->pemilik);

    expect($bookingsOnly->isEmpty())->toBeFalse()
        ->and($bookingsOnly->emptyMessage())->toBeNull()
        ->and($bookingsOnly->carCount)->toBe(0)
        ->and($paymentOnly->isEmpty())->toBeFalse()
        ->and($paymentOnly->revenue)->toBe(100_000);
});

// Peringatan stok ---------------------------------------------------------------------------------

it('panel stok memuat bahan di bawah batas minimum, paling kurang dulu, dan menandai saldo minus', function () {
    Material::factory()->create(['name' => 'Wax premium', 'unit' => 'pcs', 'stock_qty' => 2, 'min_stock' => 5]);
    Material::factory()->create(['name' => 'Coating ceramic', 'unit' => 'botol', 'stock_qty' => 1, 'min_stock' => 3]);
    Material::factory()->create(['name' => 'Microfiber', 'unit' => 'pcs', 'stock_qty' => 4, 'min_stock' => 10]);
    Material::factory()->create(['name' => 'Sabun', 'unit' => 'ml', 'stock_qty' => 5000, 'min_stock' => 1000]);
    Material::factory()->create(['name' => 'Polish', 'unit' => 'gram', 'stock_qty' => '-3.50', 'min_stock' => 100]);
    Material::factory()->create(['name' => 'Pas batas', 'unit' => 'pcs', 'stock_qty' => 5, 'min_stock' => 5]);

    $report = $this->reports->daily('2026-12-07', $this->pemilik);
    $byName = collect($report->lowStock)->keyBy('name');

    expect(array_column($report->lowStock, 'name'))->toBe(['Polish', 'Microfiber', 'Wax premium', 'Coating ceramic'])
        ->and($byName['Wax premium'])->toMatchArray([
            'unit' => 'pcs', 'stock' => '2.00', 'min_stock' => '5.00',
            'stock_label' => '2', 'min_label' => '5', 'ratio_label' => '2 / 5', 'is_negative' => false,
        ])
        ->and($byName['Polish'])->toMatchArray([
            'stock' => '-3.50', 'stock_label' => '-3,5', 'ratio_label' => '-3,5 / 100', 'is_negative' => true,
        ]);
});

it('panel stok kosong bila semua bahan di atas batas minimum', function () {
    Material::factory()->create(['name' => 'Sabun', 'stock_qty' => 5000, 'min_stock' => 1000]);

    expect($this->reports->daily('2026-12-07', $this->pemilik)->lowStock)->toBe([]);
});

// Masukan tidak sah -------------------------------------------------------------------------------

it('menolak tanggal laporan yang bukan tanggal nyata', function (string $date) {
    expect(reportErrorKeys(fn () => $this->reports->daily($date, $this->pemilik)))->toBe(['date']);
})->with(['2026-02-31', '2026-13-01', 'kemarin', '2026-1-5', '', '07-12-2026', '2026-12-07 10:00', '1999-12-31', '2101-01-01']);

it('menolak bulan dan tahun laporan di luar rentang', function () {
    expect(reportErrorKeys(fn () => $this->reports->monthly(2026, 13, $this->pemilik)))->toBe(['month'])
        ->and(reportErrorKeys(fn () => $this->reports->monthly(2026, 0, $this->pemilik)))->toBe(['month'])
        ->and(reportErrorKeys(fn () => $this->reports->monthly(1999, 5, $this->pemilik)))->toBe(['year'])
        ->and(reportErrorKeys(fn () => $this->reports->monthly(2101, 5, $this->pemilik)))->toBe(['year'])
        ->and(reportErrorKeys(fn () => $this->reports->monthly(1999, 13, $this->pemilik)))->toBe(['year', 'month']);
});

it('menerima tanggal teks dengan spasi di tepi dan batas tahun yang sah', function () {
    expect($this->reports->daily(' 2026-12-07 ', $this->pemilik)->periodLabel)->toBe('Senin, 7 Des 2026')
        ->and($this->reports->daily('2000-01-01', $this->pemilik)->isEmpty())->toBeTrue()
        ->and($this->reports->daily('2100-12-31', $this->pemilik)->isEmpty())->toBeTrue()
        ->and($this->reports->monthly(2000, 1, $this->pemilik)->isEmpty())->toBeTrue()
        ->and($this->reports->monthly(2100, 12, $this->pemilik)->isEmpty())->toBeTrue();
});

// Bentuk hasil ------------------------------------------------------------------------------------

it('melaporkan jenis, judul, label, dan rentang periode', function () {
    $daily = $this->reports->daily('2026-12-07', $this->pemilik);
    $monthly = $this->reports->monthly(2026, 12, $this->pemilik);

    expect($daily->period)->toBe(ReportPeriod::Harian)
        ->and($daily->title)->toBe('Laporan Operasional Harian')
        ->and($daily->periodLabel)->toBe('Senin, 7 Des 2026')
        ->and($daily->from->format('Y-m-d H:i:s'))->toBe('2026-12-07 00:00:00')
        ->and($daily->to->format('Y-m-d H:i:s'))->toBe('2026-12-08 00:00:00')
        ->and($daily->fileSlug())->toBe('laporan-harian-2026-12-07')
        ->and($monthly->period)->toBe(ReportPeriod::Bulanan)
        ->and($monthly->title)->toBe('Laporan Operasional Bulanan')
        ->and($monthly->periodLabel)->toBe('Desember 2026')
        ->and($monthly->from->format('Y-m-d H:i:s'))->toBe('2026-12-01 00:00:00')
        ->and($monthly->to->format('Y-m-d H:i:s'))->toBe('2027-01-01 00:00:00')
        ->and($monthly->fileSlug())->toBe('laporan-bulanan-2026-12')
        ->and($daily->generatedAt->format('Y-m-d H:i:s'))->toBe('2026-12-07 10:00:00')
        ->and($daily->businessName)->toBe('317 Autowrap')
        ->and($daily->notes)->toHaveCount(2);
});

it('nama usaha laporan mengikuti pengaturan', function () {
    app(BusinessSettings::class)->set('business_name', 'Bengkel Uji');

    expect($this->reports->daily('2026-12-07', $this->pemilik)->businessName)->toBe('Bengkel Uji');
});

it('tabel ekspor disusun dari data laporan yang sama dengan layar', function () {
    $poles = reportService('Poles Body');
    $coating = reportService('Coating');
    reportSale($poles, 250_000, '2026-12-07 10:00', '2026-12-07 11:00');
    reportSale($coating, 1_200_000, '2026-12-07 12:00', '2026-12-07 15:00');
    reportBooking($poles, 250_000, '2026-12-07 16:00', Stage::Batal);
    Material::factory()->create(['name' => 'Wax premium', 'unit' => 'pcs', 'stock_qty' => 2, 'min_stock' => 5]);

    $report = $this->reports->daily('2026-12-07', $this->pemilik);
    $tables = collect($report->tables())->keyBy(fn ($table) => $table->title);

    expect($tables->keys()->all())->toBe([
        'Ringkasan',
        'Pendapatan per hari, 7 Des 2026 s.d. 13 Des 2026',
        'Rincian per layanan',
        'Pesanan per tahap',
        'Peringatan stok',
    ]);

    $summary = $tables['Ringkasan'];
    expect($summary->headers)->toBe(['Periode', 'Total pendapatan (Rp)', 'Jumlah mobil', 'Nota lunas', 'Layanan terlaris'])
        ->and($summary->rows)->toBe([['Senin, 7 Des 2026', 1_450_000, 2, 2, 'Coating']])
        ->and($summary->moneyColumns)->toBe([1]);

    $services = $tables['Rincian per layanan'];
    expect($services->rows)->toBe([['Coating', 1, 1_200_000], ['Poles Body', 1, 250_000]])
        ->and($services->footer)->toBe(['Total', 2, 1_450_000])
        ->and($services->moneyColumns)->toBe([2]);

    $series = $tables['Pendapatan per hari, 7 Des 2026 s.d. 13 Des 2026'];
    expect($series->rows[0])->toBe(['Senin, 7 Des 2026', 2, 1_450_000])
        ->and($series->rows)->toHaveCount(7);

    $stages = $tables['Pesanan per tahap'];
    expect($stages->rows)->toBe([
        ['Menunggu', 0], ['Dikerjakan', 0], ['Pemeriksaan akhir (QC)', 0], ['Selesai', 0], ['Diambil', 2], ['Batal', 1],
    ])->and($stages->footer)->toBe(['Total', 3]);

    $stock = $tables['Peringatan stok'];
    expect($stock->headers)->toBe(['Bahan', 'Satuan', 'Stok', 'Batas minimum'])
        ->and($stock->rows)->toBe([['Wax premium', 'pcs', '2', '5']]);
});

it('tabel tanpa baris membawa pesan pengganti dan tanpa baris total layanan', function () {
    $report = $this->reports->daily('2026-12-07', $this->pemilik);
    $tables = collect($report->tables())->keyBy(fn ($table) => $table->title);

    expect($tables['Rincian per layanan']->isEmpty())->toBeTrue()
        ->and($tables['Rincian per layanan']->footer)->toBeNull()
        ->and($tables['Rincian per layanan']->emptyMessage)->toBe('Belum ada mobil atau pembayaran pada periode ini.')
        ->and($tables['Peringatan stok']->isEmpty())->toBeTrue()
        ->and($tables['Peringatan stok']->emptyMessage)->toBe('Tidak ada bahan di bawah batas minimum.');
});

it('laporan dapat diserialisasi ke JSON untuk layar', function () {
    reportSale(reportService(), 250_000, '2026-12-07 10:00', '2026-12-07 11:00');

    $array = $this->reports->daily('2026-12-07', $this->pemilik)->toArray();

    expect(json_encode($array))->toBeString()
        ->and($array['revenue'])->toBe(250_000)
        ->and($array['period'])->toBe('harian')
        ->and($array['is_empty'])->toBeFalse()
        ->and($array['tables'])->toHaveCount(5)
        ->and($array['from'])->toBe('2026-12-07 00:00:00');
});

// Kinerja -----------------------------------------------------------------------------------------

it('jumlah kueri tetap berapa pun banyaknya data', function () {
    $services = [reportService('A'), reportService('B'), reportService('C')];
    Material::factory()->create(['name' => 'Wax', 'stock_qty' => 1, 'min_stock' => 5]);

    reportSale($services[0], 100_000, '2026-12-07 08:00', '2026-12-07 09:00');
    $this->reports->daily('2026-12-07', $this->pemilik); // menghangatkan cache pengaturan

    $dailySmall = reportQueryCount(fn () => $this->reports->daily('2026-12-07', $this->pemilik));
    $monthlySmall = reportQueryCount(fn () => $this->reports->monthly(2026, 12, $this->pemilik));

    for ($i = 0; $i < 30; $i++) {
        $day = sprintf('2026-12-%02d', 1 + ($i % 28));
        reportSale($services[$i % 3], 50_000 + $i, $day.' 10:00', $day.' 11:00');
        Material::factory()->create(['name' => 'Bahan '.$i, 'stock_qty' => 0, 'min_stock' => 5]);
    }

    $dailyLarge = reportQueryCount(fn () => $this->reports->daily('2026-12-07', $this->pemilik));
    $monthlyLarge = reportQueryCount(fn () => $this->reports->monthly(2026, 12, $this->pemilik));

    expect($dailyLarge)->toBe($dailySmall)
        ->and($monthlyLarge)->toBe($monthlySmall)
        ->and($dailySmall)->toBeLessThanOrEqual(4)
        ->and($monthlySmall)->toBeLessThanOrEqual(4);
});
