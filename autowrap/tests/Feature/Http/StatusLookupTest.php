<?php

use App\Models\Booking;
use App\Models\Customer;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Cek status dari beranda (T-311, FR-23.3, temuan SDD #3)
|--------------------------------------------------------------------------
|
| Kode booking saja tidak cukup: harus disertai 4 digit terakhir WhatsApp. Semua kegagalan dijawab satu kalimat yang sama,
| dan percobaan dibatasi 5 per menit per IP. Formulir POST biasa, jadi berjalan tanpa JS.
|
*/

const CEK_KODE = 'BK-261207-7K3P';
const CEK_DIGIT = '7890';
const CEK_GAGAL = 'Kode atau nomor tidak cocok.';
const CEK_KOSONG = 'Isi kode booking dan 4 digit terakhir nomor WhatsApp.';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
});

/** Pesanan dengan kode dan nomor WhatsApp pelanggan yang diketahui (berakhiran 7890). */
function pesananCek(bool $dianonimkan = false): Booking
{
    $customer = Customer::factory()->create([
        'whatsapp' => '6281234567890',
        'deleted_at' => $dianonimkan ? now() : null,
    ]);

    return Scenario::rawBooking(['booking_code' => CEK_KODE, 'customer_id' => $customer->id]);
}

function cekStatus(string $kode, string $digit): TestResponse
{
    return test()->post('/cek-status', ['kode' => $kode, 'digit' => $digit]);
}

it('beranda memuat bagian Cek status: formulir POST dengan dua isian berlabel, dan tautan dari bagian atas', function () {
    $page = $this->get('/')->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    $form = $dom->query('//section[@id="cek-status"]//form[@method="POST"][@action="'.route('status.cek').'"]');
    expect($form->length)->toBe(1)
        ->and($dom->query('.//input[@type="hidden"][@name="_token"]', $form->item(0))->length)->toBe(1)
        ->and($dom->query('//section[@id="cek-status"][@aria-labelledby="judul-cek-status"]//h2[@id="judul-cek-status"]')->length)->toBe(1)
        ->and(trim($dom->query('//label[@for="cek-kode"]')->item(0)->textContent))->toContain('Kode booking')
        ->and(trim($dom->query('//label[@for="cek-digit"]')->item(0)->textContent))->toContain('4 digit terakhir WhatsApp')
        ->and($dom->query('//input[@id="cek-kode"][@name="kode"][@required][@autocomplete="off"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="cek-digit"][@name="digit"][@required][@inputmode="numeric"][@maxlength="4"][@autocomplete="off"]')->length)->toBe(1)
        ->and($dom->query('//a[@href="#cek-status"]')->length)->toBe(1)
        ->and($dom->query('//section[@id="cek-status"]//*[@aria-invalid="true"]')->length)->toBe(0)
        ->and($dom->query('//*[@id="cek-status-error"]')->length)->toBe(0);
});

it('kode dan 4 digit yang cocok membawa ke halaman status pesanan', function () {
    $booking = pesananCek();

    cekStatus(CEK_KODE, CEK_DIGIT)->assertRedirect(route('status.show', $booking->tracking_token));

    $this->get(route('status.show', $booking->tracking_token, false))->assertOk();
});

it('kode tidak peka huruf dan toleran terhadap spasi atau tanda hubung, digit boleh berpemisah', function (string $kode, string $digit) {
    $booking = pesananCek();

    cekStatus($kode, $digit)->assertRedirect(route('status.show', $booking->tracking_token));
})->with([
    'huruf kecil' => ['bk-261207-7k3p', '7890'],
    'spasi sebagai pemisah' => ['BK 261207 7K3P', '78 90'],
    'tanpa pemisah' => ['BK2612077K3P', '78-90'],
    'spasi di tepi' => ['  bk-261207-7K3p  ', ' 7890 '],
]);

it('semua kegagalan kembali ke bagian cek status dengan kalimat yang sama', function (string $kode, string $digit, bool $dianonimkan) {
    pesananCek($dianonimkan);

    cekStatus($kode, $digit)
        ->assertRedirect('/#cek-status')
        ->assertSessionHasErrors(['lookup' => CEK_GAGAL]);
})->with([
    'digit salah' => [CEK_KODE, '1234', false],
    'kode tidak ada' => ['BK-261207-ZZZZ', CEK_DIGIT, false],
    'kode bukan bentuk kode booking' => ['halo', CEK_DIGIT, false],
    'digit kurang dari empat' => [CEK_KODE, '789', false],
    'digit bukan angka' => [CEK_KODE, 'abcd', false],
    'pelanggan sudah dianonimkan' => [CEK_KODE, CEK_DIGIT, true],
]);

it('isian yang kelewat panjang dijawab sama seperti salah cocok, tanpa menyebut batasnya', function () {
    pesananCek();

    cekStatus(str_repeat('A', 41), CEK_DIGIT)->assertRedirect('/#cek-status')->assertSessionHasErrors(['kode' => CEK_GAGAL]);
    cekStatus(CEK_KODE, str_repeat('7', 21))->assertRedirect('/#cek-status')->assertSessionHasErrors(['digit' => CEK_GAGAL]);
});

