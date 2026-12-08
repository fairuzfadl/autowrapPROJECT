<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Stage;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S12 Nota dan pembayaran (T-303, FR-12, UC-10, TC-08)
|--------------------------------------------------------------------------
|
| Terbitkan nota, catat pembayaran manual, sisa tagihan, galat nominal berlebih, dan cara membagikan nota.
| Rute dan peran diuji di RouteAccessTest; nota publik di PublicInvoiceTest.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
    $this->booking = Scenario::pricedBooking(350000, stage: Stage::Dikerjakan);
    $this->notaUrl = route('kasir.nota.show', $this->booking, false);
});

/** Nota pesanan tes ini, diterbitkan lewat Service. */
function issuedInvoice(): Invoice
{
    return app(InvoiceService::class)->issueInvoice(test()->booking, test()->kasir);
}

/** @param array<string, mixed> $form */
function payForm(Invoice $invoice, array $form): TestResponse
{
    return test()->post(route('invoices.payments.store', $invoice, false), $form);
}

it('menampilkan rincian dan tombol Buat nota selama nota belum ada', function () {
    $this->get($this->notaUrl)
        ->assertOk()
        ->assertSee('Nota dan pembayaran')
        ->assertSee('Rincian nota')
        ->assertSee('Rp350.000')
        ->assertSee('Buat nota')
        ->assertSee(route('bookings.invoice.store', $this->booking, false), false)
        ->assertDontSee('Catat pembayaran')
        ->assertDontSee('Ringkasan tagihan');
});

it('menerbitkan nota dan langsung menampilkan ringkasan, formulir pembayaran dengan nominal terisi sisa tagihan', function () {
    $this->post(route('bookings.invoice.store', $this->booking, false))
        ->assertRedirect($this->notaUrl);

    $invoice = Invoice::query()->sole();

    $this->get($this->notaUrl)
        ->assertOk()
        ->assertSee('Nota '.$invoice->invoice_number.' dibuat.')
        ->assertSee('Ringkasan tagihan')
        ->assertSee('Belum dibayar')
        ->assertSee('Sisa tagihan')
        ->assertSee('Catat pembayaran')
        ->assertSee('name="amount"', false)
        ->assertSee('value="350000"', false)
        ->assertSee('Belum ada pembayaran tercatat.');
});

it('klik ganda menerbitkan satu nota saja dan mengabarkan bahwa nota sudah ada', function () {
    $this->post(route('bookings.invoice.store', $this->booking, false))->assertRedirect($this->notaUrl);
    $this->post(route('bookings.invoice.store', $this->booking, false))->assertRedirect($this->notaUrl);

    expect(Invoice::query()->count())->toBe(1);

    $this->get($this->notaUrl)->assertSee('sudah ada.');
});

it('menolak nota untuk pesanan Batal dengan alasan tertulis dan tombol yang tidak aktif', function () {
    $cancelled = Scenario::pricedBooking(200000, stage: Stage::Batal);
    $url = route('kasir.nota.show', $cancelled, false);

    $this->get($url)
        ->assertOk()
        ->assertSee('Pesanan ini dibatalkan, jadi nota tidak dapat dibuat.')
        ->assertSee('disabled', false)
        ->assertDontSee(route('bookings.invoice.store', $cancelled, false), false);

    $this->post(route('bookings.invoice.store', $cancelled, false))->assertRedirect($url);
    $this->get($url)->assertSee('Pesanan yang dibatalkan tidak dapat dibuatkan nota.');

    expect(Invoice::query()->count())->toBe(0);
});

it('mencatat pembayaran sebagian: sisa turun, riwayat menyebut metode dan pencatatnya', function () {
    $invoice = issuedInvoice();

    payForm($invoice, ['method' => 'tunai', 'amount' => '100000'])->assertRedirect($this->notaUrl);

    $payment = Payment::query()->sole();
    expect($payment->method)->toBe(PaymentMethod::Tunai)
        ->and((int) $payment->amount)->toBe(100000)
        ->and($payment->status)->toBe(PaymentStatus::Berhasil);

    $this->get($this->notaUrl)
        ->assertOk()
        ->assertSee('Pembayaran Rp100.000 (Tunai) tercatat. Sisa Rp250.000.')
        ->assertSee('Dibayar sebagian')
        ->assertSee('Riwayat pembayaran')
        ->assertSee('oleh '.$this->kasir->name)
        ->assertSee('value="250000"', false);
});

it('menolak nominal melebihi sisa dengan galat di bawah kolom nominal, tanpa mencatat apa pun', function () {
    $invoice = issuedInvoice();

    payForm($invoice, ['method' => 'tunai', 'amount' => '400000'])->assertRedirect($this->notaUrl);

    expect(Payment::query()->count())->toBe(0);

    $this->get($this->notaUrl)
        ->assertSee('Nominal melebihi sisa tagihan Rp350.000.')
        ->assertSee('id="amount-error"', false)
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('value="400000"', false) // isian tetap supaya bisa diperbaiki
        ->assertSee('Catat pembayaran')
        ->assertDontSee('Perubahan belum tersimpan'); // tidak dobel dengan ringkasan galat di atas
});

it('membaca nominal seperti tertulis di nota: 150.000, Rp 150.000, dan 150.000,00', function (string $typed) {
    $invoice = issuedInvoice();

    payForm($invoice, ['method' => 'qris', 'amount' => $typed])->assertRedirect($this->notaUrl);

    expect((int) Payment::query()->sole()->amount)->toBe(150000);
})->with([
    'titik ribuan' => '150.000',
    'awalan Rp' => 'Rp 150.000',
    'dengan sen nol' => '150.000,00',
    'angka polos' => '150000',
]);

