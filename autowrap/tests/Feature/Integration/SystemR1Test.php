<?php

use App\Contracts\DatabaseDumper;
use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\ClaimStatus;
use App\Enums\InvoiceStatus;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PhotoType;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\MasterDataRuleViolation;
use App\Exceptions\SlotTakenException;
use App\Exceptions\StageTransitionNotAllowed;
use App\Jobs\BackupJob;
use App\Jobs\ReminderJob;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\BookingSlot;
use App\Models\BookingStageLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warranty;
use App\Services\AvailabilityService;
use App\Services\BackupService;
use App\Services\BookingService;
use App\Services\BusinessSettingsService;
use App\Services\CalendarService;
use App\Services\CustomerService;
use App\Services\InventoryService;
use App\Services\InvoiceService;
use App\Services\MaterialService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\QueueService;
use App\Services\ReminderService;
use App\Services\ReportExporter;
use App\Services\ReportService;
use App\Services\ServiceCatalogService;
use App\Services\UserService;
use App\Services\WarrantyService;
use App\Services\WorkAreaService;
use App\Support\Backup\BackupCipher;
use App\Support\Quantity;
use App\Support\Reports\CsvWriter;
use App\Support\Reports\Report;
use App\Support\Reports\ReportSheet;
use App\Support\Reports\SheetRow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;
use Tests\Unit\Support\Backup\BackupTestKit;
use Tests\Unit\Support\Backup\FakeDatabaseDumper;
use Tests\Unit\Support\Spreadsheet\XlsxReader;

/*
|--------------------------------------------------------------------------
| T-413: pengujian sistem rilis R1 (UC-01 s.d. UC-17, kecuali UC-06 dan UC-07 yang masuk R4)
|--------------------------------------------------------------------------
|
| Berbeda dari tes unit dan tes per layar, tes ini menjalankan SELURUH sistem sebagai satu bengkel yang bekerja:
|  - Dunianya dibangun Pemilik lewat Service layar S16-S19 (pengaturan, akun, area, bahan, layanan beserta takaran),
|    bukan lewat pabrik data, sehingga alur master data > pelanggan > operasional > laporan teruji utuh.
|  - Pelanggan, Kasir, dan Teknisi bekerja lewat lapisan HTTP yang sudah ada (S1-S7, S10-S15). Layar Pemilik
|    (S8, S9, S16-S19) belum punya halaman, jadi dijalankan lewat Service yang akan dipakai halamannya.
|  - Satu hari kerja (Senin 7 Des 2026) berjalan dari 07.30 sampai cadangan 02.00 esok harinya, lalu garansi dan
|    pengingat berbulan-bulan kemudian. Di akhir, invarian lintas modul dihitung ulang secara mandiri dari tabel mentah.
|
| Peta use case:
|  UC-01 UC-02  hari kerja (pesan online, jam Penuh dan tiga saran), "UC-14 (efek ke pelanggan)"
|  UC-03        hari kerja (beranda) dan "UC-14"
|  UC-04        hari kerja (status, foto, cek dari beranda)
|  UC-05        hari kerja (pesan Selesai, tombol kirim) dan pengingat berbulan-bulan kemudian
|  UC-08 UC-09  hari kerja (walk-in, batal, papan, kalender) dan "UC-08 dan UC-09"
|  UC-10        hari kerja (nota, DP, pelunasan)
|  UC-11        hari kerja (garansi, keluhan) dan "UC-11 tanpa duplikasi"
|  UC-12 UC-13  hari kerja (tahap, foto, peringatan foto sesudah) dan "UC-12 alternatif"
|  UC-14        "UC-14"
|  UC-15        hari kerja (stok) dan "UC-15"
|  UC-16        hari kerja (laporan harian, bulanan, ekspor)
|  UC-17        "UC-17", matriks hak akses, dan "akun Pemilik nonaktif"
|
*/

const R1_PASSWORD = 'uji-317-autowrap';
const R1_AJAX = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta('2026-12-07 07:30:00')); // Senin pagi, sebelum bengkel buka

    // Cadangan malam memakai dumper palsu, disk palsu, dan kunci sekali pakai.
    $this->backupTemp = BackupTestKit::scratchDir();
    $this->backupKey = BackupCipher::generateKey();
    $this->dumper = new FakeDatabaseDumper;
    app()->instance(DatabaseDumper::class, $this->dumper);
    Storage::fake('backups');
    Storage::fake('backups_offsite');
    config([
        'backup.encryption_key' => $this->backupKey,
        'backup.disk' => 'backups',
        'backup.offsite_disk' => 'backups_offsite',
        'backup.directory' => 'database',
        'backup.retention_days' => 14,
        'backup.min_keep' => 3,
        'backup.temp_directory' => $this->backupTemp,
        'backup.alert_owner' => true,
    ]);

    // Pemilik pertama (dibuat seeder di produksi); semua data lain dibuat olehnya lewat Service.
    $this->pemilik = Scenario::pemilik();
    $this->w = r1Setup($this->pemilik);
    $this->queue = app(QueueService::class);
});

afterEach(function () {
    BackupTestKit::removeDir($this->backupTemp);
});

// =================================================================================================================
// Pembantu
// =================================================================================================================

/**
 * Dunia 317 Autowrap seperti dibuat Pemilik di S19 (pengaturan), S18 (akun), S19 (area), S16 (bahan), S17 (layanan).
 */
function r1Setup(User $pemilik): object
{
    app(BusinessSettingsService::class)->update([
        'business_name' => '317 Autowrap',
        'address' => 'Jl. Soekarno-Hatta No. 317, Bandung',
        'whatsapp' => '081234500317',
        'open_time' => '08:00',
        'close_time' => '21:00',
        'closed_weekdays' => [],
        'max_advance_days' => 30,
    ], $pemilik);

    $users = app(UserService::class);
    $kasir = $users->create(['name' => 'Sari Kasir', 'email' => 'sari@autowrap.test', 'role' => 'kasir', 'password' => R1_PASSWORD], $pemilik);
    $tono = $users->create(['name' => 'Tono Teknisi', 'email' => 'tono@autowrap.test', 'role' => 'teknisi', 'password' => R1_PASSWORD], $pemilik);
    $wawan = $users->create(['name' => 'Wawan Teknisi', 'email' => 'wawan@autowrap.test', 'role' => 'teknisi', 'password' => R1_PASSWORD], $pemilik);

    $areas = app(WorkAreaService::class);
    $a1 = $areas->create('A1', $pemilik);
    $a2 = $areas->create('A2', $pemilik);

    $materials = app(MaterialService::class);
    $sabun = $materials->create(['name' => 'Sabun shampoo', 'unit' => 'ml', 'min_stock' => 1000, 'initial_stock' => 5000], $pemilik);
    $wax = $materials->create(['name' => 'Wax', 'unit' => 'gram', 'min_stock' => 200, 'initial_stock' => 600], $pemilik);
    $coating = $materials->create(['name' => 'Coating ceramic', 'unit' => 'ml', 'min_stock' => 100, 'initial_stock' => 150], $pemilik);

    $catalog = app(ServiceCatalogService::class);
    $cuci = $catalog->create([
        'name' => 'Cuci + Wax',
        'duration_minutes' => 60,
        'prices' => ['kecil' => 75000, 'sedang' => 100000, 'besar' => 125000],
        'materials' => [['material_id' => $sabun->id, 'qty' => 100], ['material_id' => $wax->id, 'qty' => 30]],
    ], $pemilik);
    $poles = $catalog->create([
        'name' => 'Poles Body',
        'duration_minutes' => 120,
        'prices' => ['kecil' => 350000, 'sedang' => 450000, 'besar' => 550000],
        'warranty_days' => 30,
        'reminder_interval_days' => 90,
        'materials' => [['material_id' => $sabun->id, 'qty' => 100], ['material_id' => $wax->id, 'qty' => 60]],
    ], $pemilik);
    $ceramic = $catalog->create([
        'name' => 'Coating Ceramic',
        'duration_minutes' => 240,
        'prices' => ['kecil' => 1500000, 'sedang' => 2000000, 'besar' => 2500000],
        'warranty_days' => 365,
        'reminder_interval_days' => 180,
        'materials' => [['material_id' => $coating->id, 'qty' => 80], ['material_id' => $sabun->id, 'qty' => 100]],
    ], $pemilik);

    return (object) [
        'pemilik' => $pemilik,
        'kasir' => $kasir,
        'tono' => $tono,
        'wawan' => $wawan,
        'a1' => $a1,
        'a2' => $a2,
        'sabun' => $sabun,
        'wax' => $wax,
        'coating' => $coating,
        'cuci' => $cuci,
        'poles' => $poles,
        'ceramic' => $ceramic,
    ];
}

/**
 * Isian formulir pemesanan online (POST /booking).
 *
 * @return array<string, string>
 */
function r1Order(Service $service, CarSize $size, string $time, string $name, string $whatsapp, string $plate, bool $reminder = false, string $date = '2026-12-07'): array
{
    return array_filter([
        'service_id' => (string) $service->id,
        'car_size' => $size->value,
        'date' => $date,
        'time' => $time,
        'name' => $name,
        'whatsapp' => $whatsapp,
        'plate_number' => $plate,
        'consent_data' => '1',
        'consent_reminder' => $reminder ? '1' : null,
    ], static fn (?string $value): bool => $value !== null);
}

