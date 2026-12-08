<?php

use App\Enums\PaymentMethod;
use App\Enums\Stage;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\WarrantyService;
use App\Support\BusinessSettings;
use Tests\Feature\Services\Support\Scenario;

/*
 * Isi nota PDF (resources/views/pdf/nota.blade.php) diperiksa lewat HTML-nya: teks di dalam berkas PDF
 * terkompresi sehingga tidak dapat dicari langsung.
 */

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->kasir = Scenario::kasir();

    $settings = app(BusinessSettings::class);
    $settings->set('business_name', '317 Autowrap');
    $settings->set('address', 'Jl. Contoh No. 7, Bandung');
    $settings->set('whatsapp', '6281200000317');

    $this->customer = Customer::factory()->create(['name' => 'Budi Santoso', 'whatsapp' => '6281234567890']);
    $this->vehicle = Vehicle::factory()->create(['customer_id' => $this->customer->id, 'plate_number' => 'D 1234 ABC', 'car_model' => 'Toyota Fortuner']);

    $this->html = function ($invoice): string {
        return view('pdf.nota', app(InvoiceService::class)->receiptData($invoice->fresh()))->render();
    };
    $this->booking = fn (array $attributes = [], ?Stage $stage = null) => Scenario::pricedBooking(
        350000,
        Scenario::warrantyService(30, 90, name: 'Coating Ceramic'),
        $stage,
        [
            'customer_id' => $this->customer->id,
            'vehicle_id' => $this->vehicle->id,
            'booking_code' => 'BK-261207-7K3P',
            'start_at' => jakarta('2026-12-07 10:00'),
            'end_at' => jakarta('2026-12-07 11:00'),
            ...$attributes,
        ],
    );
});

it('memuat data usaha, nomor nota, tanggal terbit, kode booking, pelanggan, kendaraan, layanan, dan harga', function () {
    $invoice = Scenario::invoice(($this->booking)(), $this->kasir);

    $html = ($this->html)($invoice);

    expect($html)->toContain('317 Autowrap')
        ->and($html)->toContain('Jl. Contoh No. 7, Bandung')
        ->and($html)->toContain('+6281200000317')
        ->and($html)->toContain('INV-261207-7K3P')
        ->and($html)->toContain('Terbit 7 Desember 2026')
        ->and($html)->toContain('BK-261207-7K3P')
        ->and($html)->toContain('Budi Santoso')
        ->and($html)->toContain('D 1234 ABC')
        ->and($html)->toContain('Toyota Fortuner')
        ->and($html)->toContain('Sen, 7 Des 2026, pukul 10.00')
        ->and($html)->toContain('Coating Ceramic')
        ->and($html)->toContain('Sedang')
        ->and($html)->toContain('Rp350.000');
});

it('menampilkan DP, sisa tagihan, riwayat pembayaran, dan status Dibayar sebagian', function () {
    $invoice = Scenario::invoice(($this->booking)(), $this->kasir);
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Dp, 100000, $this->kasir);

    $html = ($this->html)($invoice);

    expect($html)->toContain('termasuk DP Rp100.000')
        ->and($html)->toContain('Rp250.000')
        ->and($html)->toContain('DP (uang muka)')
        ->and($html)->toContain('7 Des 2026, 09.00')
        ->and($html)->toContain('DIBAYAR SEBAGIAN')
        ->and($html)->not->toContain('Belum ada pembayaran');
});

it('status BELUM DIBAYAR tanpa pembayaran dan LUNAS dengan sisa Rp0 setelah pelunasan', function () {
    $invoice = Scenario::invoice(($this->booking)(), $this->kasir);

    $unpaid = ($this->html)($invoice);

    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Qris, 350000, $this->kasir);
    $paid = ($this->html)($invoice);

    expect($unpaid)->toContain('BELUM DIBAYAR')->and($unpaid)->toContain('Belum ada pembayaran tercatat.')
        ->and($paid)->toContain('LUNAS')->and($paid)->toContain('Rp0')->and($paid)->toContain('QRIS')
        ->and($paid)->not->toContain('BELUM DIBAYAR');
});

it('nama pelanggan dan layanan di-escape sehingga HTML tidak ikut tereksekusi', function () {
    $this->customer->update(['name' => '<script>alert(1)</script> & Rekan']);
    $invoice = Scenario::invoice(($this->booking)(), $this->kasir);

    $html = ($this->html)($invoice);

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; &amp; Rekan');
});

it('catatan garansi: berlaku sampai tanggal tertentu bila garansi sudah ada, ketentuan hari bila belum, tidak ada bila layanan tanpa garansi', function () {
    $booking = ($this->booking)([], Stage::Menunggu);
    $invoice = Scenario::invoice($booking, $this->kasir);

    $before = ($this->html)($invoice);

    app(WarrantyService::class)->createForBooking($booking, jakarta('2026-12-08 10:00'));
    $after = ($this->html)($invoice);

    $noWarranty = Scenario::invoice(Scenario::pricedBooking(100000, Scenario::warrantyService(0, null)), $this->kasir);

    expect($before)->toContain('bergaransi 30 hari, dihitung sejak pekerjaan selesai')
        ->and($after)->toMatch('/Garansi pengerjaan Coating Ceramic \d+ berlaku 8 Des 2026/')
        ->and($after)->toContain('sampai 7 Jan 2027')
        ->and($after)->not->toContain('dihitung sejak pekerjaan selesai')
        ->and(($this->html)($noWarranty))->not->toContain('aransi');
});

it('pesanan yang dibatalkan ditandai pada nota', function () {
    $booking = ($this->booking)();
    $invoice = Scenario::invoice($booking, $this->kasir);
    $booking->update(['stage' => Stage::Batal]);

    expect(($this->html)($invoice))->toContain('Pesanan ini sudah dibatalkan.');
});

it('alamat atau WhatsApp usaha yang kosong tidak mencetak baris kosong', function () {
    $settings = app(BusinessSettings::class);
    $settings->set('address', '');
    $settings->set('whatsapp', '');
    $invoice = Scenario::invoice(($this->booking)(), $this->kasir);

    $html = ($this->html)($invoice);

    expect($html)->not->toContain('WhatsApp +')->and($html)->not->toContain('WhatsApp </div>');
});

it('kendaraan tanpa model tidak mencetak pemisah kosong', function () {
    $this->vehicle->update(['car_model' => null]);
    $invoice = Scenario::invoice(($this->booking)(), $this->kasir);

    expect(($this->html)($invoice))->not->toContain('&middot;');
});
