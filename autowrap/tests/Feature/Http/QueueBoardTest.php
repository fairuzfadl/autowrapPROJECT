<?php

use App\Enums\Stage;
use App\Models\Booking;
use App\Models\User;
use App\Services\QueueService;
use App\Support\BusinessSettings;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S6 Antrean hari ini (T-207) dan polling papan (T-208)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
    $this->area = Scenario::area('A1');
    $this->service = Scenario::service(60);
});

/** Pesanan mentah di layanan dan area tes ini, dengan plat yang bisa dicari di HTML. */
function boardBooking(string $start, ?Stage $stage = null, ?User $technician = null, string $plate = 'D 1111 AA', int $minutes = 60): Booking
{
    return HttpScenario::booking($start, $stage, $technician, $plate, $minutes, [
        'service_id' => test()->service->id,
        'work_area_id' => test()->area->id,
    ]);
}

it('menampilkan papan kosong dengan ajakan mencatat walk-in', function () {
    $this->get('/kasir/antrean')
        ->assertOk()
        ->assertSee('Antrean hari ini')
        ->assertSee('Sen, 7 Des')
        ->assertSee('Belum ada pesanan hari ini.')
        ->assertSee('+ Walk-in');
});

it('menampilkan pesanan hari ini saja, urut jam mulai, tanpa yang Batal', function () {
    boardBooking('2026-12-07 08:00', plate: 'D 1111 AA');
    boardBooking('2026-12-07 06:00', Stage::Selesai, plate: 'D 3333 CC');
    boardBooking('2026-12-07 07:00', Stage::Dikerjakan, plate: 'D 2222 BB');
    boardBooking('2026-12-07 09:00', Stage::Batal, plate: 'D 4444 DD');
    boardBooking('2026-12-08 10:00', plate: 'D 5555 EE');
    boardBooking('2026-12-06 10:00', plate: 'D 6666 FF');

    $this->get('/kasir/antrean')
        ->assertOk()
        ->assertSeeInOrder(['D 3333 CC', 'D 2222 BB', 'D 1111 AA'])
        ->assertDontSee('D 4444 DD')
        ->assertDontSee('D 5555 EE')
        ->assertDontSee('D 6666 FF')
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 3);
});

it('menulis akibat tindakan pada tombol utama tiap tahap (04-UIUX-FLOW F5)', function () {
    boardBooking('2026-12-07 08:00', Stage::Menunggu, plate: 'D 1111 AA');
    boardBooking('2026-12-07 09:00', Stage::Dikerjakan, plate: 'D 2222 BB');
    boardBooking('2026-12-07 10:00', Stage::Qc, plate: 'D 3333 CC');
    boardBooking('2026-12-07 11:00', Stage::Selesai, plate: 'D 4444 DD');
    boardBooking('2026-12-07 12:00', Stage::Diambil, plate: 'D 5555 EE');

    $this->get('/kasir/antrean')
        ->assertSee('Mulai kerjakan')
        ->assertSee('Tandai QC')
        ->assertSee('Tandai Selesai')
        ->assertSee('Tandai Diambil')
        ->assertSee('Tidak ada tahap berikutnya.');
});

it('menghitung ringkasan per tahap dan Terlambat untuk bilah filter', function () {
    boardBooking('2026-12-07 08:00', Stage::Menunggu, plate: 'D 1111 AA');
    boardBooking('2026-12-07 07:00', Stage::Dikerjakan, plate: 'D 2222 BB'); // berakhir 08.00, kini 08.30: terlambat
    boardBooking('2026-12-07 06:00', Stage::Selesai, plate: 'D 3333 CC');

    $this->get('/kasir/antrean')->assertViewHas('counts', fn (array $counts): bool => $counts['menunggu'] === 1
        && $counts['dikerjakan'] === 1
        && $counts['qc'] === 0
        && $counts['selesai'] === 1
        && $counts['diambil'] === 0
        && $counts['late'] === 1
        && $counts['total'] === 3);
});

it('menandai baris terlambat dengan tepi merah dan lencana Terlambat, bukan warna saja', function () {
    boardBooking('2026-12-07 07:00', Stage::Dikerjakan, plate: 'D 2222 BB');

    $this->get('/kasir/antrean')
        ->assertSee('data-late="1"', false)
        ->assertSee('border-stage-terlambat', false)
        ->assertSee('Terlambat');
});

it('tidak menandai terlambat pesanan yang belum lewat atau yang sudah Selesai', function () {
    boardBooking('2026-12-07 08:00', Stage::Menunggu, plate: 'D 1111 AA'); // berakhir 09.00
    boardBooking('2026-12-07 06:00', Stage::Selesai, plate: 'D 3333 CC'); // lewat, tetapi tahap tertutup

    $this->get('/kasir/antrean')
        ->assertDontSee('data-late="1"', false)
        ->assertViewHas('counts', fn (array $counts): bool => $counts['late'] === 0);
});