/** Pesanan terbaru (yang baru saja dibuat lewat HTTP). */
function r1Last(): Booking
{
    return Booking::query()->latest('id')->firstOrFail();
}

/** Saldo bahan apa adanya dari basis data, mis. "4900.00". */
function r1Stock(Material $material): string
{
    return (string) Material::query()->whereKey($material->id)->value('stock_qty');
}

/** Ubah tahap lewat HTTP (PATCH /bookings/{id}/stage) atas nama $actor. */
function r1Stage(Booking $booking, User $actor, string $action = 'advance', array $extra = []): TestResponse
{
    $booking->refresh();

    return test()->actingAs($actor)->patch(
        route('bookings.stage', $booking, false),
        ['action' => $action, 'expected_from' => $booking->stage->value, ...$extra],
    );
}

function r1Photo(Booking $booking, User $actor, PhotoType $type): void
{
    test()->actingAs($actor)->withHeaders(R1_AJAX)
        ->post(route('bookings.photos.store', $booking, false), ['type' => $type->value, 'photo' => HttpScenario::upload()])
        ->assertOk();
}

function r1Assign(Booking $booking, User $kasir, User $technician): void
{
    test()->actingAs($kasir)
        ->patch(route('bookings.technician', $booking, false), ['technician_id' => $technician->id])
        ->assertRedirect()
        ->assertSessionHas('ok');
}

function r1Invoice(Booking $booking, User $kasir): Invoice
{
    test()->actingAs($kasir)
        ->post(route('bookings.invoice.store', $booking, false))
        ->assertRedirect()
        ->assertSessionHas('ok');

    return Invoice::query()->where('booking_id', $booking->id)->firstOrFail();
}

function r1Pay(Invoice $invoice, User $kasir, PaymentMethod $method, int $amount): void
{
    test()->actingAs($kasir)
        ->post(route('invoices.payments.store', $invoice, false), ['method' => $method->value, 'amount' => (string) $amount])
        ->assertRedirect()
        ->assertSessionHas('ok');
}

/**
 * Uraian CSV (BOM dibuang) sebagai baris sel teks; baris kosong menjadi [].
 *
 * @return list<list<string>>
 */
function r1Csv(string $csv): array
{
    $handle = fopen('php://memory', 'r+');
    fwrite($handle, str_starts_with($csv, CsvWriter::BOM) ? substr($csv, 3) : $csv);
    rewind($handle);

    $rows = [];
    while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
        $rows[] = $row === [null] ? [] : $row;
    }

    fclose($handle);

    return $rows;
}

/**
 * Tata letak berkas yang seharusnya, angka tetap angka (Excel).
 *
 * @return list<list<int|string>>
 */
function r1Typed(Report $report): array
{
    return array_map(static fn (SheetRow $row): array => $row->cells, ReportSheet::rows($report));
}

/**
 * Tata letak berkas yang seharusnya, semua sel teks (CSV tidak membedakan angka dan teks).
 *
 * @return list<list<string>>
 */
function r1Text(Report $report): array
{
    return array_map(
        static fn (array $cells): array => array_map(static fn (int|string $cell): string => (string) $cell, $cells),
        r1Typed($report),
    );
}

/**
 * Pendapatan sebuah hari dihitung ulang secara MANDIRI dari nota dan pembayaran mentah (bukan lewat ReportService):
 * nota lunas, pesanan tidak Batal, dicatat pada hari pembayaran berhasil terakhir.
 *
 * @return array{0: int, 1: int} [pendapatan, jumlah nota lunas]
 */
function r1RevenueOn(string $date): array
{
    $revenue = 0;
    $count = 0;

    foreach (Invoice::query()->with(['booking', 'payments'])->get() as $invoice) {
        if ($invoice->booking->stage === Stage::Batal) {
            continue;
        }

        $successful = $invoice->payments->where('status', PaymentStatus::Berhasil);
        $paid = (int) $successful->sum(static fn ($payment): int => (int) $payment->amount);

        if ($successful->isEmpty() || $paid < (int) $invoice->total) {
            continue;
        }

        $settledOn = $successful->max('paid_at')->copy()->setTimezone('Asia/Jakarta')->toDateString();

        if ($settledOn === $date) {
            $revenue += (int) $invoice->total;
            $count++;
        }
    }

    return [$revenue, $count];
}

/**
 * Invarian lintas modul yang harus berlaku di akhir apa pun skenarionya, dihitung dari tabel mentah.
 */
function r1AssertInvariants(): void
{
    // 1. Saldo bahan = jumlah jejaknya (masuk dan kembali menambah, keluar mengurangi).
    foreach (Material::query()->get() as $material) {
        $net = DB::table('stock_movements')
            ->where('material_id', $material->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'keluar' THEN -qty ELSE qty END), 0) AS net")
            ->value('net');

        expect(Quantity::units($material->stock_qty))->toBe(Quantity::units((string) $net));
    }

    // 2. Paling banyak satu baris keluar aktif per pesanan dan bahan; tiap pengembalian punya keluar yang dibatalkan.
    $duplicates = DB::table('stock_movements')
        ->where('type', 'keluar')->whereNull('reversed_at')
        ->groupBy('booking_id', 'material_id')->havingRaw('COUNT(*) > 1')
        ->select('booking_id')->get();
    expect($duplicates)->toHaveCount(0);
    expect(StockMovement::query()->where('type', 'kembali')->count())
        ->toBe(StockMovement::query()->where('type', 'keluar')->whereNotNull('reversed_at')->count());

    // 3. Slot: tiap pesanan memegang tepat sebanyak slot 30 menit durasinya; pesanan Batal tidak memegang apa pun.
    foreach (Booking::query()->withCount('slots')->get() as $booking) {
        $expected = $booking->stage === Stage::Batal ? 0 : (int) round($booking->start_at->diffInMinutes($booking->end_at) / 30);

        expect($booking->slots_count)->toBe($expected);
    }

    // 4. Rantai log tahap tidak putus dan berakhir di tahap pesanan.
    foreach (Booking::query()->get() as $booking) {
        $logs = BookingStageLog::query()->where('booking_id', $booking->id)->orderBy('id')->get();
        $previous = null;

        foreach ($logs as $log) {
            expect($log->from_stage?->value)->toBe($previous);
            $previous = $log->to_stage->value;
        }

        expect($previous)->toBe($booking->stage->value);
    }
}

/**
 * Jalankan $action; true bila lolos pemeriksaan hak akses, false bila ditolak (AuthorizationException).
 * Galat lain (validasi, aturan bisnis) dibiarkan lolos agar isian tes yang salah langsung ketahuan.
 */
function r1Allowed(Closure $action): bool
{
    try {
        $action();

        return true;
    } catch (AuthorizationException) {
        return false;
    }
}

/**
 * Peran yang berhak atas tiap operasi (SRS 2.2, FR-22): kunci = nama operasi.
 *
 * @return array<string, list<string>>
 */
function r1Permissions(): array
{
    return [
        'laporan harian' => ['pemilik'],
        'laporan bulanan' => ['pemilik'],
        'kalender' => ['pemilik', 'kasir'],
        'layanan: buat' => ['pemilik'],
        'layanan: ubah' => ['pemilik'],
        'layanan: aktif/nonaktif' => ['pemilik'],
        'bahan: buat' => ['pemilik'],
        'bahan: ubah' => ['pemilik'],
        'stok masuk' => ['pemilik'],
        'pengguna: daftar' => ['pemilik'],
        'pengguna: buat' => ['pemilik'],
        'pengguna: atur ulang sandi' => ['pemilik'],
        'area kerja: buat' => ['pemilik'],
        'pengaturan: simpan' => ['pemilik'],
        'hari libur: tambah' => ['pemilik'],
        'walk-in' => ['kasir'],
        'batalkan pesanan' => ['kasir'],
        'tugaskan teknisi' => ['kasir'],
        'terbitkan nota' => ['kasir'],
        'catat pembayaran' => ['kasir'],
    ];
}

/**
 * Jalankan satu operasi dengan isian yang SAH, atas nama $actor.
 */
