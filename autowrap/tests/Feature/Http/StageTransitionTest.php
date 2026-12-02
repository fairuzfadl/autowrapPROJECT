<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| PATCH /bookings/{booking}/stage (T-206, FR-07.1, FR-07.3, UC-12, UC-13)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->teknisi = Scenario::teknisi(['name' => 'Agus Santoso']);
    $this->lain = Scenario::teknisi(['name' => 'Dedi Pratama']);
});

function stageBooking(Stage $stage, ?User $technician = null, string $plate = 'D 1234 AB'): Booking
{
    return HttpScenario::booking('2026-12-07 10:00', $stage, $technician, $plate);
}

function advanceTo(Booking $booking, array $extra = []): array
{
    return ['action' => 'advance', 'expected_from' => $booking->stage->value, ...$extra];
}

// --- Kasir -------------------------------------------------------------------------------------------

it('Kasir memajukan satu tahap, kembali ke barisnya di papan, dan tercatat di riwayat', function () {
    $booking = stageBooking(Stage::Menunggu);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHas('ok', 'D 1234 AB sekarang Dikerjakan.')
        ->assertSessionHas('flash_row', $booking->id);

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan)
        ->and(Scenario::logs($booking))->toBe([['menunggu', 'dikerjakan', $this->kasir->id, null]]);
});

it('papan menampilkan pesan hasil tahap setelah pengalihan', function () {
    $booking = stageBooking(Stage::Menunggu);

    $this->actingAs($this->kasir)->followingRedirects()
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertOk()
        ->assertSee('D 1234 AB sekarang Dikerjakan.')
        ->assertSee('Tandai QC');
});

it('Kasir menjalankan seluruh alur sampai Diambil dengan foto sesudah sudah ada', function () {
    $booking = stageBooking(Stage::Menunggu);
    HttpScenario::photo($booking, PhotoType::Sesudah);
    $this->actingAs($this->kasir);

    foreach (['Dikerjakan', 'Pemeriksaan akhir (QC)', 'Selesai', 'Diambil'] as $label) {
        $this->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking->fresh()))
            ->assertSessionHas('ok', "D 1234 AB sekarang {$label}.");
    }

    expect($booking->fresh()->stage)->toBe(Stage::Diambil)
        ->and(array_column(Scenario::logs($booking), 1))->toBe(['dikerjakan', 'qc', 'selesai', 'diambil']);
});

it('dari halaman detail kembali ke halaman detail', function () {
    $booking = stageBooking(Stage::Menunggu);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking, ['from' => 'detail']))
        ->assertRedirect('/kasir/pesanan/'.$booking->id);
});

it('layar basi tidak memajukan dua tahap: pesan di halaman asal dan tahap tetap', function () {
    $booking = stageBooking(Stage::Dikerjakan);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'advance', 'expected_from' => 'menunggu'])
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHas('error', 'Tahap pesanan sudah berubah menjadi Dikerjakan. Muat ulang halaman lalu coba lagi.')
        ->assertSessionMissing('ok');

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan)
        ->and(Scenario::logs($booking))->toBe([]);
});

it('klik ganda: yang kedua ditolak dengan pesan, tahap akhir hanya satu langkah', function () {
    $booking = stageBooking(Stage::Menunggu);
    $payload = ['action' => 'advance', 'expected_from' => 'menunggu'];
    $this->actingAs($this->kasir);

    $this->patch(HttpScenario::url('bookings.stage', $booking), $payload)->assertSessionHas('ok');
    $this->patch(HttpScenario::url('bookings.stage', $booking), $payload)->assertSessionHas('error');

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);
});