it('Tugaskan untuk yang belum punya teknisi, nama depan untuk yang sudah, Tanpa teknisi bila tidak bisa lagi ditugaskan', function () {
    $agus = Scenario::teknisi(['name' => 'Agus Santoso']);
    boardBooking('2026-12-07 08:00', Stage::Menunggu, plate: 'D 1111 AA');
    boardBooking('2026-12-07 09:00', Stage::Dikerjakan, $agus, plate: 'D 2222 BB');
    boardBooking('2026-12-07 10:00', Stage::Selesai, plate: 'D 3333 CC');

    $this->get('/kasir/antrean')
        ->assertSee('data-assign', false)
        ->assertSee('teknisi untuk D 1111 AA')
        ->assertSee('Tanpa teknisi')
        ->assertViewHas('rows', function (array $rows): bool {
            $byPlate = collect($rows)->keyBy('plate');

            return $byPlate['D 1111 AA']['technician_short'] === null
                && $byPlate['D 2222 BB']['technician_short'] === 'Agus'
                && $byPlate['D 3333 CC']['technician_short'] === null;
        });
});

it('menampilkan Kirim WhatsApp hanya pada baris Selesai (tempat kosong sprint S2 sudah diisi T-306)', function () {
    boardBooking('2026-12-07 08:00', Stage::Menunggu, plate: 'D 1111 AA');
    boardBooking('2026-12-07 09:00', Stage::Selesai, plate: 'D 3333 CC');

    $page = $this->get('/kasir/antrean');

    $page->assertSee('Kirim WhatsApp')
        ->assertDontSee('data-slot="whatsapp"', false)
        ->assertViewHas('rows', function (array $rows): bool {
            $byPlate = collect($rows)->keyBy('plate');

            return $byPlate['D 1111 AA']['wa'] === null && $byPlate['D 3333 CC']['wa']['reachable'] === true;
        });
});

it('memberi setiap baris jangkar untuk kilatan dan tautan dalam', function () {
    $booking = boardBooking('2026-12-07 08:00');

    $this->get('/kasir/antrean')
        ->assertSee('id="baris-'.$booking->id.'"', false)
        ->assertSee('id="baris-'.$booking->id.'-l"', false)
        ->assertSee(route('kasir.pesanan.show', $booking, false), false);
});

it('membaca filter dari ?tahap= dan menandai tombolnya dengan aria-pressed', function () {
    boardBooking('2026-12-07 08:00', Stage::Qc, plate: 'D 3333 CC');

    $page = $this->get('/kasir/antrean?tahap=qc');
    $page->assertViewHas('filter', 'qc')->assertSee('data-filter="qc"', false)->assertSee('Tampilkan semua');

    expect($page->getContent())
        ->toMatch('/data-filter-btn="qc"\s+aria-pressed="true"/')
        ->toMatch('/data-filter-btn="menunggu"\s+aria-pressed="false"/');

    $this->get('/kasir/antrean?tahap=late')->assertViewHas('filter', 'late');
});

it('mengabaikan filter yang tidak dikenal', function () {
    $this->get('/kasir/antrean?tahap=bukan-tahap')->assertOk()->assertViewHas('filter', fn ($filter): bool => $filter === null);
    $this->get('/kasir/antrean?tahap=batal')->assertOk()->assertViewHas('filter', fn ($filter): bool => $filter === null);
});

it('menampilkan hasil aksi sebelumnya dan mengilatkan barisnya', function () {
    $booking = boardBooking('2026-12-07 08:00');

    $this->withSession(['ok' => 'D 1111 AA sekarang Dikerjakan.', 'flash_row' => $booking->id])
        ->get('/kasir/antrean')
        ->assertSee('D 1111 AA sekarang Dikerjakan.')
        ->assertSee('animate-stage-flash', false);

    $this->withSession(['error' => 'Tahap pesanan sudah berubah menjadi Dikerjakan. Muat ulang halaman lalu coba lagi.'])
        ->get('/kasir/antrean')
        ->assertSee('Tahap pesanan sudah berubah menjadi Dikerjakan. Muat ulang halaman lalu coba lagi.');
});

it('menawarkan hanya teknisi aktif dan layanan aktif pada pilihan papan', function () {
    $agus = Scenario::teknisi(['name' => 'Agus Santoso']);
    Scenario::teknisi(['name' => 'Dedi Nonaktif', 'is_active' => false]);
    Scenario::service(30, name: 'Layanan Nonaktif')->update(['is_active' => false]);

    $this->get('/kasir/antrean')
        ->assertViewHas('technicians', fn ($technicians): bool => $technicians->pluck('id')->all() === [$agus->id])
        ->assertViewHas('services', fn ($services): bool => $services->pluck('id')->all() === [$this->service->id]);
});