it('isian kosong dijawab dengan satu kalimat yang menyebut kedua isian', function (string $kode, string $digit) {
    pesananCek();

    cekStatus($kode, $digit)
        ->assertRedirect('/#cek-status')
        ->assertSessionHasErrors();

    $page = $this->get('/')->assertOk();

    expect(substr_count($page->getContent(), CEK_KOSONG))->toBe(1);
})->with([
    'keduanya kosong' => ['', ''],
    'hanya kode' => [CEK_KODE, ''],
    'hanya digit' => ['', CEK_DIGIT],
]);

it('gagal tidak menaruh kode atau digit di alamat tujuan', function () {
    pesananCek();

    $location = cekStatus(CEK_KODE, '1234')->assertRedirect()->headers->get('Location');

    expect($location)->toBe(url('/').'/#cek-status')
        ->and($location)->not->toContain('261207')
        ->and($location)->not->toContain('1234');
});

it('formulir kembali terisi, kedua isian ditandai tidak valid dan merujuk ke satu pesan', function () {
    pesananCek();

    $page = $this->followingRedirects()->post('/cek-status', ['kode' => CEK_KODE, 'digit' => '1234'])->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect(substr_count($page->getContent(), CEK_GAGAL))->toBe(1)
        ->and(trim($dom->query('//*[@id="cek-status-error"]')->item(0)->textContent))->toBe(CEK_GAGAL)
        ->and($dom->query('//input[@id="cek-kode"][@value="'.CEK_KODE.'"][@aria-invalid="true"][@aria-describedby="cek-status-error"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="cek-digit"][@value="1234"][@aria-invalid="true"][@aria-describedby="cek-status-error"]')->length)->toBe(1);
});

it('pesan gagal sama persis untuk kode tidak ada, digit salah, dan pelanggan teranonimkan, jadi tidak membocorkan mana yang benar', function () {
    pesananCek();
    $pesan = [];

    foreach ([['BK-261207-ZZZZ', CEK_DIGIT], [CEK_KODE, '1234']] as [$kode, $digit]) {
        $page = $this->followingRedirects()->post('/cek-status', ['kode' => $kode, 'digit' => $digit])->assertOk();
        $pesan[] = trim(HttpScenario::dom($page->getContent())->query('//*[@id="cek-status-error"]')->item(0)->textContent);
    }

    Booking::query()->firstOrFail()->customer->update(['deleted_at' => now()]);
    $page = $this->followingRedirects()->post('/cek-status', ['kode' => CEK_KODE, 'digit' => CEK_DIGIT])->assertOk();
    $pesan[] = trim(HttpScenario::dom($page->getContent())->query('//*[@id="cek-status-error"]')->item(0)->textContent);

    expect(array_unique($pesan))->toBe([CEK_GAGAL]);
});

it('percobaan keenam dalam semenit dijawab 429, juga bila pasangannya benar, dengan jeda dan jalan kembali', function () {
    $booking = pesananCek();

    foreach (range(1, 5) as $ignored) {
        cekStatus(CEK_KODE, '1234')->assertRedirect('/#cek-status');
    }

    $limited = cekStatus(CEK_KODE, CEK_DIGIT)->assertStatus(429);
    $wait = (int) $limited->headers->get('Retry-After');

    expect($wait)->toBeGreaterThan(0)->toBeLessThanOrEqual(60)
        ->and($limited->headers->get('Location'))->toBeNull();

    $limited->assertSee('Terlalu banyak percobaan')
        ->assertSeeText('Tunggu '.$wait.' detik, lalu coba lagi.')
        ->assertSee('href="'.route('beranda').'#cek-status"', false)
        ->assertDontSee($booking->tracking_token);
});

it('pembatasan dihitung per IP: alamat lain tetap bisa mencoba', function () {
    pesananCek();

    foreach (range(1, 5) as $ignored) {
        cekStatus(CEK_KODE, '1234')->assertRedirect('/#cek-status');
    }

    cekStatus(CEK_KODE, '1234')->assertStatus(429);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->post('/cek-status', ['kode' => CEK_KODE, 'digit' => '1234'])
        ->assertRedirect('/#cek-status');
});

it('setelah satu menit percobaan boleh dilanjutkan', function () {
    $booking = pesananCek();

    foreach (range(1, 5) as $ignored) {
        cekStatus(CEK_KODE, '1234');
    }
    cekStatus(CEK_KODE, '1234')->assertStatus(429);

    $this->travel(61)->seconds();

    cekStatus(CEK_KODE, CEK_DIGIT)->assertRedirect(route('status.show', $booking->tracking_token));
});

it('alamat cek status hanya menerima POST', function () {
    $this->get('/cek-status')->assertMethodNotAllowed();
});
