<?php

use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Tindakan Kasir atas satu pesanan (T-204, T-205, T-211): tugaskan teknisi, ubah jam, pindah area, batalkan
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
    $this->area = Scenario::area('A1');
    $this->service = Scenario::service(60);
});

/** Pesanan sungguhan (slot dan riwayat awal) pukul 10.00-11.00 di $date. */
function actionBooking(string $date = '2026-12-07'): Booking
{
    return Scenario::booking(test()->service, $date.' 10:00');
}

/** Jam slot yang dipegang pesanan, urut. */
function heldSlots(Booking $booking): array
{
    return BookingSlot::query()
        ->where('booking_id', $booking->id)
        ->orderBy('slot_start')
        ->get()
        ->map(fn (BookingSlot $slot): string => $slot->slot_start->format('Y-m-d H:i').'@'.$slot->work_area_id)
        ->all();
}

// --- Tugaskan teknisi (PATCH /bookings/{id}/technician) --------------------------------------------------

it('menugaskan teknisi dari papan dan kembali ke barisnya dengan pesan hasil', function () {
    $agus = Scenario::teknisi(['name' => 'Agus Santoso']);
    $booking = actionBooking();
    $plate = $booking->vehicle->plate_number;

    $this->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => $agus->id])
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHas('ok', "$plate ditugaskan ke Agus Santoso.")
        ->assertSessionHas('flash_row', $booking->id);

    expect($booking->fresh()->technician_id)->toBe($agus->id);
});

it('dari halaman detail menugaskan lalu kembali ke detail', function () {
    $agus = Scenario::teknisi();
    $booking = actionBooking();

    $this->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => $agus->id, 'from' => 'detail'])
        ->assertRedirect('/kasir/pesanan/'.$booking->id);
});

it('mengganti dan melepas penugasan', function () {
    $agus = Scenario::teknisi(['name' => 'Agus Santoso']);
    $dedi = Scenario::teknisi(['name' => 'Dedi Pratama']);
    $booking = actionBooking();
    $plate = $booking->vehicle->plate_number;
    $url = HttpScenario::url('bookings.technician', $booking);

    $this->patch($url, ['technician_id' => $agus->id]);
    $this->patch($url, ['technician_id' => $dedi->id])->assertSessionHas('ok', "$plate ditugaskan ke Dedi Pratama.");
    expect($booking->fresh()->technician_id)->toBe($dedi->id);

    $this->patch($url, ['technician_id' => ''])->assertSessionHas('ok', "$plate belum punya teknisi.");
    expect($booking->fresh()->technician_id)->toBeNull();
});

it('teknisi yang ditugaskan langsung melihat tugasnya di Tugas saya', function () {
    $agus = Scenario::teknisi();
    $booking = actionBooking();
    $plate = $booking->vehicle->plate_number;

    $this->get('/kasir/antrean')->assertOk();
    $this->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => $agus->id]);

    $this->actingAs($agus)->get('/teknisi/tugas')->assertOk()->assertSee($plate)->assertSee('1 tugas hari ini');
});

it('menolak teknisi nonaktif, bukan teknisi, atau tidak ada: galat di isian dan dialog dibuka lagi', function (callable $makeId) {
    $booking = actionBooking();

    $this->from('/kasir/antrean')
        ->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => $makeId(), '_dialog' => 'tugaskan'])
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHasErrors(['technician_id' => 'Pilih teknisi yang aktif.'])
        ->assertSessionHas('open_dialog', 'tugaskan');

    expect($booking->fresh()->technician_id)->toBeNull();
})->with([
    'teknisi nonaktif' => [fn (): int => Scenario::teknisi(['is_active' => false])->id],
    'bukan teknisi' => [fn (): int => Scenario::pemilik()->id],
    'tidak ada' => [fn (): int => 999999],
]);

it('menolak isian teknisi yang bukan angka', function () {
    $booking = actionBooking();

    $this->from('/kasir/antrean')
        ->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => 'abc'])
        ->assertSessionHasErrors(['technician_id' => 'Pilih teknisi yang aktif.']);
});

it('penugasan terkunci setelah Selesai: pesan aturan, bukan galat', function () {
    $agus = Scenario::teknisi();
    $booking = actionBooking();
    $booking->update(['stage' => Stage::Selesai]);

    $this->patch(HttpScenario::url('bookings.technician', $booking), ['technician_id' => $agus->id])
        ->assertSessionHas('error', 'Teknisi tidak dapat diubah setelah pesanan Selesai, Diambil, atau Batal.');

    expect($booking->fresh()->technician_id)->toBeNull();
});