function r1Attempt(string $operation, User $actor, object $w): void
{
    static $turn = 0;
    $turn++;
    $unique = Str::lower(Str::random(6));
    // Jam pesanan uji berbeda per pelaku (selalu dalam jam buka), jadi tidak bergantung urutan tes.
    $hour = match ($actor->role) {
        Role::Pemilik => 9,
        Role::Kasir => 11,
        Role::Teknisi => 13,
    };

    match ($operation) {
        'laporan harian' => app(ReportService::class)->daily('2026-12-07', $actor),
        'laporan bulanan' => app(ReportService::class)->monthly(2026, 12, $actor),
        'kalender' => app(CalendarService::class)->day('2026-12-07', $actor),
        'layanan: buat' => app(ServiceCatalogService::class)->create([
            'name' => 'Layanan '.$unique,
            'duration_minutes' => 60,
            'prices' => ['kecil' => 10000, 'sedang' => 20000, 'besar' => 30000],
        ], $actor),
        'layanan: ubah' => app(ServiceCatalogService::class)->update($w->cuci, ['warranty_days' => 0], $actor),
        'layanan: aktif/nonaktif' => app(ServiceCatalogService::class)->setActive($w->cuci, true, $actor),
        'bahan: buat' => app(MaterialService::class)->create(['name' => 'Bahan '.$unique, 'unit' => 'ml', 'min_stock' => 10, 'initial_stock' => 0], $actor),
        'bahan: ubah' => app(MaterialService::class)->update($w->wax, ['min_stock' => 200], $actor),
        'stok masuk' => app(InventoryService::class)->addStock($w->wax, 10, $actor, 'Beli uji'),
        'pengguna: daftar' => app(UserService::class)->list($actor),
        'pengguna: buat' => app(UserService::class)->create(['name' => 'Staf '.$unique, 'email' => $unique.'@autowrap.test', 'role' => 'kasir', 'password' => R1_PASSWORD], $actor),
        'pengguna: atur ulang sandi' => app(UserService::class)->resetPassword($w->wawan, R1_PASSWORD, $actor),
        'area kerja: buat' => app(WorkAreaService::class)->create('Z'.Str::upper($unique), $actor),
        'pengaturan: simpan' => app(BusinessSettingsService::class)->update(['business_name' => '317 Autowrap'], $actor),
        'hari libur: tambah' => app(BusinessSettingsService::class)->addHoliday('2026-12-25', 'Natal', $actor),
        'walk-in' => app(BookingService::class)->createWalkIn([
            'service_id' => $w->cuci->id,
            'car_size' => 'kecil',
            'plate_number' => 'D 9'.sprintf('%03d', $turn).' MX',
            'whatsapp' => '08129'.sprintf('%06d', $turn),
            'name' => 'Pelanggan uji',
        ], $actor),
        'batalkan pesanan' => app(BookingService::class)->cancel(
            Scenario::booking($w->cuci, sprintf('2026-12-08 %02d:00', $hour)),
            'Pelanggan berhalangan',
            $actor,
        ),
        'tugaskan teknisi' => app(QueueService::class)->assignTechnician(
            Scenario::booking($w->cuci, sprintf('2026-12-09 %02d:00', $hour)),
            $w->tono->id,
            $actor,
        ),
        'terbitkan nota' => app(InvoiceService::class)->issueInvoice(Scenario::pricedBooking(100000), $actor),
        'catat pembayaran' => app(PaymentService::class)->recordPayment(
            Scenario::invoice(Scenario::pricedBooking(100000), $w->kasir),
            PaymentMethod::Tunai,
            1000,
            $actor,
        ),
    };
}

// =================================================================================================================
// Satu hari kerja, UC-01 s.d. UC-16
// =================================================================================================================

