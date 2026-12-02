<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Services\QueueService;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S11 Detail pesanan (T-210, FR-04.2 s.d. FR-04.4, FR-07.2)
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
    $this->service = Scenario::service(60, '250000.00');
});

/** Pesanan sungguhan (slot dan riwayat awal) hari ini pukul 10.00-11.00. */
function detailBooking(string $start = '2026-12-07 10:00'): Booking
{
    return Scenario::booking(test()->service, $start);
}

it('menampilkan ringkasan pesanan lengkap untuk Kasir', function () {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertOk()
        ->assertSee($booking->vehicle->plate_number)
        ->assertSee($this->service->name)
        ->assertSee('Sen, 7 Des 2026 · 10.00-11.00 · Area A1')
        ->assertSee('Ringkasan pesanan')
        ->assertSee($booking->booking_code)
        ->assertSee($booking->customer->name)
        ->assertSee($booking->customer->whatsapp)
        ->assertSee('Rp250.000')
        ->assertSee('Online')
        ->assertSee('Belum ditugaskan')
        ->assertSee('Kembali ke antrean');
});

it('pesanan yang tidak ada dijawab 404', function () {
    $this->get('/kasir/pesanan/999999')->assertNotFound();
});

it('tombol tahap utama menulis akibatnya, dengan tahap sebagai expected_from dan asal detail', function () {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Mulai kerjakan')
        ->assertSee('action="'.route('bookings.stage', $booking).'"', false)
        ->assertSee('name="expected_from" value="menunggu"', false)
        ->assertSee('name="from" value="detail"', false);
});

it('Menunggu: semua tindakan tersedia kecuali mundur, yang dijelaskan tertulis', function () {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Tugaskan teknisi')
        ->assertSee('Ubah jam')
        ->assertSee('Pindah area')
        ->assertSee('Batalkan pesanan')
        ->assertSee('Pesanan masih di tahap Menunggu, tidak ada tahap sebelumnya.')
        ->assertDontSee('Hanya pesanan Menunggu yang dapat dibatalkan.')
        ->assertDontSee('Jam hanya dapat diubah saat pesanan Menunggu.');
});

it('Dikerjakan: jam dan batal tidak tersedia dengan alasan tertulis, area dan mundur tersedia', function () {
    $booking = detailBooking();
    $booking->update(['stage' => Stage::Dikerjakan]);

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Tandai QC')
        ->assertSee('Jam hanya dapat diubah saat pesanan Menunggu.')
        ->assertSee('Hanya pesanan Menunggu yang dapat dibatalkan.')
        ->assertDontSee('Area hanya dapat dipindah saat pesanan Menunggu, Dikerjakan, atau QC.')
        ->assertDontSee('Pesanan masih di tahap Menunggu, tidak ada tahap sebelumnya.');
});

it('Selesai: area dan penugasan dikunci dengan alasan tertulis, tombol berikutnya Tandai Diambil', function () {
    $booking = detailBooking();
    $booking->update(['stage' => Stage::Selesai]);

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Tandai Diambil')
        ->assertSee('Area hanya dapat dipindah saat pesanan Menunggu, Dikerjakan, atau QC.')
        ->assertSee('Teknisi tidak dapat diubah setelah pesanan Selesai, Diambil, atau Batal.');
});

it('Diambil dan Batal tidak punya tahap berikutnya; Batal menampilkan alasan batal dan menutup unggah foto', function () {
    $booking = detailBooking();
    $booking->update(['stage' => Stage::Diambil]);
    $this->get('/kasir/pesanan/'.$booking->id)->assertSee('Pesanan sudah diambil. Tidak ada tahap berikutnya.');

    $booking->update(['stage' => Stage::Batal, 'cancel_reason' => 'Pelanggan tidak datang']);
    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Pesanan ini dibatalkan.')
        ->assertSee('Alasan batal')
        ->assertSee('Pelanggan tidak datang')
        ->assertSee('Pesanan yang dibatalkan tidak dapat dimundurkan.')
        ->assertDontSee('Unggah foto sebelum');
});

it('menandai pesanan terlambat dengan lencana Terlambat', function () {
    $booking = HttpScenario::booking('2026-12-07 06:00', Stage::Dikerjakan, plate: 'D 2222 BB');

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertViewHas('late', true)
        ->assertSee('Terlambat');

    $onTime = detailBooking();
    $this->get('/kasir/pesanan/'.$onTime->id)->assertViewHas('late', false)->assertDontSee('Terlambat');
});

it('riwayat tahap urut dari yang paling awal, dengan pelaku dan alasan mundur', function () {
    $booking = detailBooking();
    $queue = app(QueueService::class);
    $queue->advanceStage($booking, $this->kasir);
    $queue->rollbackStage($booking->fresh(), 'Salah tekan', $this->kasir);

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSeeInOrder(['Riwayat tahap', 'Baru', 'Menunggu', 'Pelanggan (online)', 'Menunggu', 'Dikerjakan', $this->kasir->name, 'Dikerjakan', 'Menunggu', 'Salah tekan'])
        ->assertViewHas('history', fn ($history): bool => $history->count() === 3);
});