// --- Ubah jam (PATCH /bookings/{id}/schedule) --------------------------------------------------------------

it('memindahkan pesanan ke jam dan tanggal baru, melepas slot lama, dan kembali ke detail', function () {
    $booking = actionBooking();
    expect(heldSlots($booking))->toBe(['2026-12-07 10:00@'.$this->area->id, '2026-12-07 10:30@'.$this->area->id]);

    $this->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-08', 'time' => '13:00'])
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHas('ok', 'Jam diubah menjadi Sel, 8 Des, 13.00-14.00 di area A1.');

    $fresh = $booking->fresh();
    expect($fresh->start_at->format('Y-m-d H:i'))->toBe('2026-12-08 13:00')
        ->and($fresh->end_at->format('Y-m-d H:i'))->toBe('2026-12-08 14:00')
        ->and(heldSlots($booking))->toBe(['2026-12-08 13:00@'.$this->area->id, '2026-12-08 13:30@'.$this->area->id]);
});

it('jam lama yang dilepas bisa dipesan orang lain', function () {
    $booking = actionBooking();
    $this->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-08', 'time' => '13:00']);

    $other = Scenario::booking($this->service, '2026-12-07 10:00');

    expect($other->work_area_id)->toBe($this->area->id);
});

it('jam bentrok: pesan, hingga 3 saran jam, dialog dibuka lagi, dan pesanan tidak berubah', function () {
    $booking = actionBooking();
    Scenario::booking($this->service, '2026-12-07 12:00'); // area tunggal terisi 12.00-13.00

    $this->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-07', 'time' => '12:00'])
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHas('open_dialog', 'ubah-jam')
        ->assertSessionHas('slot_taken', fn (array $taken): bool => $taken['context'] === 'reschedule'
            && $taken['requested'] === '12:00'
            && $taken['message'] === 'Jam 12.00 sudah terisi. Pilih salah satu jam kosong terdekat.'
            && count($taken['times']) === 3
            && collect($taken['times'])->every(fn (string $time): bool => preg_match('/^\d{2}:\d{2}$/', $time) === 1));

    expect($booking->fresh()->start_at->format('H:i'))->toBe('10:00');
});

it('detail menampilkan jam penuh dan saran jam sebagai tombol kirim ulang dengan tanggal yang sama', function () {
    $booking = actionBooking();
    Scenario::booking($this->service, '2026-12-07 12:00');

    $this->followingRedirects()
        ->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-07', 'time' => '12:00', '_dialog' => 'ubah-jam'])
        ->assertOk()
        ->assertSee('Jam tersebut penuh')
        ->assertSee('Jam 12.00 sudah terisi. Pilih salah satu jam kosong terdekat.')
        ->assertSee('Jam kosong terdekat')
        ->assertSee('name="date" value="2026-12-07"', false)
        ->assertSee('name="time" value="', false);
});

it('memilih saran jam menyimpan jam baru', function () {
    $booking = actionBooking();
    Scenario::booking($this->service, '2026-12-07 12:00');

    $this->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-07', 'time' => '14:00'])
        ->assertSessionHas('ok', 'Jam diubah menjadi Sen, 7 Des, 14.00-15.00 di area A1.');
});

it('aturan jam dari service tampil sebagai galat isian di dialog Ubah jam', function (array $payload, string $field, string $message) {
    $booking = actionBooking();

    $this->patch(HttpScenario::url('bookings.schedule', $booking), $payload)
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHasErrors([$field => $message])
        ->assertSessionHas('open_dialog', 'ubah-jam');

    expect($booking->fresh()->start_at->format('H:i'))->toBe('10:00');
})->with([
    'jam sudah lewat' => [['date' => '2026-12-07', 'time' => '08:00'], 'time', 'Jam yang dipilih sudah lewat. Pilih jam lain.'],
    'bukan kelipatan 30 menit' => [['date' => '2026-12-08', 'time' => '10:15'], 'time', 'Jam harus kelipatan 30 menit.'],
    'selesai melewati jam tutup' => [['date' => '2026-12-08', 'time' => '20:30'], 'time', 'Jam yang dipilih membuat layanan selesai melewati jam tutup (21:00).'],
    'tanggal di masa lalu' => [['date' => '2026-12-06', 'time' => '10:00'], 'date', 'Tanggal pemesanan tidak boleh di masa lalu.'],
    'melewati batas pemesanan' => [['date' => '2027-03-01', 'time' => '10:00'], 'date', 'Pemesanan paling jauh 30 hari ke depan.'],
]);

