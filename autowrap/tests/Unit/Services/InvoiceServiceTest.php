<?php

use App\Enums\PaymentMethod;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\ServicePrice;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Support\BusinessSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->kasir = Scenario::kasir();
    $this->invoices = app(InvoiceService::class);
});

// issueInvoice -----------------------------------------------------------------------------------

it('menerbitkan nota: total dari harga pesanan, nomor INV dari kode booking, token publik, dan pencatatnya (T-301)', function () {
    $booking = Scenario::pricedBooking(350000, attributes: ['booking_code' => 'BK-261207-7K3P']);

    $invoice = $this->invoices->issueInvoice($booking, $this->kasir);

    expect($invoice->wasRecentlyCreated)->toBeTrue()
        ->and($invoice->booking_id)->toBe($booking->id)
        ->and($invoice->invoice_number)->toBe('INV-261207-7K3P')
        ->and($invoice->total)->toBe('350000.00')
        ->and($invoice->issued_by)->toBe($this->kasir->id)
        ->and($invoice->issued_at->equalTo(jakarta('2026-12-07 09:00:00')))->toBeTrue()
        ->and($invoice->public_token)->toMatch('/^[A-Za-z0-9_-]{32}$/')
        ->and($invoice->pdf_path)->toBeNull();
});

it('menerbitkan nota dua kali mengembalikan nota yang sama tanpa membuat baris baru (klik ganda)', function () {
    $booking = Scenario::pricedBooking();
    $lainnya = Scenario::kasir();

    $first = $this->invoices->issueInvoice($booking, $this->kasir);
    $second = $this->invoices->issueInvoice($booking, $lainnya);

    expect($second->id)->toBe($first->id)
        ->and($second->public_token)->toBe($first->public_token)
        ->and($second->wasRecentlyCreated)->toBeFalse()
        ->and($second->issued_by)->toBe($this->kasir->id)
        ->and(Invoice::query()->count())->toBe(1);
});