it('hari kerja Senin 7 Des 2026 di 317 Autowrap: UC-01 s.d. UC-16 berjalan utuh dari pemesanan sampai laporan, stok, dan cadangan malam', function () {
    $w = $this->w;
    $queue = $this->queue;
    $payments = app(PaymentService::class);
    $notifications = app(NotificationService::class);
    $reports = app(ReportService::class);
    $inventory = app(InventoryService::class);

    $slotsUrl = static fn (Service $service, string $size): string => '/booking/slots?'.http_build_query([
        'service_id' => $service->id, 'car_size' => $size, 'date' => '2026-12-07',
    ]);
    $slotAt = static fn (TestResponse $response, string $time): array => collect($response->json('slots'))->firstWhere('time', $time);

    // ---- 07.35 UC-03: pelanggan membuka beranda; isinya dibuat Pemilik di S17 dan S19 ----
    $this->travelTo(jakarta('2026-12-07 07:35:00'));
    $this->get('/')->assertOk()
        ->assertSee('Booking sekarang')
        ->assertSee('Cuci + Wax')->assertSee('Poles Body')->assertSee('Coating Ceramic')
        ->assertSee('Rp75.000')->assertSee('Rp350.000')->assertSee('Rp1.500.000')
        ->assertSee('Jl. Soekarno-Hatta No. 317, Bandung');

    // ---- 07.40 UC-01 dan UC-02: tiga pelanggan memesan online ----
    $this->travelTo(jakarta('2026-12-07 07:40:00'));

    $open = $this->getJson($slotsUrl($w->poles, 'sedang'))->assertOk();
    expect($open->json('duration_minutes'))->toBe(120)
        ->and($open->json('price'))->toEqual(450000)
        ->and($slotAt($open, '10:00')['available'])->toBeTrue();

    // UC-02 alternatif: layanan yang selesainya melewati jam tutup (21.00) tidak dapat dipesan.
    $ceramicTimes = collect($this->getJson($slotsUrl($w->ceramic, 'kecil'))->assertOk()->json('slots'))->pluck('time');
    expect($ceramicTimes)->toContain('17:00')->not->toContain('17:30');

    $this->post('/booking', r1Order($w->poles, CarSize::Sedang, '10:00', 'Budi Santoso', '081200000001', 'D 1001 BS', reminder: true))->assertRedirect();
    $budi = r1Last();
    expect($budi->price)->toBe('450000.00')
        ->and($budi->workArea->name)->toBe('A1')
        ->and($budi->source)->toBe(BookingSource::Online)
        ->and($budi->stage)->toBe(Stage::Menunggu)
        ->and($budi->start_at->format('Y-m-d H:i'))->toBe('2026-12-07 10:00')
        ->and($budi->end_at->format('H:i'))->toBe('12:00')
        ->and($budi->customer->consent_data)->toBeTrue()
        ->and($budi->customer->consent_reminder)->toBeTrue()
        ->and(BookingSlot::query()->where('booking_id', $budi->id)->count())->toBe(4);

    $this->get(route('booking.konfirmasi', ['kode' => $budi->booking_code], false))
        ->assertOk()->assertSee($budi->booking_code)->assertSee('D 1001 BS')->assertSee('Rp450.000');

    $this->post('/booking', r1Order($w->cuci, CarSize::Besar, '10:00', 'Citra Lestari', '081200000002', 'D 1002 CL'))->assertRedirect();
    $citra = r1Last();
    expect($citra->workArea->name)->toBe('A2')->and($citra->price)->toBe('125000.00');

    // Dedi memilih 10.00, tetapi kedua area sudah terisi: jam Penuh, tiga saran, isian tetap (UC-01 alternatif, UC-02).
    $full = $this->getJson($slotsUrl($w->cuci, 'kecil'))->assertOk();
    expect($slotAt($full, '10:00')['status'])->toBe('Penuh')
        ->and($slotAt($full, '10:00')['available'])->toBeFalse()
        ->and($slotAt($full, '09:00')['available'])->toBeTrue();

    $dediOrder = r1Order($w->cuci, CarSize::Kecil, '10:00', 'Dedi Pratama', '081200000003', 'D 1003 DP');
    $this->from('/booking')->post('/booking', $dediOrder)
        ->assertRedirect(route('booking.create'))
        ->assertSessionHas('slot_taken')
        ->assertSessionHasInput('name', 'Dedi Pratama');
    $offered = array_column(session('slot_taken')['nearest_slots'], 'time');
    expect($offered)->toHaveCount(3)->not->toContain('10:00')->toContain('09:00')
        ->and(Booking::query()->count())->toBe(2);

    $this->post('/booking', [...$dediOrder, 'time' => '09:00'])->assertRedirect();
    $dedi = r1Last();
    expect($dedi->workArea->name)->toBe('A1')
        ->and($dedi->start_at->format('H:i'))->toBe('09:00')
        ->and($dedi->price)->toBe('75000.00')
        ->and(Customer::query()->count())->toBe(3);

    // ---- 07.50 UC-10: Kasir menerima DP Budi dan Citra ----
    $this->travelTo(jakarta('2026-12-07 07:50:00'));
    $budiInvoice = r1Invoice($budi, $w->kasir);
    r1Pay($budiInvoice, $w->kasir, PaymentMethod::Dp, 100000);
    $citraInvoice = r1Invoice($citra, $w->kasir);
    r1Pay($citraInvoice, $w->kasir, PaymentMethod::Dp, 50000);
    expect($payments->balance($budiInvoice)->remaining)->toBe(350000)
        ->and($payments->balance($budiInvoice)->status)->toBe(InvoiceStatus::Sebagian);

    // ---- 08.00 UC-08 dan UC-09: papan antrean Kasir (JSON yang diambil ulang tiap 30 detik) ----
    $this->travelTo(jakarta('2026-12-07 08:00:00'));
    $board = $this->actingAs($w->kasir)->getJson('/kasir/antrean/data')->assertOk();
    expect($board->json('counts.menunggu'))->toBe(3)
        ->and($board->json('counts.total'))->toBe(3)
        ->and($board->json('counts.late'))->toBe(0);
    $boardHash = $board->json('hash');

    // ---- 08.10 Walk-in Coating Ceramic (4 jam) ditolak: tidak ada area kosong sepanjang 08.30-12.30 ----
    $this->travelTo(jakarta('2026-12-07 08:10:00'));
    $walkIn = [
        'service_id' => (string) $w->ceramic->id,
        'car_size' => 'kecil',
        'plate_number' => 'D 1004 EK',
        'whatsapp' => '081200000004',
        'name' => 'Eka Putri',
    ];
    $this->actingAs($w->kasir)->post('/kasir/walk-in', $walkIn)->assertRedirect()->assertSessionHas('slot_taken');
    expect(Booking::query()->count())->toBe(3);

    // ---- 08.12 Citra menelepon dan membatalkan: jamnya dibuka kembali (UC-08 alternatif) ----
    $this->travelTo(jakarta('2026-12-07 08:12:00'));
    $this->actingAs($w->kasir)
        ->patch(route('bookings.cancel', $citra, false), ['reason' => 'Pelanggan berhalangan hadir'])
        ->assertRedirect()->assertSessionHas('ok');
    $citra->refresh();
    expect($citra->stage)->toBe(Stage::Batal)
        ->and($citra->cancel_reason)->toBe('Pelanggan berhalangan hadir')
        ->and(BookingSlot::query()->where('booking_id', $citra->id)->count())->toBe(0)
        ->and(fn () => $payments->recordPayment($citraInvoice, PaymentMethod::Tunai, 10000, $w->kasir))
        ->toThrow(BookingRuleViolation::class, 'dibatalkan');

    // ---- 08.15 Walk-in yang tadi ditolak kini muat di A2, mulai 08.30 ----
    $this->travelTo(jakarta('2026-12-07 08:15:00'));
    $this->actingAs($w->kasir)->post('/kasir/walk-in', $walkIn)->assertRedirect()->assertSessionHas('ok');
    $eka = r1Last();
    expect($eka->source)->toBe(BookingSource::Walkin)
        ->and($eka->workArea->name)->toBe('A2')
        ->and($eka->start_at->format('H:i'))->toBe('08:30')
        ->and($eka->end_at->format('H:i'))->toBe('12:30')
        ->and($eka->price)->toBe('1500000.00')
        ->and($eka->created_by)->toBe($w->kasir->id);

    $changed = $this->actingAs($w->kasir)->getJson('/kasir/antrean/data')->assertOk();
    expect($changed->json('hash'))->not->toBe($boardHash)
        ->and($changed->json('counts.menunggu'))->toBe(3)  // Dedi, Budi, Eka (Citra batal)
        ->and($changed->json('counts.total'))->toBe(3);

    // ---- 08.20 Kasir menugaskan teknisi, memotret kondisi awal Eka, dan menerima DP Eka ----
    $this->travelTo(jakarta('2026-12-07 08:20:00'));
    r1Assign($dedi, $w->kasir, $w->tono);
    r1Assign($budi, $w->kasir, $w->tono);
    r1Assign($eka, $w->kasir, $w->wawan);
    r1Photo($eka, $w->kasir, PhotoType::Sebelum);
    $ekaInvoice = r1Invoice($eka, $w->kasir);
    r1Pay($ekaInvoice, $w->kasir, PaymentMethod::Dp, 500000);

    // ---- 08.35 UC-12: Wawan hanya melihat tugasnya dan memulai pengerjaan; Tono tidak boleh menyentuhnya (TC-04) ----
    $this->travelTo(jakarta('2026-12-07 08:35:00'));
    $tasks = $this->actingAs($w->wawan)->getJson('/teknisi/tugas/data')->assertOk();
    expect($tasks->json('stages'))->toHaveCount(1)->toHaveKey($eka->id);

    r1Stage($eka, $w->tono)->assertForbidden();
    r1Stage($eka, $w->pemilik)->assertForbidden();
    expect($eka->refresh()->stage)->toBe(Stage::Menunggu);

    r1Stage($eka, $w->wawan)->assertRedirect();
    expect($eka->refresh()->stage)->toBe(Stage::Dikerjakan);

    // ---- 09.00 UC-13: Tono memotret kondisi awal Dedi dan memulai ----
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    r1Photo($dedi, $w->tono, PhotoType::Sebelum);
    r1Stage($dedi, $w->tono)->assertRedirect();
    expect($dedi->refresh()->stage)->toBe(Stage::Dikerjakan);

    // ---- 09.30 UC-14: Pemilik menaikkan harga Poles Body; berlaku untuk pesanan baru saja ----
    $this->travelTo(jakarta('2026-12-07 09:30:00'));
    app(ServiceCatalogService::class)->update($w->poles, ['prices' => ['kecil' => 375000, 'sedang' => 500000, 'besar' => 600000]], $w->pemilik);
    auth()->forgetGuards();
    $this->get('/')->assertOk()->assertSee('Rp375.000')->assertDontSee('Rp350.000');
    expect($budi->fresh()->price)->toBe('450000.00')
        ->and($budiInvoice->fresh()->total)->toBe('450000.00');

    // ---- 09.50 Tono mengunggah foto sesudah dan menyerahkan Dedi ke QC ----
    $this->travelTo(jakarta('2026-12-07 09:50:00'));
    r1Photo($dedi, $w->tono, PhotoType::Sesudah);
    r1Stage($dedi, $w->tono)->assertRedirect();
    expect($dedi->refresh()->stage)->toBe(Stage::Qc);

    // ---- 10.00 UC-12 dan UC-05: Kasir menandai Dedi Selesai; stok berkurang, pesan siap, lalu Kasir mengirimnya ----
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    r1Stage($dedi, $w->tono)->assertForbidden(); // TC-05: teknisi berhenti di QC
    r1Stage($dedi, $w->kasir)->assertSessionHas('ok');
    expect($dedi->refresh()->stage)->toBe(Stage::Selesai)
        ->and(r1Stock($w->sabun))->toBe('4900.00')
        ->and(r1Stock($w->wax))->toBe('570.00')
        ->and(Warranty::query()->where('booking_id', $dedi->id)->exists())->toBeFalse()
        ->and($notifications->latestLog($dedi, MessageType::Selesai)->status)->toBe(MessageStatus::Siap);

    $whatsapp = $this->actingAs($w->kasir)->post(route('bookings.whatsapp', $dedi, false))->assertRedirect();
    $location = (string) $whatsapp->headers->get('Location');
    expect($location)->toStartWith('https://wa.me/6281200000003')
        ->and(urldecode($location))->toContain($notifications->trackingUrl($dedi))
        ->and($notifications->latestLog($dedi, MessageType::Selesai)->status)->toBe(MessageStatus::Terkirim);

    // ---- 10.02 UC-04: Dedi membuka tautannya; hanya pesanannya sendiri yang tampil ----
    auth()->forgetGuards();
    $this->get('/status/'.$dedi->tracking_token)->assertOk()->assertSee('D 1003 DP')->assertDontSee('D 1001 BS');
    expect($this->getJson('/status/'.$dedi->tracking_token.'/data')->assertOk()->json('stage_label'))->toBe('Selesai');

    $photos = BookingPhoto::query()->where('booking_id', $dedi->id)->get();
    expect($photos)->toHaveCount(2);
    foreach ($photos as $photo) {
        $this->get(route('status.foto', [$dedi->tracking_token, $photo->id], false))->assertOk();
    }
    $this->get(route('status.foto', [$budi->tracking_token, $photos->first()->id], false))->assertNotFound();

    // Lewat beranda: kode booking + 4 digit terakhir WhatsApp; salah satu keliru tidak membuka apa pun.
    $this->post('/cek-status', ['kode' => $dedi->booking_code, 'digit' => '0003'])->assertRedirect(route('status.show', $dedi->tracking_token));
    $this->post('/cek-status', ['kode' => $dedi->booking_code, 'digit' => '9999'])->assertSessionHasErrors('lookup');

    // ---- 10.05 Tono mulai mengerjakan Budi ----
    $this->travelTo(jakarta('2026-12-07 10:05:00'));
    r1Photo($budi, $w->tono, PhotoType::Sebelum);
    r1Stage($budi, $w->tono)->assertRedirect();
    expect($budi->refresh()->stage)->toBe(Stage::Dikerjakan);

    // ---- 10.10 UC-10: Dedi membayar lunas dan menjemput ----
    $this->travelTo(jakarta('2026-12-07 10:10:00'));
    $dediInvoice = r1Invoice($dedi, $w->kasir);
    expect($dediInvoice->total)->toBe('75000.00');
    r1Pay($dediInvoice, $w->kasir, PaymentMethod::Tunai, 75000);
    expect($payments->balance($dediInvoice)->status)->toBe(InvoiceStatus::Lunas);
    $this->travelTo(jakarta('2026-12-07 10:15:00'));
    r1Stage($dedi, $w->kasir)->assertSessionHas('ok');
    expect($dedi->refresh()->stage)->toBe(Stage::Diambil);

    // ---- 11.50 Budi: foto sesudah, QC, lalu Selesai oleh Kasir ----
    $this->travelTo(jakarta('2026-12-07 11:50:00'));
    r1Photo($budi, $w->tono, PhotoType::Sesudah);
    r1Stage($budi, $w->tono)->assertRedirect();
    $this->travelTo(jakarta('2026-12-07 12:00:00'));
    r1Stage($budi, $w->kasir)->assertSessionHas('ok');
    $budi->refresh();

    // Selesai membuat garansi 30 hari dan pengingat 90 hari (UC-11, UC-05 alternatif), memakai takaran Poles Body.
    $budiWarranty = Warranty::query()->where('booking_id', $budi->id)->sole();
    $budiReminder = Reminder::query()->where('booking_id', $budi->id)->sole();
    expect($budi->stage)->toBe(Stage::Selesai)
        ->and(r1Stock($w->sabun))->toBe('4800.00')
        ->and(r1Stock($w->wax))->toBe('510.00')
        ->and($budiWarranty->start_date->toDateString())->toBe('2026-12-07')
        ->and($budiWarranty->end_date->toDateString())->toBe('2027-01-06')
        ->and($budiReminder->due_date->toDateString())->toBe('2027-03-07')
        ->and($budiReminder->status)->toBe(ReminderStatus::Menunggu);

    $this->actingAs($w->kasir)->post(route('bookings.whatsapp', $budi, false))->assertRedirect();

    // ---- 12.10 Budi melunasi sisa tagihan lewat QRIS dan menjemput ----
    $this->travelTo(jakarta('2026-12-07 12:10:00'));
    r1Pay($budiInvoice, $w->kasir, PaymentMethod::Qris, 350000);
    expect($payments->balance($budiInvoice)->status)->toBe(InvoiceStatus::Lunas);

    // UC-10 langkah 5-6: nota dibagikan sebagai tautan publik dan PDF; isinya memakai harga saat memesan (450.000).
    auth()->forgetGuards();
    $this->get('/nota/'.$budiInvoice->public_token)->assertOk()
        ->assertSee($budiInvoice->invoice_number)->assertSee('Rp450.000')->assertSee('Lunas');
    $pdf = $this->get('/nota/'.$budiInvoice->public_token.'/pdf')->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->getContent())->toStartWith('%PDF-');
    $this->travelTo(jakarta('2026-12-07 12:15:00'));
    r1Stage($budi, $w->kasir)->assertSessionHas('ok');
    expect($budi->refresh()->stage)->toBe(Stage::Diambil);

    // ---- 12.20 Eka: Wawan menyerahkan ke QC tanpa foto sesudah; Kasir diperingatkan lalu memutuskan lanjut (UC-13 alternatif) ----
    $this->travelTo(jakarta('2026-12-07 12:20:00'));
    r1Stage($eka, $w->wawan)->assertSessionHas('confirm_after_photo');
    expect($eka->refresh()->stage)->toBe(Stage::Dikerjakan);
    r1Stage($eka, $w->wawan, extra: ['confirm_no_after_photo' => '1'])->assertRedirect();
    expect($eka->refresh()->stage)->toBe(Stage::Qc);

    $this->travelTo(jakarta('2026-12-07 12:30:00'));
    r1Stage($eka, $w->kasir)->assertSessionHas('confirm_after_photo');
    expect($eka->refresh()->stage)->toBe(Stage::Qc)
        ->and(r1Stock($w->coating))->toBe('150.00');

    r1Stage($eka, $w->kasir, extra: ['confirm_no_after_photo' => '1'])->assertSessionHas('ok');
    $eka->refresh();
    $ekaWarranty = Warranty::query()->where('booking_id', $eka->id)->sole();
    $ekaReminder = Reminder::query()->where('booking_id', $eka->id)->sole();
    expect($eka->stage)->toBe(Stage::Selesai)
        ->and(r1Stock($w->coating))->toBe('70.00')
        ->and(r1Stock($w->sabun))->toBe('4700.00')
        ->and($ekaWarranty->end_date->toDateString())->toBe('2027-12-07')
        ->and($ekaReminder->due_date->toDateString())->toBe('2027-06-05');

    // ---- 12.40 Eka melunasi (DP 500.000 + tunai 1.000.000) dan menjemput ----
    $this->travelTo(jakarta('2026-12-07 12:40:00'));
    r1Pay($ekaInvoice, $w->kasir, PaymentMethod::Tunai, 1000000);
    expect($payments->balance($ekaInvoice)->status)->toBe(InvoiceStatus::Lunas);
    $this->travelTo(jakarta('2026-12-07 12:45:00'));
    r1Stage($eka, $w->kasir)->assertSessionHas('ok');
    expect($eka->refresh()->stage)->toBe(Stage::Diambil);

    // ---- 17.30 Walk-in sore: Gita memesan Poles Body dengan harga BARU, mulai 18.00 ----
    $this->travelTo(jakarta('2026-12-07 17:30:00'));
    $this->actingAs($w->kasir)->post('/kasir/walk-in', [
        'service_id' => (string) $w->poles->id,
        'car_size' => 'sedang',
        'plate_number' => 'D 1005 GT',
        'whatsapp' => '081200000005',
        'name' => 'Gita Anindya',
        'time' => '18:00',
    ])->assertRedirect()->assertSessionHas('ok');
    $gita = r1Last();
    expect($gita->price)->toBe('500000.00')
        ->and($gita->workArea->name)->toBe('A1')
        ->and($gita->start_at->format('H:i'))->toBe('18:00')
        ->and($gita->end_at->format('H:i'))->toBe('20:00');
    r1Assign($gita, $w->kasir, $w->tono);

    $this->travelTo(jakarta('2026-12-07 18:05:00'));
    r1Stage($gita, $w->tono)->assertRedirect();
    expect($gita->refresh()->stage)->toBe(Stage::Dikerjakan);

    // ---- 20.45 UC-09: kalender Pemilik dan papan; Gita Terlambat (selesai seharusnya 20.00) ----
    $this->travelTo(jakarta('2026-12-07 20:45:00'));
    $view = app(CalendarService::class)->day('2026-12-07', $w->pemilik);
    $day = $view->day('2026-12-07');
    $rails = collect($day['areas'])->keyBy('name');
    $blockIds = collect($day['areas'])->flatMap(fn (array $rail): array => array_column($rail['blocks'], 'booking_id'))->sort()->values()->all();

    expect($day['is_today'])->toBeTrue()
        ->and($day['booking_count'])->toBe(4)
        ->and($day['total_slots'])->toBe(52)
        ->and($day['occupied_slots'])->toBe(18)
        ->and($rails['A1']['blocks'])->toHaveCount(3)
        ->and($rails['A2']['blocks'])->toHaveCount(1)
        ->and($blockIds)->toBe(collect([$dedi, $budi, $eka, $gita])->pluck('id')->sort()->values()->all());

    $gitaBlock = collect($rails['A1']['blocks'])->firstWhere('booking_id', $gita->id);
    expect($gitaBlock['is_late'])->toBeTrue()
        ->and($gitaBlock['stage_label'])->toBe('Dikerjakan')
        ->and($gitaBlock['technician_name'])->toBe('Tono Teknisi');

    $week = app(CalendarService::class)->week('2026-12-09', $w->kasir);
    expect($week->from)->toBe('2026-12-07')->and($week->to)->toBe('2026-12-13')
        ->and($week->days)->toHaveCount(7)->and($week->bookingCount())->toBe(4);
    expect(fn () => app(CalendarService::class)->day('2026-12-07', $w->tono))->toThrow(AuthorizationException::class);

    expect($queue->stageCounts())->toBe([
        'menunggu' => 0, 'dikerjakan' => 1, 'qc' => 0, 'selesai' => 0, 'diambil' => 3, 'late' => 1, 'total' => 4,
    ]);

    // ---- 20.46 UC-16: laporan harian dan bulanan Pemilik ----
    $report = $reports->daily('2026-12-07', $w->pemilik);
    expect($report->revenue)->toBe(2025000)  // Dedi 75.000 + Budi 450.000 + Eka 1.500.000; DP Citra yang batal tidak dihitung
        ->and($report->paidInvoices)->toBe(3)
        ->and($report->carCount)->toBe(3)
        ->and($report->topServiceName())->toBe('Coating Ceramic')
        ->and(array_column($report->services, 'name'))->toBe(['Coating Ceramic', 'Poles Body', 'Cuci + Wax'])
        ->and(array_column($report->services, 'revenue'))->toBe([1500000, 450000, 75000])
        ->and($report->stageCounts)->toBe(['menunggu' => 0, 'dikerjakan' => 1, 'qc' => 0, 'selesai' => 0, 'diambil' => 3, 'batal' => 1])
        ->and(array_column($report->lowStock, 'name'))->toBe(['Coating ceramic'])
        ->and($report->isEmpty())->toBeFalse()
        ->and(r1RevenueOn('2026-12-07'))->toBe([2025000, 3]);

    $month = $reports->monthly(2026, 12, $w->pemilik);
    expect($month->revenue)->toBe(2025000)
        ->and($month->carCount)->toBe(3)
        ->and($month->series)->toHaveCount(31)
        ->and(array_sum(array_column($month->series, 'revenue')))->toBe(2025000);

    // UC-16 langkah 3-4: berkas Excel dan CSV berisi persis sama dengan layar.
    $exporter = app(ReportExporter::class);
    $csv = $exporter->toCsv($report);
    $xlsx = $exporter->toXlsx($report);
    $sheet = XlsxReader::read($xlsx->contents);
    expect($csv->filename)->toBe('laporan-harian-2026-12-07.csv')
        ->and($xlsx->filename)->toBe('laporan-harian-2026-12-07.xlsx')
        ->and(r1Csv($csv->contents))->toBe(r1Text($report))
        ->and($sheet['rows'])->toBe(r1Typed($report))
        ->and(collect($sheet['rows'])->flatten()->contains(2025000))->toBeTrue();

    // ---- 20.50 UC-15: bahan menipis tampil; Pemilik mencatat stok masuk ----
    expect($inventory->lowStockList()->pluck('name')->all())->toBe(['Coating ceramic'])
        ->and($inventory->lowStockCount())->toBe(1);

    $this->travelTo(jakarta('2026-12-07 20:50:00'));
    $inventory->addStock($w->coating, 200, $w->pemilik, 'Beli di Toko Kimia Jaya');
    expect(r1Stock($w->coating))->toBe('270.00')
        ->and($inventory->lowStockCount())->toBe(0)
        ->and($inventory->movements($w->coating)->map(fn (StockMovement $row): string => $row->type->value.' '.$row->qty)->all())
        ->toBe(['masuk 200.00', 'keluar 80.00', 'masuk 150.00']);

    // ---- Selasa 02.00: cadangan malam (T-411) ----
    $this->travelTo(jakarta('2026-12-08 02:00:00'));
    BackupJob::dispatchSync();

    $backups = app(BackupService::class);
    $latest = $backups->latest();
    expect($latest->name)->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and(BackupTestKit::names('backups'))->toBe([$latest->name])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([$latest->name])
        ->and($this->dumper->dumps)->toBe(1)
        ->and($backups->verify($latest)->ok)->toBeTrue()
        ->and(BackupTestKit::open('backups', $latest->path, $this->backupKey))->toBe($this->dumper->sql)
        ->and(BackupTestKit::raw('backups', $latest->path))->not->toContain('CREATE TABLE')
        ->and(app('mail.manager')->mailer()->getSymfonyTransport()->messages())->toHaveCount(0);

    // Selasa belum ada transaksi: laporan kosong memuat pesan, bukan deretan angka nol.
    $tuesday = $reports->daily('2026-12-08', $w->pemilik);
    expect($tuesday->isEmpty())->toBeTrue()->and($tuesday->emptyMessage())->toBe(Report::EMPTY_MESSAGE);

    // ---- 2 Jan 2027 UC-11: Budi datang dengan keluhan; garansinya masih berlaku sampai 6 Jan ----
    $this->travelTo(jakarta('2027-01-02 10:00:00'));
    $warranties = app(WarrantyService::class);
    $claim = $warranties->addClaim($budiWarranty, 'Ada goresan halus di pintu kanan', $w->kasir);
    $warranties->updateClaim($claim, ClaimStatus::Diproses, 'Dijadwalkan poles ulang.', $w->kasir);
    $warranties->updateClaim($claim, ClaimStatus::Selesai, 'Sudah dipoles ulang tanpa biaya.', $w->kasir);
    expect($claim->fresh()->status)->toBe(ClaimStatus::Selesai)
        ->and($warranties->listWarranties('D 1001 BS', expired: false)->pluck('booking_id')->all())->toBe([$budi->id]);

    $this->travelTo(jakarta('2027-01-07 09:00:00'));
    expect($warranties->isExpired($budiWarranty))->toBeTrue()
        ->and($warranties->listWarranties('D 1001 BS', expired: true)->pluck('booking_id')->all())->toBe([$budi->id]);

    // ---- 7 Mar 2027 UC-05 alternatif: pengingat 90 hari hanya untuk Budi (setuju); Dedi tanpa pengingat, Eka belum jatuh tempo ----
    $this->travelTo(jakarta('2027-03-07 09:00:00'));
    $reminders = app(ReminderService::class);
    $due = $reminders->dueReminders();
    expect($due->pluck('booking_id')->all())->toBe([$budi->id]);

    ReminderJob::dispatchSync();
    expect(MessageLog::query()->where('type', MessageType::Pengingat->value)->pluck('booking_id')->all())->toBe([$budi->id]);
    expect($reminders->markSent($due->first(), $w->kasir)->status)->toBe(ReminderStatus::Terkirim)
        ->and($reminders->dueReminders())->toBeEmpty();

    // ---- 5 Jun 2027: pengingat Eka jatuh tempo, tetapi ia tidak menyetujui pengingat, jadi tidak dikirim ----
    $this->travelTo(jakarta('2027-06-05 09:00:00'));
    expect($reminders->dueReminders())->toBeEmpty()
        ->and(Reminder::query()->where('booking_id', $eka->id)->sole()->status)->toBe(ReminderStatus::Menunggu);

    // ---- Akhir: invarian lintas modul dihitung ulang dari tabel mentah ----
    r1AssertInvariants();
    expect(Warranty::query()->count())->toBe(2)                // hanya Budi dan Eka (layanan bergaransi)
        ->and(Reminder::query()->count())->toBe(2)
        ->and(MessageLog::query()->where('type', 'selesai')->count())->toBe(3)  // satu per mobil yang Selesai
        ->and(StockMovement::query()->where('type', 'keluar')->whereNull('reversed_at')->count())->toBe(6)
        ->and(r1RevenueOn('2026-12-07'))->toBe([2025000, 3]);
});

