<?php

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\PaymentRuleViolation;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->kasir = Scenario::kasir();
    $this->payments = app(PaymentService::class);
    $this->invoice = Scenario::invoice(Scenario::pricedBooking(350000), $this->kasir);
});

// recordPayment: DP dan pelunasan ----------------------------------------------------------------

it('mencatat DP lalu pelunasan: sisa tagihan dihitung dari total dikurangi pembayaran (T-301, UC-10)', function () {
    $dp = $this->payments->recordPayment($this->invoice, PaymentMethod::Dp, 100000, $this->kasir);

    $afterDp = $this->payments->balance($this->invoice);

    expect($dp->method)->toBe(PaymentMethod::Dp)
        ->and($dp->status)->toBe(PaymentStatus::Berhasil)
        ->and($dp->amount)->toBe('100000.00')
        ->and($dp->recorded_by)->toBe($this->kasir->id)
        ->and($dp->paid_at->equalTo(jakarta('2026-12-07 09:00:00')))->toBeTrue()
        ->and($afterDp->total)->toBe(350000)
        ->and($afterDp->paid)->toBe(100000)
        ->and($afterDp->downPayment)->toBe(100000)
        ->and($afterDp->remaining)->toBe(250000)
        ->and($afterDp->status)->toBe(InvoiceStatus::Sebagian);

    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 250000, $this->kasir);

    $paid = $this->payments->balance($this->invoice);

    expect($paid->paid)->toBe(350000)
        ->and($paid->downPayment)->toBe(100000)
        ->and($paid->remaining)->toBe(0)
        ->and($paid->status)->toBe(InvoiceStatus::Lunas)
        ->and($paid->isPaid())->toBeTrue()
        ->and(Payment::query()->where('invoice_id', $this->invoice->id)->count())->toBe(2);
});

it('nota baru belum dibayar: sisa sama dengan total', function () {
    $balance = $this->payments->balance($this->invoice);

    expect($balance->remaining)->toBe(350000)
        ->and($balance->paid)->toBe(0)
        ->and($balance->status)->toBe(InvoiceStatus::BelumBayar);
});

it('nominal tepat sebesar sisa tagihan diterima dan melunasi nota (batas)', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Transfer, 350000, $this->kasir);

    expect($this->payments->balance($this->invoice)->status)->toBe(InvoiceStatus::Lunas);
});

it('nominal Rp1 di atas sisa tagihan ditolak (batas)', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Dp, 100000, $this->kasir);

    expect(fn () => $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 250001, $this->kasir))
        ->toThrow(PaymentRuleViolation::class);
});

it('metode QRIS dan Transfer dihitung sebagai pembayaran biasa, bukan DP', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Qris, 50000, $this->kasir);
    $this->payments->recordPayment($this->invoice, PaymentMethod::Transfer, 75000, $this->kasir);

    $balance = $this->payments->balance($this->invoice);

    expect($balance->paid)->toBe(125000)
        ->and($balance->downPayment)->toBe(0)
        ->and($balance->remaining)->toBe(225000);
});

// Kelebihan bayar (TC-08) ------------------------------------------------------------------------

it('TC-08: menolak nominal yang melebihi sisa tagihan, menyebut sisa, dan tidak menyimpan apa pun', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Dp, 100000, $this->kasir);

    try {
        $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 300000, $this->kasir);
        $this->fail('Seharusnya PaymentRuleViolation.');
    } catch (PaymentRuleViolation $e) {
        expect($e->getMessage())->toBe('Nominal melebihi sisa tagihan Rp250.000.')
            ->and($e->remaining)->toBe(250000)
            ->and($e->getStatusCode())->toBe(409)
            ->and($e)->toBeInstanceOf(BookingRuleViolation::class);
    }

    expect(Payment::query()->where('invoice_id', $this->invoice->id)->count())->toBe(1)
        ->and($this->payments->balance($this->invoice)->remaining)->toBe(250000);
});

it('menolak pembayaran pertama yang melebihi total nota', function () {
    expect(fn () => $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 400000, $this->kasir))
        ->toThrow(PaymentRuleViolation::class, 'Nominal melebihi sisa tagihan Rp350.000.');

    expect(Payment::query()->count())->toBe(0);
});

it('menolak nominal raksasa dengan PaymentRuleViolation, bukan galat basis data', function () {
    expect(fn () => $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, '999999999999999', $this->kasir))
        ->toThrow(PaymentRuleViolation::class);

    expect(Payment::query()->count())->toBe(0);
});

it('menolak pembayaran pada nota yang sudah lunas dengan sisa nol', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 350000, $this->kasir);

    try {
        $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 1000, $this->kasir);
        $this->fail('Seharusnya PaymentRuleViolation.');
    } catch (PaymentRuleViolation $e) {
        expect($e->getMessage())->toBe('Nota ini sudah lunas, tidak ada sisa tagihan.')
            ->and($e->remaining)->toBe(0);
    }

    expect(Payment::query()->count())->toBe(1);
});

it('klik ganda pelunasan: pembayaran kedua ditolak walau instans nota yang dibawa pemanggil basi', function () {
    $stale = $this->invoice->fresh();

    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 350000, $this->kasir);

    expect(fn () => $this->payments->recordPayment($stale, PaymentMethod::Tunai, 350000, $this->kasir))
        ->toThrow(PaymentRuleViolation::class, 'sudah lunas');

    expect(Payment::query()->count())->toBe(1);
});

