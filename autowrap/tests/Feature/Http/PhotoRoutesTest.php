<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\BookingPhoto;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Foto pengerjaan lewat HTTP (T-213, FR-10.1, UC-13): unggah, tampil terotorisasi, hapus
|--------------------------------------------------------------------------
|
| Berkas ada di disk lokal PRIVAT; satu-satunya jalan ke sana adalah rute terotorisasi. PhotoService
| menguji isi berkasnya (PhotoServiceTest); di sini yang diuji adalah rute, peran, jawaban JSON dan pengalihan.
|
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->teknisi = Scenario::teknisi();
    $this->lain = Scenario::teknisi();
    $this->booking = HttpScenario::booking('2026-12-07 10:00', Stage::Menunggu, $this->teknisi);
    $this->url = HttpScenario::url('bookings.photos.store', $this->booking);
    $this->json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
});

// --- Unggah ---------------------------------------------------------------------------------------------------

it('unggah XHR dari Kasir dijawab JSON ok, berkas masuk disk privat, baris foto tercatat', function () {
    $this->actingAs($this->kasir)->withHeaders($this->json)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload()])
        ->assertOk()
        ->assertExactJson(['ok' => true, 'message' => 'Foto sebelum terunggah.']);

    $photo = BookingPhoto::query()->firstOrFail();
    expect($photo->booking_id)->toBe($this->booking->id)
        ->and($photo->type)->toBe(PhotoType::Sebelum)
        ->and($photo->uploaded_by)->toBe($this->kasir->id);
    Storage::disk('local')->assertExists($photo->file_path);
});

it('unggah dari Teknisi yang ditugaskan berhasil, jenis sesudah tercatat', function () {
    $this->actingAs($this->teknisi)->withHeaders($this->json)
        ->post($this->url, ['type' => 'sesudah', 'photo' => HttpScenario::upload()])
        ->assertOk()
        ->assertJsonPath('message', 'Foto sesudah terunggah.');

    expect(BookingPhoto::query()->firstOrFail()->type)->toBe(PhotoType::Sesudah);
});

it('beberapa foto per jenis diperbolehkan', function () {
    $this->actingAs($this->teknisi)->withHeaders($this->json);

    foreach ([1, 2] as $ignored) {
        $this->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload()])->assertOk();
    }

    expect(BookingPhoto::query()->where('type', 'sebelum')->count())->toBe(2);
});

it('Teknisi lain tidak boleh mengunggah ke pesanan ini: 403 dan tidak ada berkas', function () {
    $this->actingAs($this->lain)->withHeaders($this->json)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload()])
        ->assertForbidden();

    expect(BookingPhoto::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('pesanan Batal menolak unggahan dengan 409 dan pesan', function () {
    $this->booking->update(['stage' => Stage::Batal]);

    $this->actingAs($this->kasir)->withHeaders($this->json)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload()])
        ->assertStatus(409)
        ->assertJsonPath('message', 'Pesanan sudah dibatalkan, foto tidak dapat diunggah.');
});

it('berkas yang bukan foto dijawab 422 dengan pesan Indonesia dari PhotoService', function () {
    $this->actingAs($this->kasir)->withHeaders($this->json)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload('catatan.txt', "bukan gambar\n")])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Berkas harus berupa foto JPEG, PNG, atau WebP.')
        ->assertJsonPath('errors.photo.0', 'Berkas harus berupa foto JPEG, PNG, atau WebP.');

    expect(BookingPhoto::query()->count())->toBe(0);
});

it('tanpa berkas dijawab 422 meminta memilih foto', function () {
    $this->actingAs($this->kasir)->withHeaders($this->json)
        ->post($this->url, ['type' => 'sebelum'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Pilih foto terlebih dahulu.');
});

it('jenis foto wajib sebelum atau sesudah', function (?string $type) {
    $this->actingAs($this->kasir)->withHeaders($this->json)
        ->post($this->url, ['type' => $type, 'photo' => HttpScenario::upload()])
        ->assertStatus(422)
        ->assertJsonPath('errors.type.0', 'Pilih jenis foto: sebelum atau sesudah.');
})->with([null, 'tengah', 'SEBELUM']);

it('formulir biasa tanpa JS: Kasir kembali ke detail pada bagian foto dengan pesan', function () {
    $this->actingAs($this->kasir)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload()])
        ->assertRedirect('/kasir/pesanan/'.$this->booking->id.'#foto')
        ->assertSessionHas('ok', 'Foto sebelum terunggah.')
        ->assertSessionHas('flash_row', $this->booking->id);
});