it('menyiapkan walk-in: jam mulai otomatis berikutnya, lembar tersedia', function () {
    $this->get('/kasir/antrean')
        ->assertSee('id="walk-in-form"', false)
        ->assertSee('Walk-in baru')
        ->assertViewHas('walkIn', fn (array $info): bool => $info['start_label'] === '08.30'
            && $info['start_time'] === '08:30'
            && $info['closed'] === false
            && $info['ended'] === false);

    $this->travelTo(jakarta('2026-12-07 06:50:00'));
    $this->get('/kasir/antrean')->assertViewHas('walkIn', fn (array $info): bool => $info['start_label'] === '08.00');
});

it('mematikan walk-in dengan alasan tertulis saat bengkel tutup hari ini', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '1'); // Senin

    $this->get('/kasir/antrean')
        ->assertOk()
        ->assertSee('Bengkel tutup hari ini, walk-in tidak dapat dicatat.')
        ->assertDontSee('id="walk-in-form"', false);
});

it('mematikan walk-in dengan alasan tertulis setelah jam operasional', function () {
    $this->travelTo(jakarta('2026-12-07 21:00:00'));

    $this->get('/kasir/antrean')
        ->assertOk()
        ->assertSee('Jam operasional hari ini sudah selesai, walk-in tidak dapat dicatat.')
        ->assertDontSee('id="walk-in-form"', false);
});

// --- Polling (T-208) --------------------------------------------------------------------------------

it('GET /kasir/antrean/data mengirim JSON papan tanpa cache dan tanpa tata letak halaman', function () {
    $first = boardBooking('2026-12-07 08:00', plate: 'D 1111 AA');
    boardBooking('2026-12-07 07:00', Stage::Dikerjakan, plate: 'D 2222 BB');

    $response = $this->getJson('/kasir/antrean/data')
        ->assertOk()
        ->assertJsonStructure(['updated_at', 'hash', 'counts' => ['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'late', 'total'], 'stages', 'html'])
        ->assertJsonPath('updated_at', '08.30')
        ->assertJsonPath('counts.total', 2)
        ->assertJsonPath('counts.late', 1)
        ->assertJsonPath('stages.'.$first->id, ['label' => 'Menunggu', 'plate' => 'D 1111 AA']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json('html'))->toContain('D 1111 AA')->toContain('D 2222 BB')->toContain('data-late="1"')
        ->not->toContain('<html')
        ->not->toContain('animate-stage-flash');
});

it('hash polling pertama sama dengan hash halaman, jadi poll pertama tidak mengganti papan', function () {
    boardBooking('2026-12-07 08:00', plate: 'D 1111 AA');
    boardBooking('2026-12-07 07:00', Stage::Dikerjakan, plate: 'D 2222 BB');

    $pageHash = $this->get('/kasir/antrean')->viewData('hash');
    $dataHash = $this->getJson('/kasir/antrean/data')->json('hash');

    expect($pageHash)->toBeString()->not->toBe('')->toBe($dataHash);
});

it('hash tidak berubah karena jam "Diperbarui" saja, dan berubah saat isi papan berubah', function () {
    $booking = boardBooking('2026-12-07 08:00', plate: 'D 1111 AA', minutes: 120);
    $before = $this->getJson('/kasir/antrean/data')->json('hash');

    $this->travelTo(jakarta('2026-12-07 08:31:00')); // jam berubah, isi papan sama
    expect($this->getJson('/kasir/antrean/data')->json('hash'))->toBe($before);

    app(QueueService::class)->advanceStage($booking, $this->kasir);
    $afterStage = $this->getJson('/kasir/antrean/data');

    expect($afterStage->json('hash'))->not->toBe($before)
        ->and($afterStage->json('stages.'.$booking->id.'.label'))->toBe('Dikerjakan')
        ->and($afterStage->json('counts.dikerjakan'))->toBe(1);
});

it('hash berubah ketika waktu berjalan membuat baris menjadi terlambat', function () {
    boardBooking('2026-12-07 08:00', plate: 'D 1111 AA'); // berakhir 09.00
    $before = $this->getJson('/kasir/antrean/data');

    $this->travelTo(jakarta('2026-12-07 09:01:00'));
    $after = $this->getJson('/kasir/antrean/data');

    expect($before->json('counts.late'))->toBe(0)
        ->and($after->json('counts.late'))->toBe(1)
        ->and($after->json('hash'))->not->toBe($before->json('hash'));
});

it('menyertakan pesanan walk-in baru di polling berikutnya', function () {
    $this->getJson('/kasir/antrean/data')->assertJsonPath('counts.total', 0);

    $this->post('/kasir/walk-in', [
        'service_id' => $this->service->id,
        'car_size' => 'sedang',
        'plate_number' => 'D 7777 ZZ',
        'whatsapp' => '081234567890',
    ])->assertRedirect();

    $this->getJson('/kasir/antrean/data')
        ->assertJsonPath('counts.total', 1)
        ->assertJsonPath('counts.menunggu', 1)
        ->assertJsonFragment(['plate' => 'D 7777 ZZ']);
});