it('menolak aksi, tahap, dan isian yang salah dengan pesan Indonesia', function (array $payload, string $field, string $message) {
    $booking = stageBooking(Stage::Menunggu);

    $this->actingAs($this->kasir)->from('/kasir/antrean')
        ->patch(HttpScenario::url('bookings.stage', $booking), $payload)
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHasErrors([$field => $message]);

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu);
})->with([
    'aksi kosong' => [[], 'action', 'Pilih aksi tahap: maju atau mundur.'],
    'aksi tidak dikenal' => [['action' => 'lompat'], 'action', 'Aksi tahap tidak dikenal.'],
    'tahap asal tidak dikenal' => [['action' => 'advance', 'expected_from' => 'ngawur'], 'expected_from', 'Tahap pesanan tidak dikenal. Muat ulang halaman lalu coba lagi.'],
]);

it('tidak ada tahap setelah Diambil atau dari Batal: pesan aturan, bukan galat', function (Stage $stage, string $message) {
    $booking = stageBooking($stage);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertSessionHas('error', $message);

    expect($booking->fresh()->stage)->toBe($stage);
})->with([
    'Diambil' => [Stage::Diambil, 'Pesanan sudah Diambil, tidak ada tahap berikutnya.'],
    'Batal' => [Stage::Batal, 'Pesanan yang dibatalkan tidak dapat dimajukan.'],
]);

// --- Peringatan foto sesudah (UC-13) --------------------------------------------------------------------

it('Kasir menuju Selesai tanpa foto sesudah ditahan dengan peringatan, belum mengubah tahap', function () {
    $booking = stageBooking(Stage::Qc);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionMissing('ok')
        ->assertSessionHas('confirm_after_photo', fn (array $warning): bool => $warning['booking'] === $booking->id
            && $warning['plate'] === 'D 1234 AB'
            && $warning['question'] === 'Foto sesudah belum diunggah. Tetap tandai Selesai?'
            && $warning['expected_from'] === 'qc'
            && $warning['label'] === 'Tandai Selesai'
            && $warning['url'] === route('bookings.stage', $booking));

    expect($booking->fresh()->stage)->toBe(Stage::Qc);
});

it('peringatan tampil di papan sebagai formulir konfirmasi yang mengirim confirm_no_after_photo', function () {
    $booking = stageBooking(Stage::Qc);

    $this->actingAs($this->kasir)->followingRedirects()
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertOk()
        ->assertSee('Foto sesudah belum diunggah. Tetap tandai Selesai?')
        ->assertSee('name="confirm_no_after_photo" value="1"', false)
        ->assertSee('name="expected_from" value="qc"', false)
        ->assertSee('Tetap tandai Selesai');
});

it('konfirmasi tetap melanjutkan tanpa foto sesudah', function () {
    $booking = stageBooking(Stage::Qc);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking, ['confirm_no_after_photo' => '1']))
        ->assertSessionHas('ok', 'D 1234 AB sekarang Selesai.');

    expect($booking->fresh()->stage)->toBe(Stage::Selesai);
});

it('foto sesudah yang sudah ada melewati peringatan', function () {
    $booking = stageBooking(Stage::Qc);
    HttpScenario::photo($booking, PhotoType::Sesudah);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertSessionHas('ok', 'D 1234 AB sekarang Selesai.')
        ->assertSessionMissing('confirm_after_photo');
});

it('foto sebelum saja tidak menghapus peringatan foto sesudah', function () {
    $booking = stageBooking(Stage::Qc);
    HttpScenario::photo($booking, PhotoType::Sebelum);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertSessionHas('confirm_after_photo');
});

it('peringatan tidak muncul untuk layar basi: yang berlaku pesan tahap sudah berubah', function () {
    $booking = stageBooking(Stage::Qc);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'advance', 'expected_from' => 'dikerjakan'])
        ->assertSessionHas('error', 'Tahap pesanan sudah berubah menjadi Pemeriksaan akhir (QC). Muat ulang halaman lalu coba lagi.')
        ->assertSessionMissing('confirm_after_photo');
});

it('Kasir menuju QC dari Dikerjakan tidak diperingatkan (peringatan hanya untuk langkah teknisi ke QC dan kasir ke Selesai)', function () {
    $booking = stageBooking(Stage::Dikerjakan);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertSessionHas('ok', 'D 1234 AB sekarang Pemeriksaan akhir (QC).');
});