it('melunasi nota: status Lunas, formulir diganti keterangan, dan pembayaran lagi ditolak dengan pesan halaman', function () {
    $invoice = issuedInvoice();
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Dp, 100000, $this->kasir);

    payForm($invoice, ['method' => 'transfer', 'amount' => '250000'])->assertRedirect($this->notaUrl);

    $this->get($this->notaUrl)
        ->assertSee('Sisa Rp0 · Lunas.')
        ->assertSee('Lunas')
        ->assertSee('Nota ini sudah lunas. Tidak ada sisa tagihan yang perlu dibayar.')
        ->assertDontSee('Catat pembayaran');

    payForm($invoice, ['method' => 'tunai', 'amount' => '1'])->assertRedirect($this->notaUrl);
    $this->get($this->notaUrl)->assertSee('Nota ini sudah lunas, tidak ada sisa tagihan.');

    expect(Payment::query()->count())->toBe(2);
});

it('menolak isian yang salah bentuk dengan pesan Indonesia di kolomnya', function (array $form, string $field, string $message) {
    $invoice = issuedInvoice();

    $this->from($this->notaUrl)->post(route('invoices.payments.store', $invoice, false), $form)
        ->assertRedirect($this->notaUrl)
        ->assertSessionHasErrors([$field => $message]);

    expect(Payment::query()->count())->toBe(0);
})->with([
    'metode kosong' => [['amount' => '1000'], 'method', 'Pilih metode pembayaran: tunai, QRIS, transfer, atau DP.'],
    'metode asing' => [['method' => 'kartu', 'amount' => '1000'], 'method', 'Pilih metode pembayaran: tunai, QRIS, transfer, atau DP.'],
    'nominal kosong' => [['method' => 'tunai'], 'amount', 'Isi nominal pembayaran, contoh 150000.'],
    'nominal bukan angka' => [['method' => 'tunai', 'amount' => 'seratus ribu'], 'amount', 'Nominal harus berupa angka rupiah bulat, contoh 150000.'],
    'nominal nol' => [['method' => 'tunai', 'amount' => '0'], 'amount', 'Nominal harus lebih dari Rp0.'],
    'nominal berpecahan' => [['method' => 'tunai', 'amount' => '1000,50'], 'amount', 'Nominal harus berupa angka rupiah bulat, contoh 150000.'],
]);

it('menampilkan galat metode di bawah pilihan metode', function () {
    $invoice = issuedInvoice();

    payForm($invoice, ['amount' => '1000']);

    $this->get($this->notaUrl)
        ->assertSee('id="method-error"', false)
        ->assertSee('Pilih metode pembayaran: tunai, QRIS, transfer, atau DP.');
});

it('pesanan Batal yang sudah punya nota tidak menerima pembayaran baru', function () {
    $invoice = issuedInvoice();
    $this->booking->update(['stage' => Stage::Batal]);

    $this->get($this->notaUrl)
        ->assertSee('Pesanan ini dibatalkan. Pembayaran baru tidak dapat dicatat.')
        ->assertDontSee('Catat pembayaran');

    payForm($invoice, ['method' => 'tunai', 'amount' => '1000'])->assertRedirect($this->notaUrl);

    expect(Payment::query()->count())->toBe(0);
});

it('membagikan nota: tautan WhatsApp berisi tautan nota, PDF, dan tautan publik', function () {
    $invoice = issuedInvoice();

    $page = $this->get($this->notaUrl)->assertOk()
        ->assertSee('Bagikan nota')
        ->assertSee('Kirim nota ke WhatsApp')
        ->assertSee('https://wa.me/'.$this->booking->customer->whatsapp.'?text=', false)
        ->assertSee(rawurlencode(route('nota.show', $invoice->public_token)), false)
        ->assertSee('Unduh PDF')
        ->assertSee(route('nota.pdf', $invoice->public_token, false), false)
        ->assertSee('Buka sebagai pelanggan');

    expect($page->getContent())->toContain('value="'.route('nota.show', $invoice->public_token).'"');
});

it('pelanggan tanpa nomor WhatsApp yang valid: tombol kirim nonaktif dengan alasan, PDF tetap ada', function () {
    issuedInvoice();
    $this->booking->customer->update(['whatsapp' => '12345']);

    $this->get($this->notaUrl)
        ->assertOk()
        ->assertSee('Nomor WhatsApp pelanggan tidak valid atau datanya sudah dihapus.')
        ->assertDontSee('https://wa.me/', false)
        ->assertSee('Unduh PDF');
});

it('detail pesanan S11 menawarkan Buat nota, lalu Lihat nota dengan status dan sisa tagihan', function () {
    $detail = route('kasir.pesanan.show', $this->booking, false);

    $this->get($detail)
        ->assertSee('Nota dan pembayaran')
        ->assertSee(route('bookings.invoice.store', $this->booking, false), false)
        ->assertDontSee('Lihat nota');

    $invoice = issuedInvoice();
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Dp, 50000, $this->kasir);

    $this->get($detail)
        ->assertSee($invoice->invoice_number)
        ->assertSee('Dibayar sebagian')
        ->assertSee('Sisa tagihan')
        ->assertSee('Rp300.000')
        ->assertSee('Lihat nota')
        ->assertSee($this->notaUrl, false)
        ->assertDontSee(route('bookings.invoice.store', $this->booking, false), false);
});

it('papan S6 menautkan Nota dan pembayaran dari menu baris', function () {
    $this->get('/kasir/antrean')->assertOk()->assertSee('Nota dan pembayaran');
});
