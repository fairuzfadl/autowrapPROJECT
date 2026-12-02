<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\User;
use App\Services\QueueService;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S7 Tugas saya (T-212, FR-07) dan polling 30 detik
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->teknisi = Scenario::teknisi(['name' => 'Agus Santoso']);
    $this->lain = Scenario::teknisi(['name' => 'Dedi Pratama']);
    $this->actingAs($this->teknisi);
    $this->area = Scenario::area('A1');
    $this->service = Scenario::service(60);
});

/** Pesanan mentah di layanan dan area tes ini. */
function taskBooking(string $start, Stage $stage, ?User $technician, string $plate): Booking
{
    return HttpScenario::booking($start, $stage, $technician, $plate, 60, [
        'service_id' => test()->service->id,
        'work_area_id' => test()->area->id,
    ]);
}

it('menyapa dengan nama depan dan menghitung tugas hari ini', function () {
    taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    taskBooking('2026-12-07 11:00', Stage::Dikerjakan, $this->teknisi, 'D 2222 BB');

    $this->get('/teknisi/tugas')
        ->assertOk()
        ->assertSee('Halo, Agus')
        ->assertDontSee('Halo, Agus Santoso')
        ->assertSee('2 tugas hari ini');
});

it('hanya menampilkan tugas miliknya hari ini, tanpa yang Batal, milik teknisi lain, atau hari lain', function () {
    taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    taskBooking('2026-12-07 11:00', Stage::Dikerjakan, $this->lain, 'D 2222 BB');
    taskBooking('2026-12-07 12:00', Stage::Batal, $this->teknisi, 'D 3333 CC');
    taskBooking('2026-12-08 10:00', Stage::Menunggu, $this->teknisi, 'D 4444 DD');
    taskBooking('2026-12-07 13:00', Stage::Menunggu, null, 'D 5555 EE');

    $this->get('/teknisi/tugas')
        ->assertSee('D 1111 AA')
        ->assertDontSee('D 2222 BB')
        ->assertDontSee('D 3333 CC')
        ->assertDontSee('D 4444 DD')
        ->assertDontSee('D 5555 EE')
        ->assertSee('1 tugas hari ini');
});

it('kartu memuat plat, layanan, ukuran, area, dan jam; satu tombol utama bertulis akibatnya', function () {
    taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    taskBooking('2026-12-07 11:00', Stage::Dikerjakan, $this->teknisi, 'D 2222 BB');

    $this->get('/teknisi/tugas')
        ->assertSee($this->service->name)
        ->assertSee('Sedang')
        ->assertSee('10.00-11.00')
        ->assertSee('Area ')
        ->assertSee('A1')
        ->assertSee('Mulai kerjakan')
        ->assertSee('Tandai QC');
});

it('teknisi tidak punya tombol Selesai, Diambil, mundur, atau batal (FR-07.1)', function () {
    foreach ([Stage::Menunggu, Stage::Dikerjakan, Stage::Qc, Stage::Selesai, Stage::Diambil] as $index => $stage) {
        taskBooking('2026-12-07 '.sprintf('%02d:00', 9 + $index), $stage, $this->teknisi, 'D '.($index + 1).'111 AA');
    }

    $this->get('/teknisi/tugas')
        ->assertDontSee('Tandai Selesai')
        ->assertDontSee('Tandai Diambil')
        ->assertDontSee('Mundur tahap')
        ->assertDontSee('Batalkan')
        ->assertDontSee('name="reason"', false)
        ->assertSee('Menunggu pemeriksaan kasir.')
        ->assertSee('Selesai. Mobil siap diambil pelanggan.')
        ->assertSee('Mobil sudah diambil pelanggan.');
});

it('kartu yang sudah QC, Selesai, atau Diambil turun ke bawah, urutan jam tetap', function () {
    taskBooking('2026-12-07 09:00', Stage::Qc, $this->teknisi, 'D 3333 CC');
    taskBooking('2026-12-07 10:00', Stage::Dikerjakan, $this->teknisi, 'D 2222 BB');
    taskBooking('2026-12-07 11:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    taskBooking('2026-12-07 08:00', Stage::Selesai, $this->teknisi, 'D 4444 DD');

    $this->get('/teknisi/tugas')->assertSeeInOrder(['D 2222 BB', 'D 1111 AA', 'D 3333 CC', 'D 4444 DD']);
});

it('menandai kartu terlambat dengan lencana tertulis', function () {
    taskBooking('2026-12-07 06:00', Stage::Dikerjakan, $this->teknisi, 'D 2222 BB');

    $this->get('/teknisi/tugas')->assertSee('Terlambat');

    $this->travelTo(jakarta('2026-12-07 06:30:00'));
    $this->get('/teknisi/tugas')->assertDontSee('Terlambat');
});

it('tombol foto memakai kamera belakang, jumlah foto tampil, dan formulir tetap berfungsi tanpa JS', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    HttpScenario::photo($booking, PhotoType::Sebelum);
    HttpScenario::photo($booking, PhotoType::Sebelum);

    $this->get('/teknisi/tugas')
        ->assertSee('capture="environment"', false)
        ->assertSee('accept="image/*"', false)
        ->assertSee('action="'.route('bookings.photos.store', $booking).'"', false)
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="type" value="sebelum"', false)
        ->assertSee('name="type" value="sesudah"', false)
        ->assertSee('Foto sebelum (2)')
        ->assertDontSee('Foto sesudah (')
        ->assertSee('Unggah sebelum')
        ->assertSee('Unggah sesudah');
});