// --- Mundur (FR-07.3) ------------------------------------------------------------------------------------

it('mundur wajib beralasan: tanpa alasan atau hanya spasi ditolak dengan kalimat 04-UIUX-FLOW', function (array $extra) {
    $booking = stageBooking(Stage::Dikerjakan);

    $this->actingAs($this->kasir)->from('/kasir/antrean')
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'rollback', 'expected_from' => 'dikerjakan', ...$extra])
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHasErrors(['reason' => 'Tulis alasan agar tercatat di riwayat.']);

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);
})->with([
    'tanpa alasan' => [[]],
    'alasan kosong' => [['reason' => '']],
    'hanya spasi' => [['reason' => '    ']],
]);

it('mundur dengan alasan: satu tahap ke belakang, alasan masuk riwayat, kembali ke barisnya', function () {
    $booking = stageBooking(Stage::Dikerjakan);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'rollback', 'expected_from' => 'dikerjakan', 'reason' => 'Salah tekan'])
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHas('ok', 'D 1234 AB dikembalikan ke Menunggu.')
        ->assertSessionHas('flash_row', $booking->id);

    expect($booking->fresh()->stage)->toBe(Stage::Menunggu)
        ->and(Scenario::logs($booking))->toBe([['dikerjakan', 'menunggu', $this->kasir->id, 'Salah tekan']]);
});

it('mundur dari Selesai ke QC', function () {
    $booking = stageBooking(Stage::Selesai);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'rollback', 'expected_from' => 'selesai', 'reason' => 'QC tidak lolos'])
        ->assertSessionHas('ok', 'D 1234 AB dikembalikan ke Pemeriksaan akhir (QC).');
});

it('alasan mundur lebih dari 255 karakter ditolak', function () {
    $booking = stageBooking(Stage::Qc);

    $this->actingAs($this->kasir)->from('/kasir/antrean')
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'rollback', 'reason' => str_repeat('a', 256)])
        ->assertSessionHasErrors(['reason' => 'Alasan maksimal 255 karakter.']);
});

it('tidak bisa mundur dari Menunggu atau Batal: pesan aturan', function (Stage $stage, string $message) {
    $booking = stageBooking($stage);

    $this->actingAs($this->kasir)
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'rollback', 'reason' => 'Coba'])
        ->assertSessionHas('error', $message);
})->with([
    'Menunggu' => [Stage::Menunggu, 'Pesanan masih di tahap Menunggu, tidak ada tahap sebelumnya.'],
    'Batal' => [Stage::Batal, 'Pesanan yang dibatalkan tidak dapat dimundurkan.'],
]);

// --- Teknisi (FR-07.1, TC-04, TC-05) --------------------------------------------------------------------

it('Teknisi memajukan tugasnya sendiri dan kembali ke kartunya di Tugas saya', function () {
    $booking = stageBooking(Stage::Menunggu, $this->teknisi);

    $this->actingAs($this->teknisi)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertRedirect('/teknisi/tugas#tugas-'.$booking->id)
        ->assertSessionHas('ok', 'D 1234 AB sekarang Dikerjakan.')
        ->assertSessionHas('flash_row', $booking->id);

    expect(Scenario::logs($booking))->toBe([['menunggu', 'dikerjakan', $this->teknisi->id, null]]);
});

it('Tugas saya menampilkan pesan hasil tahap setelah pengalihan', function () {
    $booking = stageBooking(Stage::Menunggu, $this->teknisi);

    $this->actingAs($this->teknisi)->followingRedirects()
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertOk()
        ->assertSee('D 1234 AB sekarang Dikerjakan.')
        ->assertSee('Tandai QC');
});

