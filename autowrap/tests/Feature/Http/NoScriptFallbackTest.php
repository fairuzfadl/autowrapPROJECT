<?php

use App\Enums\Stage;
use App\Models\Customer;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Tanpa skrip (S3): kontrol yang digerakkan Alpine tersembunyi dan ada gantinya
|--------------------------------------------------------------------------
|
| app.css menyembunyikan [data-js-only] saat browser melaporkan skrip mati dan menampilkan dialog[data-nojs-show] sebagai
| bagian halaman. Tombol yang hanya berbuat sesuatu lewat Alpine harus membawa data-js-only: tanpa skrip ia tampil tetapi
| diam. Uji ini mengunci kontrak itu di HTML; tampilannya sendiri diperiksa di browser dengan skrip dibuang dari halaman.
| Bilah navigasi tanpa skrip (nav "Menu lainnya") diuji di StaffNavigationTest.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 7 Des 2026, 08.30
    Scenario::businessHours();
});

/**
 * Tombol Alpine (type="button" dengan x-on:click) yang tetap tampil tanpa skrip, sebagai teks tombolnya.
 * Tombol "Tutup" pada dialog tidak dihitung: app.css menyembunyikannya saat dialog tampil sebagai bagian halaman.
 *
 * @return list<string>
 */
function tombolDiamTanpaSkrip(string $html): array
{
    $dom = HttpScenario::dom($html);
    $found = [];

    foreach ($dom->query('//button[@type="button"][@*[name()="x-on:click"]][not(ancestor-or-self::*[@data-js-only])][not(@aria-label="Tutup")]') as $button) {
        $found[] = trim((string) preg_replace('/\s+/', ' ', $button->textContent));
    }

    return $found;
}

it('pemeriksa menangkap tombol Alpine yang tidak disembunyikan dan melewatkan yang disembunyikan', function () {
    $html = '<div><button type="button" x-on:click="a()">Diam</button>'
        .'<button type="button" data-js-only x-on:click="a()">Tersembunyi</button>'
        .'<div data-js-only><button type="button" x-on:click="a()">Di dalam penyembunyi</button></div>'
        .'<button type="submit" x-on:click="a()">Tetap mengirim</button>'
        .'<button type="button" aria-label="Tutup" x-on:click="a()">x</button>'
        .'<button type="button">Tanpa Alpine</button></div>';

    expect(tombolDiamTanpaSkrip($html))->toBe(['Diam']);
});

it('kode booking: tombol salin dan pesan statusnya hanya untuk skrip, kodenya tetap tampil', function () {
    $html = (string) $this->blade('<x-booking-code code="BK-261207-7K3P" />');
    $dom = HttpScenario::dom($html);

    expect(trim($dom->query('//p[@x-ref="code"]')->item(0)->textContent))->toBe('BK-261207-7K3P')
        ->and($dom->query('//p[@x-ref="code"]/ancestor-or-self::*[@data-js-only]')->length)->toBe(0)
        ->and($dom->query('//button[@data-js-only]')->length)->toBe(1)
        ->and($dom->query('//p[@role="status"][@data-js-only]')->length)->toBe(1)
        ->and(tombolDiamTanpaSkrip($html))->toBe([]);
});

it('kode booking tanpa tombol salin (S12 dan S20) tidak merender tombol maupun pesan status', function () {
    $dom = HttpScenario::dom((string) $this->blade('<x-booking-code code="BK-261207-7K3P" :copy="false" />'));

    expect($dom->query('//p[@x-ref="code"]')->length)->toBe(1)
        ->and($dom->query('//button')->length)->toBe(0)
        ->and($dom->query('//p[@role="status"]')->length)->toBe(0);
});