// =================================================================================================================
// UC-14 Mengelola layanan dan harga (efeknya ke pelanggan)
// =================================================================================================================

it('UC-14: layanan baru dan harga baru langsung tampil untuk pelanggan; layanan nonaktif hilang; pesanan lama memakai harga lama', function () {
    $w = $this->w;
    $catalog = app(ServiceCatalogService::class);
    $invoices = app(InvoiceService::class);

    // Pesanan lama dibuat dengan harga lama dan nota diterbitkan.
    $old = Scenario::booking($w->poles, '2026-12-08 10:00');
    $oldInvoice = $invoices->issueInvoice($old, $w->kasir);
    expect($old->price)->toBe('450000.00');

    // Isian harga tidak sah ditolak seluruhnya: harga lama tetap.
    expect(fn () => $catalog->update($w->poles, ['prices' => ['kecil' => 0, 'sedang' => 480000, 'besar' => 560000]], $w->pemilik))
        ->toThrow(ValidationException::class);
    expect($w->poles->fresh()->priceMap())->toEqual(['kecil' => 350000, 'sedang' => 450000, 'besar' => 550000]);

    $catalog->update($w->poles, ['prices' => ['kecil' => 400000, 'sedang' => 480000, 'besar' => 560000]], $w->pemilik);
    $new = Scenario::booking($w->poles, '2026-12-08 13:00');
    $newInvoice = $invoices->issueInvoice($new, $w->kasir);

    expect($new->price)->toBe('480000.00')
        ->and($old->fresh()->price)->toBe('450000.00')
        ->and($oldInvoice->fresh()->total)->toBe('450000.00')
        ->and($newInvoice->total)->toBe('480000.00');

    $this->get('/')->assertOk()->assertSee('Rp400.000')->assertDontSee('Rp350.000');
    $this->getJson('/booking/slots?'.http_build_query(['service_id' => $w->poles->id, 'car_size' => 'sedang', 'date' => '2026-12-09']))
        ->assertOk()->assertJsonPath('price', 480000);

    // Layanan baru langsung dapat dipesan; yang dinonaktifkan hilang dari pemesanan baru.
    $detailing = $catalog->create([
        'name' => 'Detailing Interior',
        'duration_minutes' => 180,
        'prices' => ['kecil' => 300000, 'sedang' => 350000, 'besar' => 400000],
        'materials' => [['material_id' => $w->sabun->id, 'qty' => 50]],
    ], $w->pemilik);
    $this->get('/')->assertSee('Detailing Interior');
    $existing = Scenario::booking($detailing, '2026-12-07 15:00');

    $catalog->setActive($detailing, false, $w->pemilik);
    $this->get('/')->assertDontSee('Detailing Interior');
    $this->getJson('/booking/slots?'.http_build_query(['service_id' => $detailing->id, 'car_size' => 'sedang', 'date' => '2026-12-09']))->assertNotFound();
    $this->from('/booking')
        ->post('/booking', r1Order($detailing, CarSize::Sedang, '10:00', 'Hana', '081200000009', 'D 1009 HN', date: '2026-12-09'))
        ->assertSessionHasErrors('service_id');

    // Pesanan yang sudah ada untuk layanan itu tetap berjalan sampai Selesai, memakai takaran layanannya.
    while ($existing->stage !== Stage::Selesai) {
        $this->queue->advanceStage($existing, $w->kasir);
    }
    expect($existing->stage)->toBe(Stage::Selesai)
        ->and(r1Stock($w->sabun))->toBe('4950.00');

    // Mengaktifkan kembali: tampil lagi.
    $catalog->setActive($detailing, true, $w->pemilik);
    $this->get('/')->assertSee('Detailing Interior');
    r1AssertInvariants();
});