it('menampilkan foto lewat rute terotorisasi, tombol hapus, dan keterangan bila belum ada', function () {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Belum ada foto sebelum.')
        ->assertSee('Belum ada foto sesudah.')
        ->assertSee('Unggah foto sebelum')
        ->assertSee('Unggah foto sesudah')
        ->assertSee('enctype="multipart/form-data"', false);

    $before = HttpScenario::photo($booking, PhotoType::Sebelum);
    $after = HttpScenario::photo($booking, PhotoType::Sesudah);

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('src="'.route('photos.show', $before).'"', false)
        ->assertSee('src="'.route('photos.show', $after).'"', false)
        ->assertSee('alt="Foto sebelum pengerjaan '.$booking->vehicle->plate_number.', diunggah 08.30"', false)
        ->assertSee('Hapus foto')
        ->assertSee('action="'.route('photos.destroy', $before).'"', false)
        ->assertDontSee('Belum ada foto sebelum.')
        ->assertDontSee('Belum ada foto sesudah.');
});

it('tidak pernah menaruh alamat berkas penyimpanan di halaman', function () {
    $booking = detailBooking();
    $photo = HttpScenario::photo($booking);

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertDontSee($photo->file_path)
        ->assertDontSee('booking-photos');
});

it('?buka= membuka dialog yang disebut dan mengabaikan nama yang tidak dikenal', function (string $open, bool $known) {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id.'?buka='.$open)
        ->assertViewHas('openDialog', fn ($value): bool => $known ? $value === $open : $value === null);
})->with([
    'tugaskan' => ['tugaskan', true],
    'ubah-jam' => ['ubah-jam', true],
    'pindah-area' => ['pindah-area', true],
    'mundur' => ['mundur', true],
    'batalkan' => ['batalkan', true],
    'tidak dikenal' => ['hapus-semua', false],
]);

it('dialog Tugaskan menawarkan teknisi aktif saja dan menandai yang bertugas', function () {
    $agus = Scenario::teknisi(['name' => 'Agus Santoso']);
    Scenario::teknisi(['name' => 'Dedi Nonaktif', 'is_active' => false]);
    $booking = detailBooking();
    $booking->update(['technician_id' => $agus->id]);

    $html = $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Agus Santoso')
        ->assertDontSee('Dedi Nonaktif')
        ->getContent();

    expect($html)->toMatch('/name="technician_id" value="'.$agus->id.'"[^>]*\schecked/');
});

it('rel slot Ubah jam: jam pesanan itu sendiri tetap bisa dipilih, tanggal mengikuti ?tanggal=', function () {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertViewHas('railDate', '2026-12-07')
        ->assertViewHas('minDate', '2026-12-07')
        ->assertViewHas('maxDate', '2027-01-06')
        ->assertViewHas('railSlots', fn (array $slots): bool => collect($slots)->firstWhere('time', '10:00')['available'] === true);

    $this->get('/kasir/pesanan/'.$booking->id.'?tanggal=2026-12-09')->assertViewHas('railDate', '2026-12-09');
    $this->get('/kasir/pesanan/'.$booking->id.'?tanggal=bukan-tanggal')->assertViewHas('railDate', '2026-12-07');
});

it('rel slot dan area kosong hanya dihitung bila tindakannya berlaku', function () {
    $booking = detailBooking();
    $booking->update(['stage' => Stage::Dikerjakan]);

    $this->get('/kasir/pesanan/'.$booking->id)->assertViewHas('railSlots', []);
});

it('Pindah area hanya menawarkan area lain yang kosong pada seluruh jam pesanan', function () {
    Scenario::area('A2');
    Scenario::area('A3');
    $booking = detailBooking();                          // di A1
    Scenario::booking($this->service, '2026-12-07 10:00'); // mengisi A2 pada jam yang sama

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertViewHas('freeAreas', fn ($areas): bool => $areas->pluck('name')->all() === ['A3'])
        ->assertSee('Pilih area yang kosong');
});

it('Pindah area menjelaskan bila tidak ada area lain yang kosong', function () {
    $booking = detailBooking();

    $this->get('/kasir/pesanan/'.$booking->id)
        ->assertSee('Tidak ada area lain yang kosong pada jam ini.');
});

it('Teknisi dan Pemilik tidak boleh membuka detail pesanan', function () {
    $booking = detailBooking();

    $this->actingAs(Scenario::teknisi())->get('/kasir/pesanan/'.$booking->id)->assertForbidden()->assertSee('Halaman ini khusus Kasir.');
    $this->actingAs(Scenario::pemilik())->get('/kasir/pesanan/'.$booking->id)->assertForbidden();
});