it('Teknisi menuju QC tanpa foto sesudah diperingatkan lebih dulu, lalu boleh melanjutkan', function () {
    $booking = stageBooking(Stage::Dikerjakan, $this->teknisi);
    $this->actingAs($this->teknisi);

    $this->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertRedirect('/teknisi/tugas#tugas-'.$booking->id)
        ->assertSessionHas('confirm_after_photo', fn (array $warning): bool => $warning['question'] === 'Foto sesudah belum diunggah. Tetap tandai QC?'
            && $warning['expected_from'] === 'dikerjakan'
            && $warning['label'] === 'Tandai QC');
    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);

    $this->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking, ['confirm_no_after_photo' => '1']))
        ->assertSessionHas('ok', 'D 1234 AB sekarang Pemeriksaan akhir (QC).');
    expect($booking->fresh()->stage)->toBe(Stage::Qc);
});

it('Tugas saya menampilkan peringatan foto sesudah dengan tombol konfirmasi', function () {
    $booking = stageBooking(Stage::Dikerjakan, $this->teknisi);

    $this->actingAs($this->teknisi)->followingRedirects()
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertOk()
        ->assertSee('Foto sesudah belum diunggah. Tetap tandai QC?')
        ->assertSee('name="confirm_no_after_photo" value="1"', false)
        ->assertSee('Tetap tandai QC');
});

it('Teknisi dengan foto sesudah langsung ke QC tanpa peringatan', function () {
    $booking = stageBooking(Stage::Dikerjakan, $this->teknisi);
    HttpScenario::photo($booking, PhotoType::Sesudah);

    $this->actingAs($this->teknisi)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertSessionHas('ok', 'D 1234 AB sekarang Pemeriksaan akhir (QC).');
});

it('TC-05: Teknisi tidak bisa menandai Selesai atau Diambil: 403 dengan penjelasan, tahap tetap', function (Stage $stage) {
    $booking = stageBooking($stage, $this->teknisi);

    $this->actingAs($this->teknisi)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking, ['confirm_no_after_photo' => '1']))
        ->assertForbidden()
        ->assertSee('Teknisi hanya dapat memajukan sampai tahap QC. Tahap Selesai dan Diambil dilakukan oleh Kasir.');

    expect($booking->fresh()->stage)->toBe($stage);
})->with([
    'QC ke Selesai' => [Stage::Qc],
    'Selesai ke Diambil' => [Stage::Selesai],
]);

it('TC-04: Teknisi tidak bisa mengubah tahap pesanan orang lain: 403 tanpa peringatan foto lebih dulu', function () {
    $booking = stageBooking(Stage::Dikerjakan, $this->lain); // tanpa foto sesudah: peringatan tidak boleh muncul dulu

    $this->actingAs($this->teknisi)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertForbidden()
        ->assertSee('Pesanan ini bukan tugas Anda, sehingga tahapnya tidak dapat diubah.')
        ->assertSessionMissing('confirm_after_photo');

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);
});

it('Teknisi tidak bisa mengubah pesanan yang belum ditugaskan', function () {
    $booking = stageBooking(Stage::Menunggu);

    $this->actingAs($this->teknisi)
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertForbidden()
        ->assertSee('Pesanan ini bukan tugas Anda, sehingga tahapnya tidak dapat diubah.');
});

it('Teknisi tidak bisa mundur tahap: 403, hak mundur hanya Kasir', function () {
    $booking = stageBooking(Stage::Dikerjakan, $this->teknisi);

    $this->actingAs($this->teknisi)
        ->patch(HttpScenario::url('bookings.stage', $booking), ['action' => 'rollback', 'expected_from' => 'dikerjakan', 'reason' => 'Ingin mundur'])
        ->assertForbidden()
        ->assertSee('Hanya Kasir yang dapat memundurkan tahap pesanan.');

    expect($booking->fresh()->stage)->toBe(Stage::Dikerjakan);
});

it('Pemilik tidak bisa mengubah tahap: 403 dari pembatasan peran', function () {
    $booking = stageBooking(Stage::Menunggu);

    $this->actingAs(Scenario::pemilik())
        ->patch(HttpScenario::url('bookings.stage', $booking), advanceTo($booking))
        ->assertForbidden()
        ->assertSee('Halaman ini khusus Kasir dan Teknisi.');
});