// =================================================================================================================
// UC-15 Mengelola stok bahan
// =================================================================================================================

it('UC-15: stok awal, pengurangan saat Selesai, peringatan menipis, stok minus tidak menahan Kasir, stok masuk, dan pengembalian', function () {
    $w = $this->w;
    $inventory = app(InventoryService::class);

    // Stok awal tercatat sebagai jejak atas nama Pemilik, dan tidak ada yang menipis.
    $opening = StockMovement::query()->where('material_id', $w->coating->id)->sole();
    expect($opening->type->value)->toBe('masuk')->and($opening->note)->toBe('Stok awal')->and($opening->created_by)->toBe($w->pemilik->id)
        ->and($inventory->lowStockCount())->toBe(0);

    // Dua pesanan Coating (80 ml tiap pesanan) Selesai: 150 > 70 > -10.
    $first = Scenario::booking($w->ceramic, '2026-12-07 10:00');
    $second = Scenario::booking($w->ceramic, '2026-12-07 10:00');
    foreach ([$first, $second] as $booking) {
        while ($booking->stage !== Stage::Selesai) {
            $this->queue->advanceStage($booking, $w->kasir);
        }
    }

    expect(r1Stock($w->coating))->toBe('-10.00')                        // Selesai tidak diblokir walau stok kurang
        ->and($inventory->lowStockList()->pluck('name')->all())->toBe(['Coating ceramic'])
        ->and($inventory->lowStockCount())->toBe(1);
    r1AssertInvariants();

    // Isian stok masuk yang tidak sah ditolak; yang sah menutup kekurangan.
    foreach ([0, -5, 'abc', '1,234'] as $invalid) {
        expect(fn () => $inventory->addStock($w->coating, $invalid, $w->pemilik))->toThrow(ValidationException::class);
    }
    expect(fn () => $inventory->addStock($w->coating, 10, $w->pemilik, str_repeat('x', 256)))->toThrow(ValidationException::class);

    $inventory->addStock($w->coating, '200,5', $w->pemilik, 'Beli di Toko Kimia Jaya');
    expect(r1Stock($w->coating))->toBe('190.50')->and($inventory->lowStockCount())->toBe(0);

    // Kasir memundurkan pesanan dari Selesai: stok kembali tepat sejumlah yang dikurangi, sekali saja.
    $this->queue->rollbackStage($second, 'Ada goresan di kap', $w->kasir);
    expect(r1Stock($w->coating))->toBe('270.50');
    $this->queue->advanceStage($second, $w->kasir);
    expect(r1Stock($w->coating))->toBe('190.50');
    r1AssertInvariants();

    // Jejak terbaru dulu: stok masuk, keluar, kembali, keluar, keluar, stok awal... lengkap dengan pelaku.
    $trail = $inventory->movements($w->coating)->map(fn (StockMovement $row): string => $row->type->value);
    expect($trail->first())->toBe('keluar')->and($trail->last())->toBe('masuk')
        ->and($trail->filter(fn (string $type): bool => $type === 'kembali')->count())->toBe(1);

    // UC-15 langkah 3: Pemilik mengatur batas minimum dan takaran. Batas baru langsung memengaruhi peringatan;
    // takaran baru berlaku untuk pengurangan berikutnya, sedangkan pengembalian memakai jumlah yang dulu dikurangi.
    app(MaterialService::class)->update($w->coating, ['min_stock' => 300], $w->pemilik);
    expect($inventory->lowStockList()->pluck('name')->all())->toBe(['Coating ceramic']);  // 190,50 < 300

    app(ServiceCatalogService::class)->update($w->ceramic, ['materials' => [
        ['material_id' => $w->coating->id, 'qty' => 100],
        ['material_id' => $w->sabun->id, 'qty' => 100],
    ]], $w->pemilik);
    $this->queue->rollbackStage($second, 'Cek ulang hasil coating', $w->kasir);
    expect(r1Stock($w->coating))->toBe('270.50');                                            // kembali 80, bukan 100

    $this->queue->advanceStage($second, $w->kasir);
    expect(r1Stock($w->coating))->toBe('170.50');                                            // Selesai lagi memakai takaran baru
    r1AssertInvariants();
});