it('tombol tahap berformulir PATCH dengan tahap saat ini sebagai expected_from', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');

    $this->get('/teknisi/tugas')
        ->assertSee('action="'.route('bookings.stage', $booking).'"', false)
        ->assertSee('name="_method" value="PATCH"', false)
        ->assertSee('name="action" value="advance"', false)
        ->assertSee('name="expected_from" value="menunggu"', false);
});

it('menyalakan peringatan foto sesudah hanya selama foto sesudah belum ada', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Dikerjakan, $this->teknisi, 'D 1111 AA');

    $this->get('/teknisi/tugas')->assertSee('data-warn-after-photo="Foto sesudah belum diunggah. Tetap tandai QC?"', false);

    HttpScenario::photo($booking, PhotoType::Sesudah);
    $this->get('/teknisi/tugas')->assertDontSee('data-warn-after-photo', false);
});

it('menampilkan hasil aksi sebelumnya dan mengilatkan kartunya', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Dikerjakan, $this->teknisi, 'D 1111 AA');

    $this->withSession(['ok' => 'D 1111 AA sekarang Dikerjakan.', 'flash_row' => $booking->id])
        ->get('/teknisi/tugas')
        ->assertSee('D 1111 AA sekarang Dikerjakan.')
        ->assertSee('animate-stage-flash', false)
        ->assertSee('id="tugas-'.$booking->id.'"', false);
});

it('tanpa tugas: keadaan kosong menjelaskan apa yang terjadi berikutnya', function () {
    $this->get('/teknisi/tugas')
        ->assertOk()
        ->assertSee('0 tugas hari ini')
        ->assertSee('Belum ada tugas.')
        ->assertSee('Kasir akan menugaskan mobil kepada Anda.');
});

it('S7 tidak membuka data pelanggan: tanpa nomor WhatsApp dan tanpa harga', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    $booking->customer->update(['name' => 'Rudi Pelanggan Uji']);

    $this->get('/teknisi/tugas')
        ->assertDontSee($booking->customer->whatsapp)
        ->assertDontSee($booking->customer->name)
        ->assertDontSee('100.000'); // harga pesanan dari pabrik
});

// --- Polling ---------------------------------------------------------------------------------------------------

it('GET /teknisi/tugas/data mengirim JSON kartu tanpa cache dan hanya tugas teknisi itu', function () {
    $mine = taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    taskBooking('2026-12-07 11:00', Stage::Menunggu, $this->lain, 'D 2222 BB');

    $response = $this->getJson('/teknisi/tugas/data')
        ->assertOk()
        ->assertJsonStructure(['updated_at', 'hash', 'stages', 'html'])
        ->assertJsonPath('updated_at', '08.30')
        ->assertJsonPath('stages.'.$mine->id, ['label' => 'Menunggu', 'plate' => 'D 1111 AA']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->json('stages'))->toHaveCount(1)
        ->and($response->json('html'))->toContain('D 1111 AA')->toContain('1 tugas hari ini')
        ->not->toContain('D 2222 BB')
        ->not->toContain('<html');
});

it('hash polling pertama sama dengan hash halaman, tidak berubah karena jam saja, dan berubah saat kartu berubah', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');

    $pageHash = $this->get('/teknisi/tugas')->viewData('hash');
    $first = $this->getJson('/teknisi/tugas/data')->json('hash');
    expect($pageHash)->toBeString()->not->toBe('')->toBe($first);

    $this->travelTo(jakarta('2026-12-07 08:31:00'));
    expect($this->getJson('/teknisi/tugas/data')->json('hash'))->toBe($first);

    app(QueueService::class)->advanceStage($booking, $this->teknisi);
    $after = $this->getJson('/teknisi/tugas/data');
    expect($after->json('hash'))->not->toBe($first)
        ->and($after->json('stages.'.$booking->id.'.label'))->toBe('Dikerjakan');
});

it('foto yang baru diunggah mengubah hash dan hitungan di kartu (kartu diperbarui di tempat)', function () {
    $booking = taskBooking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi, 'D 1111 AA');
    $before = $this->getJson('/teknisi/tugas/data');

    HttpScenario::photo($booking, PhotoType::Sebelum);
    $after = $this->getJson('/teknisi/tugas/data');

    expect($after->json('hash'))->not->toBe($before->json('hash'))
        ->and($after->json('html'))->toContain('Foto sebelum (1)');
});

it('tugas yang baru ditugaskan Kasir muncul di polling berikutnya', function () {
    $this->getJson('/teknisi/tugas/data')->assertJsonPath('stages', []);

    $booking = taskBooking('2026-12-07 10:00', Stage::Menunggu, null, 'D 1111 AA');
    $this->actingAs(Scenario::kasir())->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => $this->teknisi->id]);

    $this->actingAs($this->teknisi)->getJson('/teknisi/tugas/data')
        ->assertJsonPath('stages.'.$booking->id.'.plate', 'D 1111 AA');
});
