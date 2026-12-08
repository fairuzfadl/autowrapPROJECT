<?php

use App\Enums\ReminderStatus;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S13 Pelanggan (T-307) dan hapus data pribadi (T-310, NFR-07)
|--------------------------------------------------------------------------
|
| Kasir dan Pemilik dapat mencari dan membuka profil; hanya Pemilik yang menghapus data pribadi. Peran lain dan tamu
| diuji di RouteAccessTest; di sini perilaku halaman dan aturan penghapusan.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->pemilik = Scenario::pemilik();
});

/** Pelanggan dengan kendaraan, nama dan nomor yang bisa dicari. @param list<string> $plates */
function pelanggan(string $name, string $whatsapp, array $plates = []): Customer
{
    $customer = Customer::factory()->create(['name' => $name, 'whatsapp' => $whatsapp]);

    foreach ($plates as $plate) {
        Vehicle::factory()->create(['customer_id' => $customer->id, 'plate_number' => $plate, 'car_model' => 'Toyota Avanza']);
    }

    return $customer;
}

/** Pesanan Selesai bernota dan bergaransi (dengan satu keluhan) milik pelanggan. */
function riwayat(Customer $customer): Booking
{
    $vehicle = $customer->vehicles()->firstOrFail();
    $booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: 'Coating Kaca'), Stage::Selesai, [
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
    ]);
    Scenario::invoice($booking);
    HttpScenario::claim(HttpScenario::warranty($booking));

    return $booking;
}

it('menampilkan pelanggan terbaru lebih dulu dengan plat, nomor, jumlah pesanan, dan kunjungan terakhir', function () {
    $lama = pelanggan('Agus Lama', '6281200000001', ['D 1111 AA']);
    $baru = pelanggan('Budi Baru', '6281200000002', ['D 2222 BB', 'D 3333 CC']);
    riwayat($baru);

    $this->actingAs($this->kasir)->get('/pelanggan')
        ->assertOk()
        ->assertSee('Pelanggan terbaru.')
        ->assertSeeInOrder(['Budi Baru', 'Agus Lama'])
        ->assertSee('D 2222 BB')
        ->assertSee('D 3333 CC')
        ->assertSee('6281200000002')
        ->assertSeeText('1 pesanan, terakhir Sel, 8 Des')
        ->assertSeeText('0 pesanan')
        ->assertSee(route('pelanggan.show', $lama, false), false);
});

it('menampilkan ajakan yang jelas bila belum ada pelanggan, tanpa tombol Tambah pelanggan', function () {
    $this->actingAs($this->kasir)->get('/pelanggan')
        ->assertOk()
        ->assertSee('Belum ada pelanggan')
        ->assertSee('Pelanggan tercatat otomatis dari setiap pesanan, online maupun walk-in.')
        ->assertDontSee('Tambah pelanggan');
});

it('mencari menurut nama, nomor WhatsApp, dan plat tanpa peduli spasi atau huruf besar', function (string $term) {
    pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);
    pelanggan('Citra Dewi', '6285511112222', ['B 9999 ZZ']);

    $this->actingAs($this->kasir)->get('/pelanggan?'.http_build_query(['q' => $term]))
        ->assertOk()
        ->assertSeeText('1 pelanggan untuk')
        ->assertSee('Budi Santoso')
        ->assertDontSee('Citra Dewi');
})->with([
    'potongan nama' => 'santo',
    'nama huruf besar' => 'BUDI',
    'nomor berawalan 0' => '0812-3456',
    'nomor 62' => '+62 812 3456 7890',
    'plat tanpa spasi' => 'd4321xy',
    'plat dengan spasi' => 'D 4321',
]);

it('menjawab pencarian tanpa hasil dengan ajakan mencoba lagi dan tautan menghapus pencarian', function () {
    pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);

    $this->actingAs($this->kasir)->get('/pelanggan?q=tidakada')
        ->assertOk()
        ->assertSeeText('0 pelanggan untuk')
        ->assertSee('Tidak ada pelanggan yang cocok')
        ->assertSee('Coba nama, nomor WhatsApp, atau plat nomor yang lain.')
        ->assertSee('Hapus pencarian')
        ->assertDontSee('Budi Santoso');
});