it('hari tutup ditolak dengan alasannya', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '2'); // Selasa
    $booking = actionBooking();

    $this->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-08', 'time' => '10:00'])
        ->assertSessionHasErrors(['date' => 'Bengkel tutup pada tanggal tersebut. Pilih tanggal lain.']);
});

it('isian jam dan tanggal kosong atau salah format ditolak dengan kalimat 04-UIUX-FLOW', function (array $payload, string $field, string $message) {
    $booking = actionBooking();

    $this->from('/kasir/pesanan/'.$booking->id)
        ->patch(HttpScenario::url('bookings.schedule', $booking), $payload)
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'jam kosong' => [['date' => '2026-12-08'], 'time', 'Pilih jam pengerjaan yang masih kosong.'],
    'tanggal kosong' => [['time' => '10:00'], 'date', 'Pilih tanggal pengerjaan.'],
    'tanggal salah format' => [['date' => '8 Desember', 'time' => '10:00'], 'date', 'Format tanggal tidak valid.'],
    'jam salah format' => [['date' => '2026-12-08', 'time' => '10.00'], 'time', 'Format jam tidak valid, contoh 14:30.'],
]);

it('hanya pesanan Menunggu yang bisa diubah jamnya', function () {
    $booking = actionBooking();
    $booking->update(['stage' => Stage::Dikerjakan]);

    $this->patch(HttpScenario::url('bookings.schedule', $booking), ['date' => '2026-12-08', 'time' => '10:00'])
        ->assertSessionHas('error', 'Jam hanya dapat diubah untuk pesanan berstatus Menunggu.');
});

// --- Pindah area (PATCH /bookings/{id}/area) -----------------------------------------------------------------

it('memindahkan pesanan ke area kosong pada jam yang sama', function () {
    $a2 = Scenario::area('A2');
    $booking = actionBooking();

    $this->patch(HttpScenario::url('bookings.area', $booking), ['work_area_id' => $a2->id])
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHas('ok', 'Pesanan dipindah ke area A2.');

    expect($booking->fresh()->work_area_id)->toBe($a2->id)
        ->and(heldSlots($booking))->toBe(['2026-12-07 10:00@'.$a2->id, '2026-12-07 10:30@'.$a2->id]);
});

it('boleh memindahkan area pesanan yang sedang Dikerjakan atau QC', function (Stage $stage) {
    $a2 = Scenario::area('A2');
    $booking = actionBooking();
    $booking->update(['stage' => $stage]);

    $this->patch(HttpScenario::url('bookings.area', $booking), ['work_area_id' => $a2->id])
        ->assertSessionHas('ok', 'Pesanan dipindah ke area A2.');
})->with([Stage::Dikerjakan, Stage::Qc]);

it('area tujuan yang terisi: pesan menyebut jam terisi, dialog dibuka lagi, dan area tidak berubah', function () {
    $a2 = Scenario::area('A2');
    $booking = actionBooking();
    Scenario::booking($this->service, '2026-12-07 10:00'); // menempati A2 pada jam yang sama

    $this->patch(HttpScenario::url('bookings.area', $booking), ['work_area_id' => $a2->id, '_dialog' => 'pindah-area'])
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHas('open_dialog', 'pindah-area')
        ->assertSessionHas('slot_taken', fn (array $taken): bool => $taken['context'] === null
            && $taken['times'] === []
            && $taken['message'] === 'Area A2 sudah terisi 10.00-11.00. Pilih area atau jam lain.');

    expect($booking->fresh()->work_area_id)->toBe($this->area->id);
});

it('detail menampilkan pesan area terisi di dialog Pindah area', function () {
    $a2 = Scenario::area('A2');
    $booking = actionBooking();
    Scenario::booking($this->service, '2026-12-07 10:00');

    $this->followingRedirects()
        ->patch(HttpScenario::url('bookings.area', $booking), ['work_area_id' => $a2->id, '_dialog' => 'pindah-area'])
        ->assertOk()
        ->assertSee('Area A2 sudah terisi 10.00-11.00. Pilih area atau jam lain.');
});