it('dua instans pesanan basi yang sama-sama menerbitkan nota tetap menghasilkan satu nota', function () {
    $booking = Scenario::pricedBooking();
    $a = Booking::query()->findOrFail($booking->id);
    $b = Booking::query()->findOrFail($booking->id);

    $first = $this->invoices->issueInvoice($a, $this->kasir);
    $second = $this->invoices->issueInvoice($b, $this->kasir);

    expect($second->id)->toBe($first->id)
        ->and(Invoice::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('nota dapat diterbitkan pada tahap apa pun selain Batal', function (Stage $stage) {
    $invoice = $this->invoices->issueInvoice(Scenario::pricedBooking(stage: $stage), $this->kasir);

    expect($invoice->exists)->toBeTrue();
})->with([
    'Menunggu' => [Stage::Menunggu],
    'Dikerjakan' => [Stage::Dikerjakan],
    'QC' => [Stage::Qc],
    'Selesai' => [Stage::Selesai],
    'Diambil' => [Stage::Diambil],
]);

it('menolak menerbitkan nota untuk pesanan Batal', function () {
    $booking = Scenario::pricedBooking(stage: Stage::Batal);

    expect(fn () => $this->invoices->issueInvoice($booking, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'dibatalkan');

    expect(Invoice::query()->count())->toBe(0);
});

it('menolak menerbitkan nota bila instans pemanggil basi dan pesanan sudah dibatalkan', function () {
    $booking = Scenario::pricedBooking();
    Booking::query()->whereKey($booking->id)->update(['stage' => Stage::Batal->value]);

    expect($booking->stage)->toBe(Stage::Menunggu); // instans basi

    expect(fn () => $this->invoices->issueInvoice($booking, $this->kasir))
        ->toThrow(BookingRuleViolation::class);

    expect(Invoice::query()->count())->toBe(0);
});

it('hanya Kasir yang dapat menerbitkan nota', function () {
    $booking = Scenario::pricedBooking();

    foreach ([Scenario::pemilik(), Scenario::teknisi()] as $actor) {
        expect(fn () => $this->invoices->issueInvoice($booking, $actor))
            ->toThrow(AuthorizationException::class);
    }

    expect(Invoice::query()->count())->toBe(0);
});

it('pesanan yang sudah tidak ada ditolak dengan BookingRuleViolation', function () {
    $booking = Scenario::pricedBooking();
    Booking::query()->whereKey($booking->id)->delete();

    expect(fn () => $this->invoices->issueInvoice($booking, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'tidak ditemukan');
});

it('TC-14: total nota mengikuti harga yang disalin ke pesanan, bukan harga layanan terkini', function () {
    Scenario::businessHours();
    Scenario::area();
    $service = Scenario::service(60, '250000.00');
    $booking = Scenario::booking($service, '2026-12-08 10:00');

    ServicePrice::query()->where('service_id', $service->id)->update(['price' => '999000.00']);

    $invoice = $this->invoices->issueInvoice($booking, $this->kasir);

    expect($invoice->total)->toBe('250000.00');
});

it('mengunci baris pesanan saat menerbitkan (SELECT ... FOR UPDATE) agar dua permintaan tidak membuat dua nota', function () {
    $booking = Scenario::pricedBooking();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    $this->invoices->issueInvoice($booking, $this->kasir);

    expect(collect($queries)->contains(
        fn (string $sql) => str_contains($sql, 'from `bookings`') && str_contains($sql, 'for update'),
    ))->toBeTrue();
});

it('satu pesanan satu nota: basis data menolak nota kedua walau service dilewati (UNIQUE booking_id)', function () {
    $booking = Scenario::pricedBooking();
    $this->invoices->issueInvoice($booking, $this->kasir);

    expect(fn () => Invoice::query()->create([
        'booking_id' => $booking->id,
        'invoice_number' => 'INV-DUPLIKAT',
        'total' => 1000,
        'issued_by' => $this->kasir->id,
        'issued_at' => now(),
        'public_token' => 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA',
    ]))->toThrow(QueryException::class);
});

it('numberFor() mengganti awalan BK- menjadi INV- dan mempertahankan sisanya', function () {
    $booking = Scenario::pricedBooking(attributes: ['booking_code' => 'BK-270102-ZZ9A']);

    expect(InvoiceService::numberFor($booking))->toBe('INV-270102-ZZ9A');
});

// Pencarian --------------------------------------------------------------------------------------

it('findForBooking() null sebelum nota terbit dan mengembalikan nota sesudahnya', function () {
    $booking = Scenario::pricedBooking();

    expect($this->invoices->findForBooking($booking))->toBeNull();

    $invoice = $this->invoices->issueInvoice($booking, $this->kasir);

    expect($this->invoices->findForBooking($booking)?->id)->toBe($invoice->id);
});

it('findByPublicToken() menemukan nota lewat token dan memuat relasi untuk tampilan (S20)', function () {
    $invoice = Scenario::invoice(Scenario::pricedBooking(), $this->kasir);

    $found = $this->invoices->findByPublicToken($invoice->public_token);

    expect($found?->id)->toBe($invoice->id)
        ->and($found->relationLoaded('booking'))->toBeTrue()
        ->and($found->booking->relationLoaded('customer'))->toBeTrue()
        ->and($found->booking->relationLoaded('vehicle'))->toBeTrue()
        ->and($found->booking->relationLoaded('service'))->toBeTrue()
        ->and($found->relationLoaded('payments'))->toBeTrue();
});

it('findByPublicToken() peka huruf besar/kecil: token dengan huruf diubah tidak ditemukan', function () {
    $invoice = Scenario::invoice(Scenario::pricedBooking(), $this->kasir);
    $token = 'AbCdEfGhIjKlMnOpQrStUvWxYz012345';
    $invoice->forceFill(['public_token' => $token])->save();

    expect($this->invoices->findByPublicToken($token)?->id)->toBe($invoice->id)
        ->and($this->invoices->findByPublicToken(strtolower($token)))->toBeNull()
        ->and($this->invoices->findByPublicToken(strtoupper($token)))->toBeNull();
});

it('findByPublicToken() null untuk token yang bentuknya salah tanpa menyentuh basis data', function (string $token) {
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    expect($this->invoices->findByPublicToken($token))->toBeNull()
        ->and($queries)->toBe(0);
})->with([
    'kosong' => [''],
    'terlalu pendek' => ['abc'],
    'terlalu panjang' => [str_repeat('a', 33)],
    'karakter terlarang' => ['AbCdEfGhIjKlMnOpQrStUvWxYz01234!'],
    'injeksi' => ["' OR '1'='1' --              "],
]);

it('findByPublicToken() null untuk token acak yang tidak ada', function () {
    Scenario::invoice(Scenario::pricedBooking(), $this->kasir);

    expect($this->invoices->findByPublicToken(str_repeat('Z', 32)))->toBeNull();
});

it('token publik nota tidak ikut serialisasi model', function () {
    $invoice = Scenario::invoice(Scenario::pricedBooking(), $this->kasir);

    expect($invoice->toArray())->not->toHaveKey('public_token')
        ->and(json_encode($invoice))->not->toContain($invoice->public_token);
});

// Data dan PDF -----------------------------------------------------------------------------------

it('receiptData() menyatukan nota, pesanan, pembayaran, sisa tagihan, dan data usaha', function () {
    $settings = app(BusinessSettings::class);
    $settings->set('business_name', '317 Autowrap');
    $settings->set('address', 'Jl. Contoh No. 7, Bandung');
    $settings->set('whatsapp', '6281200000317');

    $invoice = Scenario::invoice(Scenario::pricedBooking(350000), $this->kasir);
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Dp, 100000, $this->kasir);

    $data = $this->invoices->receiptData($invoice);

    expect($data['invoice']->is($invoice))->toBeTrue()
        ->and($data['booking']->id)->toBe($invoice->booking_id)
        ->and($data['customer']->id)->toBe($data['booking']->customer_id)
        ->and($data['vehicle']->id)->toBe($data['booking']->vehicle_id)
        ->and($data['service']->id)->toBe($data['booking']->service_id)
        ->and($data['warranty'])->toBeNull()
        ->and($data['payments'])->toHaveCount(1)
        ->and($data['balance']->remaining)->toBe(250000)
        ->and($data['business'])->toBe([
            'name' => '317 Autowrap',
            'address' => 'Jl. Contoh No. 7, Bandung',
            'whatsapp' => '6281200000317',
        ]);
});

it('nota PDF berupa dokumen PDF satu halaman berukuran A5 potret (T-302)', function () {
    $invoice = Scenario::invoice(Scenario::pricedBooking(350000), $this->kasir);
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Dp, 100000, $this->kasir);

    $pdf = $this->invoices->renderPdf($invoice);

    expect($pdf)->toStartWith('%PDF-')
        ->and(strlen($pdf))->toBeGreaterThan(1500)
        ->and(strlen($pdf))->toBeLessThan(200 * 1024); // huruf di-subset, bukan seluruh berkas DejaVu (~1 MB)

    preg_match('/\/MediaBox\s*\[\s*[\d.]+\s+[\d.]+\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $box);
    preg_match_all('/\/Type\s*\/Page(?![s\w])/', $pdf, $pages);

    expect((float) $box[1])->toEqualWithDelta(419.53, 0.5)  // A5: 148 x 210 mm
        ->and((float) $box[2])->toEqualWithDelta(595.28, 0.5)
        ->and($pages[0])->toHaveCount(1);
});

it('nama berkas unduhan memuat nomor nota', function () {
    $invoice = Scenario::invoice(Scenario::pricedBooking(attributes: ['booking_code' => 'BK-261207-7K3P']), $this->kasir);

    expect($this->invoices->pdfFileName($invoice))->toBe('nota-INV-261207-7K3P.pdf');
});

it('render PDF dua kali memberi isi yang mengikuti pembayaran terbaru (tidak disimpan)', function () {
    $invoice = Scenario::invoice(Scenario::pricedBooking(350000), $this->kasir);

    $html = fn () => view('pdf.nota', $this->invoices->receiptData($invoice->fresh()))->render();

    $unpaid = $html();
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Tunai, 350000, $this->kasir);
    $paid = $html();

    expect($unpaid)->toContain('BELUM DIBAYAR')->and($unpaid)->not->toContain('LUNAS')
        ->and($paid)->toContain('LUNAS')->and($paid)->not->toContain('BELUM DIBAYAR');
});