it('mempertahankan kata kunci di kolom cari dan menghindarkan HTML dari isiannya', function () {
    $html = $this->actingAs($this->kasir)->get('/pelanggan?q='.urlencode('<script>alert(1)</script>'))
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('memotong kata kunci sangat panjang dan membatasi daftar hingga 25 pelanggan dengan keterangannya', function () {
    foreach (range(1, 26) as $i) {
        pelanggan('Pelanggan Nomor '.$i, sprintf('62813000%05d', $i));
    }

    $this->actingAs($this->kasir)->get('/pelanggan')
        ->assertOk()
        ->assertSee('Menampilkan 25 pelanggan teratas. Persempit pencarian untuk melihat yang lain.')
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 25);

    $this->get('/pelanggan?q='.str_repeat('a', 400))
        ->assertOk()
        ->assertViewHas('term', fn (string $term): bool => mb_strlen($term) === 100);
});

it('tidak menampilkan pelanggan yang datanya sudah dihapus di daftar maupun pencarian', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);
    $this->actingAs($this->pemilik)->post(route('pelanggan.anonimkan', $customer, false));

    $this->actingAs($this->kasir)->get('/pelanggan')->assertDontSee('Budi Santoso')->assertDontSee('X-'.$customer->vehicles()->value('id'));
    $this->get('/pelanggan?q=Budi')->assertSee('Tidak ada pelanggan yang cocok');
    $this->get('/pelanggan?q=Dihapus')->assertSee('Tidak ada pelanggan yang cocok');
});

it('profil untuk Kasir: kontak, kendaraan, riwayat dengan harga, nota, garansi, dan tautan ke detail dan nota', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);
    $booking = riwayat($customer);
    $invoice = Invoice::query()->where('booking_id', $booking->id)->sole();

    $this->actingAs($this->kasir)->get(route('pelanggan.show', $customer, false))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertSee('6281234567890')
        ->assertSee('Pengingat perawatan')
        ->assertSee('Tidak setuju') // pabrik: consent_reminder false
        ->assertSee('D 4321 XY')
        ->assertSee('Toyota Avanza')
        ->assertSee('Riwayat pesanan')
        ->assertSee('Coating Kaca')
        ->assertSee('Rp350.000')
        ->assertSee('Selesai')
        ->assertSee($invoice->invoice_number)
        ->assertSee('Belum dibayar')
        ->assertSee('Garansi aktif')
        ->assertSee('31 Des 2026')
        ->assertSeeText('1 keluhan')
        ->assertSee(route('kasir.pesanan.show', $booking, false), false)
        ->assertSee(route('kasir.nota.show', $booking, false), false)
        ->assertSee(route('garansi.index', ['q' => 'D 4321 XY'], false), false)
        ->assertDontSee('Hapus data pribadi')
        ->assertDontSee(route('pelanggan.anonimkan', $customer, false), false);
});

it('profil untuk Pemilik: riwayat yang sama tanpa tautan ke halaman khusus Kasir, dengan penghapusan data pribadi', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);
    $booking = riwayat($customer);

    $html = $this->actingAs($this->pemilik)->get(route('pelanggan.show', $customer, false))
        ->assertOk()
        ->assertSee('Riwayat pesanan')
        ->assertSee('Coating Kaca')
        ->assertSee('Rp350.000')
        ->assertSee('Hapus data pribadi')
        ->assertSee('Tindakan ini tidak dapat dibatalkan.')
        ->assertSee('Ya, hapus data pribadi')
        ->assertSee(route('pelanggan.anonimkan', $customer, false), false)
        ->getContent();

    expect($html)->not->toContain(route('kasir.pesanan.show', $booking, false))
        ->and($html)->not->toContain(route('kasir.nota.show', $booking, false));
});

it('dialog penghapusan menyebut akibatnya dan tidak bisa dilewati: peran alertdialog dan judul memuat nama pelanggan', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);

    $this->actingAs($this->pemilik)->get(route('pelanggan.show', $customer, false))
        ->assertSee('role="alertdialog"', false)
        ->assertSee('data-nojs-show', false) // tanpa JS dialog tampil sebagai bagian halaman
        ->assertSee('Hapus data pribadi Budi Santoso?')
        ->assertSee('Nama diganti menjadi')
        ->assertSee('Pesanan, nota, pembayaran, dan garansi tetap tersimpan.');
});