it('nota Kasir (S12): tombol salin tautan hanya untuk skrip, kolom tautannya tetap bisa dipilih tanpa skrip', function () {
    $kasir = Scenario::kasir();
    $booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: 'Coating Kaca'), Stage::Selesai);
    $invoice = Scenario::invoice($booking, $kasir);

    $dom = HttpScenario::dom($this->actingAs($kasir)->get(route('kasir.nota.show', $booking, false))->assertOk()->getContent());
    $input = $dom->query('//input[@id="tautan-nota"]')->item(0);

    expect($input->getAttribute('value'))->toEndWith('/nota/'.$invoice->public_token)
        ->and($input->hasAttribute('readonly'))->toBeTrue()
        ->and($dom->query('//input[@id="tautan-nota"]/ancestor-or-self::*[@data-js-only]')->length)->toBe(0)
        ->and($dom->query('//button[@data-js-only][contains(., "Salin tautan")]')->length)->toBe(1);
});

it('profil pelanggan (S13): dialog hapus data pribadi tampil sebagai bagian halaman tanpa skrip dan tetap formulir POST biasa', function () {
    $customer = Customer::factory()->create();

    $dom = HttpScenario::dom($this->actingAs(Scenario::pemilik())->get(route('pelanggan.show', $customer, false))->assertOk()->getContent());
    $dialog = '//dialog[@data-nojs-show][@role="alertdialog"]';
    $form = $dialog.'//form[@method="POST"][contains(@action, "/pelanggan/'.$customer->id.'/hapus-data-pribadi")]';

    expect($dom->query($dialog)->length)->toBe(1)
        ->and($dom->query($dialog.'/ancestor-or-self::*[@data-js-only]')->length)->toBe(0)
        ->and($dom->query($dialog.'//*[@id="hapus-data-isi"]')->length)->toBe(1)
        ->and($dom->query($form.'//input[@type="hidden"][@name="_token"]')->length)->toBe(1)
        ->and($dom->query($form.'//button[@type="submit"]')->length)->toBe(1)
        // pemicu dan "Batal" hanya berguna dengan skrip; tanpa skrip dialognya sudah terbuka dan halaman itu sendiri batalnya
        ->and($dom->query('//button[@data-js-only][normalize-space()="Hapus data pribadi"]')->length)->toBe(1)
        ->and($dom->query($dialog.'//button[@data-js-only][normalize-space()="Batal"]')->length)->toBe(1);
});

it('halaman S3 tidak menyisakan tombol Alpine yang tampil tanpa skrip', function (string $role, string $path) {
    $kasir = Scenario::kasir();
    $booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: 'Coating Kaca'), Stage::Selesai);
    $invoice = Scenario::invoice($booking, $kasir);
    HttpScenario::warranty(Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: 'Poles Body'), Stage::Selesai));
    Scenario::reminder('2026-12-07');

    match ($role) {
        'kasir' => $this->actingAs($kasir),
        'pemilik' => $this->actingAs(Scenario::pemilik()),
        default => null,
    };

    $url = strtr($path, [
        '{pelanggan}' => (string) $booking->customer_id,
        '{pesanan}' => (string) $booking->id,
        '{token}' => (string) $invoice->public_token,
    ]);

    expect(tombolDiamTanpaSkrip($this->get($url)->assertOk()->getContent()))->toBe([]);
})->with([
    'Kasir, garansi' => ['kasir', '/garansi'],
    'Kasir, pengingat' => ['kasir', '/pengingat'],
    'Kasir, daftar pelanggan' => ['kasir', '/pelanggan'],
    'Kasir, profil pelanggan' => ['kasir', '/pelanggan/{pelanggan}'],
    'Kasir, nota dan pembayaran' => ['kasir', '/kasir/pesanan/{pesanan}/nota'],
    'Pemilik, daftar pelanggan' => ['pemilik', '/pelanggan'],
    'Pemilik, profil pelanggan' => ['pemilik', '/pelanggan/{pelanggan}'],
    'Publik, beranda dengan cek status' => ['tamu', '/'],
    'Publik, nota' => ['tamu', '/nota/{token}'],
]);