it('menolak area nonaktif atau tidak ada', function (callable $makeId) {
    $booking = actionBooking();

    $this->patch(HttpScenario::url('bookings.area', $booking), ['work_area_id' => $makeId()])
        ->assertSessionHasErrors(['work_area_id' => 'Pilih area kerja yang aktif.'])
        ->assertSessionHas('open_dialog', 'pindah-area');

    expect($booking->fresh()->work_area_id)->toBe($this->area->id);
})->with([
    'area nonaktif' => [fn (): int => WorkArea::factory()->inactive()->create(['name' => 'Z9'])->id],
    'area tidak ada' => [fn (): int => 999999],
]);

it('isian area kosong atau bukan angka ditolak', function (array $payload, string $message) {
    $booking = actionBooking();

    $this->from('/kasir/pesanan/'.$booking->id)
        ->patch(HttpScenario::url('bookings.area', $booking), $payload)
        ->assertSessionHasErrors(['work_area_id' => $message]);
})->with([
    'kosong' => [[], 'Pilih area kerja yang kosong.'],
    'bukan angka' => [['work_area_id' => 'abc'], 'Pilih area kerja yang aktif.'],
]);

it('area terkunci setelah Selesai', function () {
    $a2 = Scenario::area('A2');
    $booking = actionBooking();
    $booking->update(['stage' => Stage::Selesai]);

    $this->patch(HttpScenario::url('bookings.area', $booking), ['work_area_id' => $a2->id])
        ->assertSessionHas('error', 'Area kerja hanya dapat dipindahkan saat pesanan masih Menunggu, Dikerjakan, atau QC.');
});

// --- Batalkan (PATCH /bookings/{id}/cancel) ----------------------------------------------------------------------

it('membatalkan pesanan Menunggu dengan alasan: slot dibuka, riwayat tercatat, kembali ke papan', function () {
    $booking = actionBooking();
    $plate = $booking->vehicle->plate_number;

    $this->patch(HttpScenario::url('bookings.cancel', $booking), ['reason' => 'Pelanggan tidak datang'])
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHas('ok', "Pesanan $plate dibatalkan. Jamnya dibuka kembali.");

    $fresh = $booking->fresh();
    expect($fresh->stage)->toBe(Stage::Batal)
        ->and($fresh->cancel_reason)->toBe('Pelanggan tidak datang')
        ->and(heldSlots($booking))->toBe([])
        ->and(Scenario::logs($booking))->toBe([
            [null, 'menunggu', null, null],
            ['menunggu', 'batal', $this->kasir->id, 'Pelanggan tidak datang'],
        ]);
});

it('pesanan yang dibatalkan hilang dari papan dan jamnya bisa dipesan lagi', function () {
    $booking = actionBooking();
    $this->patch(HttpScenario::url('bookings.cancel', $booking), ['reason' => 'Dibatalkan pelanggan']);

    $this->getJson('/kasir/antrean/data')->assertJsonPath('counts.total', 0);
    expect(Scenario::booking($this->service, '2026-12-07 10:00')->work_area_id)->toBe($this->area->id);
});

it('batal wajib beralasan, tidak lebih dari 255 karakter, dan pesanan tidak berubah', function (array $payload, string $message) {
    $booking = actionBooking();

    $this->from('/kasir/pesanan/'.$booking->id)
        ->patch(HttpScenario::url('bookings.cancel', $booking), ['_dialog' => 'batalkan', ...$payload])
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHasErrors(['reason' => $message])
        ->assertSessionHasInput('_dialog', 'batalkan');

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu);
})->with([
    'tanpa alasan' => [[], 'Tulis alasan agar tercatat di riwayat.'],
    'hanya spasi' => [['reason' => '   '], 'Tulis alasan agar tercatat di riwayat.'],
    'terlalu panjang' => [['reason' => str_repeat('x', 256)], 'Alasan maksimal 255 karakter.'],
]);

it('batal dari detail yang gagal kembali ke detail, dari papan kembali ke barisnya', function () {
    $booking = actionBooking();
    $booking->update(['stage' => Stage::Dikerjakan]);
    $url = HttpScenario::url('bookings.cancel', $booking);

    $this->patch($url, ['reason' => 'Coba batal'])
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHas('error', 'Hanya pesanan berstatus Menunggu yang dapat dibatalkan.');

    $this->patch($url, ['reason' => 'Coba batal', 'from' => 'detail'])
        ->assertRedirect('/kasir/pesanan/'.$booking->id)
        ->assertSessionHas('error', 'Hanya pesanan berstatus Menunggu yang dapat dibatalkan.');

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);
});