it('dua pembayaran yang masing-masing muat tetapi bersama melebihi sisa: yang kedua ditolak', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 200000, $this->kasir);

    expect(fn () => $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 200000, $this->kasir))
        ->toThrow(PaymentRuleViolation::class, 'Nominal melebihi sisa tagihan Rp150.000.');

    expect($this->payments->balance($this->invoice)->paid)->toBe(200000);
});

// Validasi isian ---------------------------------------------------------------------------------

it('menolak nominal yang bukan rupiah bulat lebih dari nol dengan galat isian amount', function (int|string $amount) {
    try {
        $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, $amount, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('amount');
    }

    expect(Payment::query()->count())->toBe(0);
})->with([
    'nol' => [0],
    'negatif' => [-5000],
    'pecahan' => ['100000.50'],
    'huruf' => ['seratus ribu'],
    'kosong' => [''],
    'notasi ilmiah' => ['1e5'],
]);

it('menerima nominal teks "150000" dan "150000.00"', function () {
    $first = $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, '150000', $this->kasir);
    $second = $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, '100000.00', $this->kasir);

    expect($first->amount)->toBe('150000.00')
        ->and($second->amount)->toBe('100000.00')
        ->and($this->payments->balance($this->invoice)->remaining)->toBe(100000);
});

it('menerima metode berupa teks (huruf besar dan spasi diabaikan) dan menolak metode tidak dikenal', function () {
    $payment = $this->payments->recordPayment($this->invoice, ' QRIS ', 10000, $this->kasir);

    expect($payment->method)->toBe(PaymentMethod::Qris);

    try {
        $this->payments->recordPayment($this->invoice, 'kartu_kredit', 10000, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('method');
    }

    expect(Payment::query()->count())->toBe(1);
});

// Peran dan keadaan pesanan ----------------------------------------------------------------------

it('hanya Kasir yang dapat mencatat pembayaran (Pemilik dan Teknisi ditolak)', function () {
    foreach ([Scenario::pemilik(), Scenario::teknisi()] as $actor) {
        expect(fn () => $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 10000, $actor))
            ->toThrow(AuthorizationException::class);
    }

    expect(Payment::query()->count())->toBe(0);
});

it('menolak pembayaran untuk pesanan yang sudah dibatalkan', function () {
    $this->invoice->booking->update(['stage' => Stage::Batal]);

    expect(fn () => $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 10000, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'Pesanan sudah dibatalkan');

    expect(Payment::query()->count())->toBe(0);
});

it('nota yang sudah tidak ada ditolak dengan BookingRuleViolation', function () {
    $ghost = $this->invoice->replicate();
    $ghost->id = 999999;

    expect(fn () => $this->payments->recordPayment($ghost, PaymentMethod::Tunai, 10000, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'Nota tidak ditemukan');
});

it('mengunci baris nota dan pembayaran saat mencatat (SELECT ... FOR UPDATE) agar dua kasir tidak lolos bersamaan', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 10000, $this->kasir);

    $locking = collect($queries)->filter(fn (string $sql) => str_contains($sql, 'for update'));

    expect($locking->contains(fn (string $sql) => str_contains($sql, 'from `invoices`')))->toBeTrue()
        ->and($locking->contains(fn (string $sql) => str_contains($sql, 'from `payments`')))->toBeTrue();
});

// Hitungan: hanya pembayaran Berhasil ------------------------------------------------------------

it('pembayaran berstatus Menunggu atau Gagal tidak dihitung dan tidak muncul di daftar', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 50000, $this->kasir);

    foreach ([PaymentStatus::Menunggu, PaymentStatus::Gagal] as $status) {
        Payment::query()->create([
            'invoice_id' => $this->invoice->id,
            'method' => PaymentMethod::Qris,
            'amount' => 200000,
            'status' => $status,
        ]);
    }

    $balance = $this->payments->balance($this->invoice);

    expect($balance->paid)->toBe(50000)
        ->and($balance->remaining)->toBe(300000)
        ->and($this->payments->payments($this->invoice))->toHaveCount(1);
});

it('payments() berurutan menurut waktu bayar lalu id dan memuat pencatatnya', function () {
    $this->payments->recordPayment($this->invoice, PaymentMethod::Dp, 100000, $this->kasir);
    $this->travelTo(jakarta('2026-12-07 15:30:00'));
    $this->payments->recordPayment($this->invoice, PaymentMethod::Tunai, 250000, $this->kasir);

    $list = $this->payments->payments($this->invoice);

    expect($list->pluck('method')->all())->toBe([PaymentMethod::Dp, PaymentMethod::Tunai])
        ->and($list->first()->relationLoaded('recorder'))->toBeTrue()
        ->and($list->first()->recorder->is($this->kasir))->toBeTrue();
});

it('nota bertotal Rp0 langsung berstatus Lunas dan tidak menerima pembayaran', function () {
    $free = Scenario::invoice(Scenario::pricedBooking(0), $this->kasir);

    expect($this->payments->balance($free)->status)->toBe(InvoiceStatus::Lunas)
        ->and(fn () => $this->payments->recordPayment($free, PaymentMethod::Tunai, 1000, $this->kasir))
        ->toThrow(PaymentRuleViolation::class, 'sudah lunas');
});