// =================================================================================================================
// UC-08 dan UC-09: Kasir mengelola pesanan, kalender mengikuti
// =================================================================================================================

it('UC-08 dan UC-09: ubah jam, pindah area, dan batal mencegah bentrok dan kalender selalu mengikuti', function () {
    $w = $this->w;
    $bookings = app(BookingService::class);
    $calendar = app(CalendarService::class);

    $rina = Scenario::booking($w->cuci, '2026-12-08 10:00');
    $sinta = Scenario::booking($w->cuci, '2026-12-08 10:00');
    expect([$rina->workArea->name, $sinta->workArea->name])->toBe(['A1', 'A2']);

    $occupied = fn (): int => $calendar->day('2026-12-08', $w->kasir)->day('2026-12-08')['occupied_slots'];
    expect($occupied())->toBe(4);

    // Pindah area ke area yang bentrok ditolak; jadwal dan area semula utuh.
    expect(fn () => $bookings->moveArea($sinta, $w->a1->id, $w->kasir))->toThrow(SlotTakenException::class);
    expect($sinta->fresh()->work_area_id)->toBe($w->a2->id)->and($occupied())->toBe(4);

    // Ubah jam Rina ke 11.00: jam lama dibuka, sehingga Sinta dapat pindah ke A1 (jam yang sama dengan semula).
    $bookings->reschedule($rina, jakarta('2026-12-08 11:00'), $w->kasir);
    $bookings->moveArea($sinta, $w->a1->id, $w->kasir);
    expect($sinta->fresh()->work_area_id)->toBe($w->a1->id)
        ->and(BookingSlot::query()->where('booking_id', $rina->id)->count())->toBe(2)
        ->and($occupied())->toBe(4);

    // Jam 10.00 sudah terisi A1 oleh Sinta, tetapi A2 kosong: pelanggan baru masih mendapat 10.00.
    $slots = app(AvailabilityService::class)->getAvailableSlots($w->cuci, CarSize::Kecil, '2026-12-08');
    expect(collect($slots)->firstWhere('time', '10:00')['available'])->toBeTrue();

    // Batal: alasan wajib, jam dibuka kembali, kalender dan ketersediaan ikut.
    expect(fn () => $bookings->cancel($sinta, '   ', $w->kasir))->toThrow(ValidationException::class);
    $bookings->cancel($sinta, 'Mobil dibawa ke bengkel lain', $w->kasir);
    expect($sinta->fresh()->stage)->toBe(Stage::Batal)
        ->and(BookingSlot::query()->where('booking_id', $sinta->id)->count())->toBe(0)
        ->and($occupied())->toBe(2)
        ->and($calendar->day('2026-12-08', $w->kasir)->day('2026-12-08')['booking_count'])->toBe(1);

    // Hanya Menunggu yang boleh diubah atau dibatalkan; hanya Kasir yang boleh melakukannya.
    $this->queue->assignTechnician($rina, $w->tono->id, $w->kasir);
    $this->queue->advanceStage($rina, $w->tono);
    expect(fn () => $bookings->reschedule($rina, jakarta('2026-12-08 12:00'), $w->kasir))->toThrow(BookingRuleViolation::class)
        ->and(fn () => $bookings->cancel($rina, 'Terlambat', $w->kasir))->toThrow(BookingRuleViolation::class)
        ->and(fn () => $bookings->cancel(Scenario::booking($w->cuci, '2026-12-08 15:00'), 'Uji', $w->pemilik))->toThrow(AuthorizationException::class);

    r1AssertInvariants();
});

// =================================================================================================================
// UC-11: tanpa duplikasi pelanggan
// =================================================================================================================

it('UC-11: pesanan berulang dengan WhatsApp dan plat yang sama tidak menggandakan pelanggan atau kendaraan, dan dapat dicari', function () {
    $w = $this->w;
    $customers = app(CustomerService::class);

    $this->post('/booking', r1Order($w->cuci, CarSize::Sedang, '10:00', 'Budi Santoso', '0812-0000-0001', 'd  1001  bs', date: '2026-12-08'))->assertRedirect();
    $this->post('/booking', r1Order($w->poles, CarSize::Sedang, '14:00', 'Budi S.', '+62 812 0000 0001', 'D 1001 BS', date: '2026-12-09'))->assertRedirect();

    expect(Customer::query()->count())->toBe(1)
        ->and(Booking::query()->count())->toBe(2)
        ->and(Booking::query()->pluck('vehicle_id')->unique())->toHaveCount(1)
        ->and(Customer::query()->sole()->whatsapp)->toBe('6281200000001');

    // Pencarian Kasir lewat plat tanpa memperhatikan spasi dan huruf, atau lewat WhatsApp, menemukan satu profil.
    foreach (['d1001bs', 'D 1001', '0812 0000 0001'] as $term) {
        expect($customers->search($term)->pluck('id')->all())->toBe([Customer::query()->sole()->id]);
    }

    $profile = $customers->profile(Customer::query()->sole());
    expect($profile->bookings)->toHaveCount(2)->and($profile->vehicles)->toHaveCount(1);

    // Pemilik menghapus data pribadi atas permintaan pelanggan: nama dan nomor hilang, riwayat nota tetap utuh.
    $invoice = app(InvoiceService::class)->issueInvoice(Booking::query()->orderBy('id')->firstOrFail(), $w->kasir);
    $customers->anonymize(Customer::query()->sole(), $w->pemilik);
    expect($customers->search('Budi'))->toBeEmpty()
        ->and($invoice->fresh()->total)->toBe('100000.00');
});