it('Pemilik menghapus data pribadi: nama, nomor, dan plat diganti, riwayat keuangan tetap', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);
    $booking = riwayat($customer);
    $vehicleId = $customer->vehicles()->value('id');

    $this->actingAs($this->pemilik)->post(route('pelanggan.anonimkan', $customer, false))
        ->assertRedirect('/pelanggan')
        ->assertSessionHas('ok', 'Data pribadi pelanggan sudah dihapus. Pesanan, nota, dan pembayaran tetap tercatat.');

    $customer->refresh();
    expect($customer->name)->toBe('Dihapus')
        ->and($customer->whatsapp)->toBe('x'.$customer->id)
        ->and($customer->deleted_at)->not->toBeNull()
        ->and((bool) $customer->consent_reminder)->toBeFalse()
        ->and(Vehicle::query()->find($vehicleId)->plate_number)->toBe('X-'.$vehicleId)
        ->and(Booking::query()->find($booking->id))->not->toBeNull()
        ->and(Invoice::query()->where('booking_id', $booking->id)->exists())->toBeTrue();

    $this->get('/pelanggan')->assertSee('Data pribadi pelanggan sudah dihapus.');
});

it('profil pelanggan yang sudah dihapus menyatakannya, menyembunyikan kontak, plat, dan tombol hapus', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);
    riwayat($customer);
    $this->actingAs($this->pemilik)->post(route('pelanggan.anonimkan', $customer, false));

    $html = $this->get(route('pelanggan.show', $customer, false))
        ->assertOk()
        ->assertSee('Data pribadi sudah dihapus')
        ->assertSee('Kendaraan dihapus')
        ->assertSee('Rp350.000') // riwayat keuangan tetap
        ->assertDontSee('Hapus data pribadi')
        ->assertDontSee('Kontak')
        ->getContent();

    expect($html)->not->toContain('Budi Santoso')
        ->and($html)->not->toContain('6281234567890')
        ->and($html)->not->toContain('D 4321 XY');
});

it('menghapus dua kali tidak menimbulkan galat dan tidak menggeser waktu penghapusan semula', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);

    $this->actingAs($this->pemilik)->post(route('pelanggan.anonimkan', $customer, false))->assertRedirect('/pelanggan');
    $first = $customer->fresh()->deleted_at;

    $this->travelTo(jakarta('2026-12-07 12:00'));
    $this->post(route('pelanggan.anonimkan', $customer, false))->assertRedirect('/pelanggan');

    expect($customer->fresh()->deleted_at->equalTo($first))->toBeTrue();
});

it('pengingat yang masih menunggu ikut dilewati saat data pelanggan dihapus', function () {
    $customer = Customer::factory()->withReminderConsent()->create();
    $reminder = Scenario::reminder('2026-12-07', $customer);

    $this->actingAs($this->pemilik)->post(route('pelanggan.anonimkan', $customer, false));

    expect($reminder->fresh()->status)->toBe(ReminderStatus::Dilewati);
});

it('Kasir tidak boleh menghapus data pribadi: 403 dan data utuh', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);

    $this->actingAs($this->kasir)->post(route('pelanggan.anonimkan', $customer, false))->assertForbidden();

    $customer->refresh();
    expect($customer->name)->toBe('Budi Santoso')->and($customer->deleted_at)->toBeNull();
});

it('Teknisi dan tamu juga ditolak untuk penghapusan data pribadi', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890');

    $this->post(route('pelanggan.anonimkan', $customer, false))->assertRedirect('/login');
    $this->actingAs(Scenario::teknisi())->post(route('pelanggan.anonimkan', $customer, false))->assertForbidden();

    expect($customer->fresh()->name)->toBe('Budi Santoso');
});

it('profil pelanggan yang tidak ada dijawab 404', function () {
    $this->actingAs($this->kasir)->get('/pelanggan/999999')->assertNotFound();
});

it('profil tidak menambah query per pesanan: riwayat, nota, saldo, garansi, dan keluhan dimuat sekaligus', function () {
    $measure = function (Customer $customer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get(route('pelanggan.show', $customer, false))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $this->actingAs($this->kasir);
    $sedikit = pelanggan('Sedikit Pesanan', '6281200000010', ['D 1000 AA']);
    riwayat($sedikit);
    $this->get(route('pelanggan.show', $sedikit, false))->assertOk(); // pemanasan

    $banyak = pelanggan('Banyak Pesanan', '6281200000011', ['D 2000 BB']);
    foreach (range(1, 6) as $ignored) {
        riwayat($banyak);
    }

    expect($measure($banyak))->toBe($measure($sedikit));
});

it('daftar dan profil tersedia untuk Pemilik tanpa menampilkan apa pun yang khusus Kasir', function () {
    $customer = pelanggan('Budi Santoso', '6281234567890', ['D 4321 XY']);

    $this->actingAs($this->pemilik)->get('/pelanggan')->assertOk()->assertSee('Budi Santoso');
    $this->get('/pelanggan?q=D 4321')->assertOk()->assertSee('Budi Santoso');
    $this->get(route('pelanggan.show', $customer, false))->assertOk()->assertSee('D 4321 XY');
});
