<?php

use App\Enums\PaymentMethod;
use App\Enums\Stage;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Support\BusinessSettings;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S20 Nota publik: GET /nota/{token} dan /nota/{token}/pdf (T-302, FR-12.1, temuan SDD #7)
|--------------------------------------------------------------------------
|
| Keputusan privasi S20: tautan dibagikan lewat WhatsApp, jadi siapa pun yang memegangnya dapat membukanya. Halaman hanya
| memuat yang juga tertulis di nota PDF (nama pelanggan, plat, rincian, pembayaran). Tidak ada nomor WhatsApp pelanggan,
| nama staf pencatat, id internal, atau token pelacakan; responsnya tidak diindeks dan tidak disimpan cache.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();

    $settings = app(BusinessSettings::class);
    $settings->set('business_name', '317 Autowrap Uji');
    $settings->set('address', 'Jl. Contoh No. 7, Bandung');
    $settings->set('whatsapp', '6281200000317');

    $this->kasir = Scenario::kasir();
    $this->kasir->update(['name' => 'Kasir Rahasia']);

    $this->booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: 'Coating Kaca'), Stage::Selesai);
    $this->booking->customer->update(['name' => 'Budi Santoso']);
    $this->booking->vehicle->update(['plate_number' => 'D 4321 XY']);

    $this->invoice = app(InvoiceService::class)->issueInvoice($this->booking, $this->kasir);
    $this->page = '/nota/'.$this->invoice->public_token;
});

/** Header yang sama dengan halaman status publik: tidak diindeks, tidak membocorkan Referer, tidak disimpan cache. */
function expectPrivacyHeaders(TestResponse $response): void
{
    expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
}

it('membuka nota hanya dengan token, tanpa login, berisi rincian pesanan dan tagihan', function () {
    $this->get($this->page)
        ->assertOk()
        ->assertSee('Nota '.$this->invoice->invoice_number)
        ->assertSee('317 Autowrap Uji')
        ->assertSee('Budi Santoso')
        ->assertSee('D 4321 XY')
        ->assertSee('Coating Kaca')
        ->assertSee($this->booking->booking_code)
        ->assertSee('Rp350.000')
        ->assertSee('Belum dibayar')
        ->assertSee('Belum ada pembayaran tercatat.')
        ->assertSee('Unduh PDF')
        ->assertSee('/nota/'.$this->invoice->public_token.'/pdf', false)
        ->assertSee('Jl. Contoh No. 7, Bandung')
        ->assertSee('https://wa.me/6281200000317', false);
});

it('menampilkan pembayaran, sisa tagihan, dan status Lunas sesuai catatan', function () {
    $payments = app(PaymentService::class);
    $payments->recordPayment($this->invoice, PaymentMethod::Dp, 100000, $this->kasir);

    $this->get($this->page)
        ->assertSee('Dibayar sebagian')
        ->assertSee('DP (uang muka)')
        ->assertSee('Sudah dibayar (termasuk DP Rp100.000)')
        ->assertSee('Rp250.000');

    $payments->recordPayment($this->invoice, PaymentMethod::Tunai, 250000, $this->kasir);

    $this->get($this->page)
        ->assertSee('Lunas')
        ->assertSee('Rp0')
        ->assertDontSee('Dibayar sebagian');
});

it('mencantumkan garansi bila pesanan punya garansi, dan menandai pesanan yang dibatalkan', function () {
    HttpScenario::warranty($this->booking, '2026-12-07', '2027-01-06');

    $this->get($this->page)
        ->assertSee('Garansi pengerjaan')
        ->assertSee('Bawa nota ini bila ingin mengajukan klaim garansi.');

    $this->booking->update(['stage' => Stage::Batal]);

    $this->get($this->page)
        ->assertSee('Pesanan ini sudah dibatalkan.')
        ->assertDontSee('Bawa nota ini bila ingin mengajukan klaim garansi.');
});

it('tidak membocorkan data staf, nomor pelanggan, atau token pelacakan', function () {
    app(PaymentService::class)->recordPayment($this->invoice, PaymentMethod::Tunai, 100000, $this->kasir);

    $html = $this->get($this->page)->assertOk()->getContent();

    expect($html)
        ->not->toContain('Kasir Rahasia')
        ->not->toContain($this->kasir->email)
        ->not->toContain($this->booking->customer->whatsapp)
        ->not->toContain($this->booking->tracking_token)
        ->not->toContain('/kasir/')
        ->not->toContain('/status/');
});