// =================================================================================================================
// UC-12 alternatif
// =================================================================================================================

it('UC-12 alternatif: hanya maju satu langkah, teknisi sampai QC dan hanya tugasnya, Kasir mundur dengan alasan, QC gagal kembali ke Dikerjakan', function () {
    $w = $this->w;
    $queue = $this->queue;
    $booking = Scenario::booking($w->poles, '2026-12-07 10:00');
    $queue->assignTechnician($booking, $w->tono->id, $w->kasir);

    expect(fn () => $queue->advanceStage($booking, $w->wawan))->toThrow(StageTransitionNotAllowed::class, 'bukan tugas Anda')
        ->and(fn () => $queue->advanceStage($booking, $w->pemilik))->toThrow(StageTransitionNotAllowed::class, 'Pemilik tidak dapat');

    $queue->advanceStage($booking, $w->tono, Stage::Menunggu);
    $queue->advanceStage($booking, $w->tono, Stage::Dikerjakan);
    expect($booking->stage)->toBe(Stage::Qc)
        ->and(fn () => $queue->advanceStage($booking, $w->tono))->toThrow(StageTransitionNotAllowed::class, 'sampai tahap QC')
        ->and(fn () => $queue->advanceStage($booking, $w->kasir, Stage::Menunggu))->toThrow(BookingRuleViolation::class)  // layar basi
        ->and(fn () => $queue->rollbackStage($booking, 'Ada goresan', $w->tono))->toThrow(StageTransitionNotAllowed::class)
        ->and(fn () => $queue->rollbackStage($booking, '   ', $w->kasir))->toThrow(ValidationException::class);

    // QC gagal: Kasir mengembalikan ke Dikerjakan dengan alasan yang tercatat; stok belum tersentuh.
    $queue->rollbackStage($booking, 'Ada goresan di kap mesin', $w->kasir);
    expect($booking->stage)->toBe(Stage::Dikerjakan)
        ->and(r1Stock($w->sabun))->toBe('5000.00')
        ->and(Scenario::logs($booking))->toBe([
            [null, 'menunggu', null, null],
            ['menunggu', 'dikerjakan', $w->tono->id, null],
            ['dikerjakan', 'qc', $w->tono->id, null],
            ['qc', 'dikerjakan', $w->kasir->id, 'Ada goresan di kap mesin'],
        ]);

    // Selesai dan mundur dari Selesai: stok dan garansi kembali ke keadaan semula.
    $queue->advanceStage($booking, $w->tono);
    $queue->advanceStage($booking, $w->kasir);
    expect($booking->stage)->toBe(Stage::Selesai)
        ->and(r1Stock($w->sabun))->toBe('4900.00')
        ->and(Warranty::query()->where('booking_id', $booking->id)->count())->toBe(1);

    $queue->rollbackStage($booking, 'Cat belum rata', $w->kasir);
    expect($booking->stage)->toBe(Stage::Qc)
        ->and(r1Stock($w->sabun))->toBe('5000.00')
        ->and(Warranty::query()->where('booking_id', $booking->id)->count())->toBe(0)
        ->and(Reminder::query()->where('booking_id', $booking->id)->count())->toBe(0);
    r1AssertInvariants();
});

// =================================================================================================================
// UC-17 Pengguna dan hak akses (lapisan HTTP sungguhan)
// =================================================================================================================

it('UC-17: akun buatan Pemilik dapat masuk dan diarahkan sesuai peran, ditolak di halaman peran lain, dan akun nonaktif diblokir', function () {
    $w = $this->w;
    $users = app(UserService::class);
    $users->create(['name' => 'Hendra Pemilik', 'email' => 'hendra@autowrap.test', 'role' => 'pemilik', 'password' => R1_PASSWORD], $w->pemilik);

    // Tiap peran masuk lalu keluar; halaman awalnya terbuka.
    foreach ([['sari@autowrap.test', Role::Kasir], ['tono@autowrap.test', Role::Teknisi], ['hendra@autowrap.test', Role::Pemilik]] as [$email, $role]) {
        $this->post('/login', ['email' => $email, 'password' => R1_PASSWORD])->assertRedirect($role->homeRoute());
        $this->assertAuthenticated();
        $this->get($role->homeRoute())->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    // Kata sandi salah dan staf yang belum masuk.
    $this->from('/login')->post('/login', ['email' => 'sari@autowrap.test', 'password' => 'salah-salah'])
        ->assertSessionHasErrors(['login' => 'Email atau kata sandi salah.']);
    $this->assertGuest();
    $this->get('/kasir/antrean')->assertRedirect('/login');
    $this->get('/pemilik/laporan')->assertRedirect('/login');

    // UC-17 alternatif: Teknisi yang membuka URL laporan ditolak dengan pesan halaman khusus Pemilik.
    $this->post('/login', ['email' => 'tono@autowrap.test', 'password' => R1_PASSWORD])->assertRedirect(Role::Teknisi->homeRoute());
    $this->get('/pemilik/laporan')->assertForbidden()->assertSee('Halaman ini khusus Pemilik.');
    $this->get('/kasir/antrean')->assertForbidden()->assertSee('Halaman ini khusus Kasir.');
    $this->post('/logout');

    // Pemilik menonaktifkan Kasir yang sedang masuk: permintaan berikutnya keluar ke login (TC-11) dan tidak bisa masuk lagi.
    $this->post('/login', ['email' => 'sari@autowrap.test', 'password' => R1_PASSWORD]);
    $this->get('/kasir/antrean')->assertOk();
    $users->deactivate($w->kasir, $w->pemilik);
    auth()->forgetGuards();
    $this->get('/kasir/antrean')->assertRedirect('/login');
    $this->assertGuest();
    $this->from('/login')->post('/login', ['email' => 'sari@autowrap.test', 'password' => R1_PASSWORD])
        ->assertSessionHasErrors(['login' => 'Email atau kata sandi salah.']);
    $this->assertGuest();

    // Diaktifkan kembali dan kata sandinya diatur ulang Pemilik: sandi lama tidak berlaku lagi, yang baru berlaku.
    $users->activate($w->kasir, $w->pemilik);
    $users->resetPassword($w->kasir, 'sandi-baru-317', $w->pemilik);
    $this->from('/login')->post('/login', ['email' => 'sari@autowrap.test', 'password' => R1_PASSWORD])->assertSessionHasErrors('login');
    $this->post('/login', ['email' => 'sari@autowrap.test', 'password' => 'sandi-baru-317'])->assertRedirect(Role::Kasir->homeRoute());
    $this->post('/logout');

    // Aturan yang menjaga bengkel tetap berjalan: tidak boleh menonaktifkan diri sendiri, dan teknisi yang masih
    // memegang pesanan mendatang tidak boleh dinonaktifkan sebelum pesanannya dialihkan.
    expect(fn () => $users->deactivate($w->pemilik, $w->pemilik))->toThrow(MasterDataRuleViolation::class);
    $booking = Scenario::booking($w->cuci, '2026-12-08 10:00');
    $this->queue->assignTechnician($booking, $w->wawan->id, $w->kasir);
    expect(fn () => $users->deactivate($w->wawan, $w->pemilik))->toThrow(MasterDataRuleViolation::class, 'pesanan');

    $this->queue->assignTechnician($booking, $w->tono->id, $w->kasir);
    expect($users->deactivate($w->wawan, $w->pemilik)->is_active)->toBeFalse();
    expect(fn () => $this->queue->assignTechnician($booking, $w->wawan->id, $w->kasir))->toThrow(ValidationException::class);
});

// =================================================================================================================
// Hak akses di lapisan Service (lapis kedua setelah middleware rute)
// =================================================================================================================

it('matriks hak akses R1: setiap operasi hanya dapat dijalankan peran yang berhak, dengan isian yang sah', function () {
    $w = $this->w;
    $actors = ['pemilik' => $w->pemilik, 'kasir' => $w->kasir, 'teknisi' => $w->tono];

    $actual = [];
    $expected = [];

    foreach (r1Permissions() as $operation => $allowedRoles) {
        foreach ($actors as $role => $actor) {
            $actual[$operation][$role] = r1Allowed(fn () => r1Attempt($operation, $actor, $w));
            $expected[$operation][$role] = in_array($role, $allowedRoles, true);
        }
    }

    expect($actual)->toBe($expected);
});

it('akun Pemilik yang sudah dinonaktifkan ditolak oleh semua Service khusus Pemilik', function () {
    $w = $this->w;
    $second = app(UserService::class)->create(['name' => 'Hendra Pemilik', 'email' => 'hendra@autowrap.test', 'role' => 'pemilik', 'password' => R1_PASSWORD], $w->pemilik);
    app(UserService::class)->deactivate($second, $w->pemilik);

    foreach (['laporan harian', 'stok masuk', 'layanan: buat', 'pengguna: daftar', 'pengaturan: simpan'] as $operation) {
        expect(r1Allowed(fn () => r1Attempt($operation, $second->fresh(), $w)))->toBeFalse();
    }
});