it('formulir biasa tanpa JS: Teknisi kembali ke kartunya di Tugas saya', function () {
    $this->actingAs($this->teknisi)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload()])
        ->assertRedirect('/teknisi/tugas#tugas-'.$this->booking->id)
        ->assertSessionHas('ok', 'Foto sebelum terunggah.');
});

it('formulir biasa yang ditolak mengalihkan dengan pesan galat, bukan 422', function () {
    $this->actingAs($this->teknisi)
        ->post($this->url, ['type' => 'sebelum', 'photo' => HttpScenario::upload('catatan.txt', "bukan gambar\n")])
        ->assertRedirect('/teknisi/tugas#tugas-'.$this->booking->id)
        ->assertSessionHas('error', 'Berkas harus berupa foto JPEG, PNG, atau WebP.');

    $this->actingAs($this->kasir)
        ->post($this->url, ['type' => 'sebelum'])
        ->assertRedirect('/kasir/pesanan/'.$this->booking->id.'#foto')
        ->assertSessionHas('error', 'Pilih foto terlebih dahulu.');
});

// --- Tampil terotorisasi ----------------------------------------------------------------------------------------------

it('foto disajikan sebagai JPEG privat kepada Kasir, Pemilik, dan Teknisi yang ditugaskan', function (string $role) {
    $photo = HttpScenario::photo($this->booking);
    $actor = match ($role) {
        'kasir' => $this->kasir,
        'pemilik' => Scenario::pemilik(),
        'teknisi' => $this->teknisi,
    };

    $response = $this->actingAs($actor)->get(route('photos.show', $photo, false))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and(substr($response->streamedContent(), 0, 3))->toBe("\xFF\xD8\xFF"); // awal berkas JPEG
})->with(['kasir', 'pemilik', 'teknisi']);

it('Teknisi lain tidak bisa membuka foto pesanan ini (tutup IDOR antar teknisi)', function () {
    $photo = HttpScenario::photo($this->booking);

    $this->actingAs($this->lain)->get(route('photos.show', $photo, false))
        ->assertForbidden()
        ->assertSee('Foto ini bukan dari pesanan milik Anda.');
});

it('tamu diarahkan masuk dan berkas tidak punya alamat langsung', function () {
    $photo = HttpScenario::photo($this->booking);

    $this->get(route('photos.show', $photo, false))->assertRedirect('/login');

    // Rute bawaan /storage milik disk lokal hanya melayani URL bertanda tangan, dan tidak ada kode kita yang membuatnya:
    // tanpa tanda tangan jawabannya 403 (lokal) atau 404 (produksi), tidak pernah berkasnya.
    expect($this->get('/storage/'.$photo->file_path)->getStatusCode())->toBeIn([403, 404])
        ->and($this->get('/'.$photo->file_path)->getStatusCode())->toBe(404);
});

it('berkas yang hilang dari disk dijawab 404, bukan galat', function () {
    $photo = HttpScenario::photo($this->booking);
    Storage::disk('local')->delete($photo->file_path);

    $this->actingAs($this->kasir)->get(route('photos.show', $photo, false))->assertNotFound();
});

it('foto yang tidak ada dijawab 404', function () {
    $this->actingAs($this->kasir)->get('/photos/999999')->assertNotFound();
});

// --- Hapus -----------------------------------------------------------------------------------------------------------------

it('Kasir menghapus foto: baris dan berkas hilang, kembali ke bagian foto di detail', function () {
    $photo = HttpScenario::photo($this->booking);

    $this->actingAs($this->kasir)->delete(route('photos.destroy', $photo, false))
        ->assertRedirect('/kasir/pesanan/'.$this->booking->id.'#foto')
        ->assertSessionHas('ok', 'Foto dihapus.');

    expect(BookingPhoto::query()->count())->toBe(0);
    Storage::disk('local')->assertMissing($photo->file_path);
});

it('Teknisi yang ditugaskan menghapus fotonya dan kembali ke kartunya', function () {
    $photo = HttpScenario::photo($this->booking);

    $this->actingAs($this->teknisi)->delete(route('photos.destroy', $photo, false))
        ->assertRedirect('/teknisi/tugas#tugas-'.$this->booking->id)
        ->assertSessionHas('ok', 'Foto dihapus.');

    expect(BookingPhoto::query()->count())->toBe(0);
});

it('Teknisi lain tidak bisa menghapus foto: 403 dan foto tetap ada', function () {
    $photo = HttpScenario::photo($this->booking);

    $this->actingAs($this->lain)->delete(route('photos.destroy', $photo, false))->assertForbidden();

    expect(BookingPhoto::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($photo->file_path);
});