it('tidak diindeks, tidak membocorkan Referer, dan tidak disimpan cache, juga untuk PDF dan 404', function () {
    $page = $this->get($this->page)->assertOk();
    $pdf = $this->get($this->page.'/pdf')->assertOk();
    $missing = $this->get('/nota/'.str_repeat('a', 32))->assertNotFound();

    foreach ([$page, $pdf, $missing] as $response) {
        expectPrivacyHeaders($response);
    }

    expect($page->getContent())->toContain('<meta name="robots" content="noindex, nofollow">');
});

it('mengunduh PDF dengan nama berkas nota dan isi PDF sungguhan', function () {
    $response = $this->get($this->page.'/pdf')->assertOk();
    $binary = $response->getContent();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('nota-'.$this->invoice->invoice_number.'.pdf')
        ->and($response->headers->get('Content-Length'))->toBe((string) strlen($binary))
        ->and(substr($binary, 0, 5))->toBe('%PDF-');
});

it('angka di halaman sama dengan angka di nota PDF karena keduanya dari receiptData', function () {
    $payments = app(PaymentService::class);
    $payments->recordPayment($this->invoice, PaymentMethod::Dp, 100000, $this->kasir);
    $payments->recordPayment($this->invoice, PaymentMethod::Qris, 50000, $this->kasir);

    $pdfHtml = view('pdf.nota', app(InvoiceService::class)->receiptData($this->invoice->fresh()))->render();
    $pageHtml = $this->get($this->page)->getContent();

    foreach (['Rp350.000', 'Rp100.000', 'Rp50.000', 'Rp150.000', 'Rp200.000'] as $amount) {
        expect($pdfHtml)->toContain($amount)
            ->and($pageHtml)->toContain($amount);
    }

    $amountsIn = static function (string $html): array {
        preg_match_all('/Rp\d{1,3}(?:\.\d{3})*/', strip_tags($html), $found);
        $unique = array_values(array_unique($found[0]));
        sort($unique);

        return $unique;
    };

    expect($amountsIn($pageHtml))->toBe($amountsIn($pdfHtml));
});

it('menjawab 404 ramah yang sama untuk token salah bentuk dan token yang tidak ada', function (string $token) {
    foreach (['/nota/'.$token, '/nota/'.$token.'/pdf'] as $url) {
        $response = $this->get($url)->assertNotFound()
            ->assertSee('Nota tidak bisa dibuka')
            ->assertSee('Kembali ke beranda');

        expect($response->getContent())
            ->not->toContain($this->invoice->invoice_number)
            ->not->toContain('Budi Santoso');
    }
})->with([
    'terlalu pendek' => 'abc123',
    '32 karakter yang tidak ada' => str_repeat('z', 32),
    'berisi karakter terlarang' => 'abc%20def',
    'terlalu panjang' => str_repeat('a', 80),
]);

it('mencocokkan token persis, termasuk huruf besar dan kecil', function () {
    $token = $this->invoice->public_token;
    $flipped = strtolower($token) === $token ? strtoupper($token) : strtolower($token);

    if ($flipped === $token) {
        $this->markTestSkipped('Token tanpa huruf, tidak ada yang bisa dibalik.');
    }

    $this->get('/nota/'.$flipped)->assertNotFound();
});

it('nota lain tidak terbuka dengan token nota ini: setiap nota punya tokennya sendiri', function () {
    $other = app(InvoiceService::class)->issueInvoice(Scenario::pricedBooking(100000), $this->kasir);

    expect($other->public_token)->not->toBe($this->invoice->public_token);

    $this->get('/nota/'.$other->public_token)->assertOk()->assertSee($other->invoice_number)->assertDontSee($this->invoice->invoice_number);
    expect(Invoice::query()->count())->toBe(2);
});

it('halaman yang sama dibuka siapa saja, termasuk staf yang sedang masuk', function () {
    $this->actingAs($this->kasir)->get($this->page)->assertOk()->assertSee($this->invoice->invoice_number);
});
