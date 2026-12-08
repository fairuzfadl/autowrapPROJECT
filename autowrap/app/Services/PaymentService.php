<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\PaymentRuleViolation;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Support\InvoiceBalance;
use App\Support\Rupiah;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M5 Pembayaran: pencatatan pembayaran manual dan hitungan sisa tagihan (FR-12.2, UC-10, TC-08).
 *
 * Uang disimpan DECIMAL(12,2) tetapi seluruh hitungan memakai rupiah bulat (App\Support\Rupiah).
 * Hanya pembayaran berstatus Berhasil yang dihitung; pembayaran manual Kasir langsung Berhasil
 * (status Menunggu dan Gagal disiapkan untuk QRIS mandiri R4).
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - PaymentRuleViolation   nominal melebihi sisa atau nota sudah lunas (409, turunan BookingRuleViolation;
 *                           `remaining` berisi sisa tagihan)
 *  - BookingRuleViolation   nota tidak ada lagi atau pesanan Batal (409)
 *  - ValidationException    nominal bukan rupiah bulat > 0 (kunci `amount`), metode tidak dikenal (kunci `method`)
 *  - AuthorizationException pelaku bukan Kasir (403)
 */
class PaymentService
{
    /**
     * Catat pembayaran manual atas nota (tunai, QRIS mesin kasir, transfer, atau DP). Berjalan dalam
     * transaksi dengan penguncian baris nota (SELECT ... FOR UPDATE), sehingga dua pembayaran yang
     * masuk bersamaan tidak dapat sama-sama lolos melewati sisa tagihan.
     *
     * Aturan (SDD 3.8): nominal > 0 dan jumlah yang sudah dibayar + nominal <= total nota.
     * Sisa tagihan setelahnya: balance($invoice)->remaining.
     *
     * @param  PaymentMethod|string  $method  nilai enum atau teksnya ("tunai", "qris", "transfer", "dp")
     * @param  int|string  $amount  rupiah bulat; teks "150000" atau "150000.00" diterima, "150000.50" ditolak
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws ValidationException metode tidak dikenal (method) atau nominal bukan rupiah bulat > 0 (amount)
     * @throws PaymentRuleViolation nominal melebihi sisa, atau nota sudah lunas
     * @throws BookingRuleViolation nota tidak ditemukan, atau pesanan sudah dibatalkan
     */
    public function recordPayment(Invoice $invoice, PaymentMethod|string $method, int|string $amount, User $actor): Payment
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException('Hanya Kasir yang dapat mencatat pembayaran.');
        }

        $method = $this->resolveMethod($method);
        $amount = $this->resolveAmount($amount);

        return DB::transaction(function () use ($invoice, $method, $amount, $actor): Payment {
            /** @var Invoice|null $locked */
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw new BookingRuleViolation('Nota tidak ditemukan atau sudah dihapus.');
            }

            // value() melewati cast model, jadi hasilnya sudah enum Stage.
            $stage = Booking::query()->whereKey($locked->booking_id)->value('stage');
            if ($stage === Stage::Batal) {
                throw new BookingRuleViolation('Pesanan sudah dibatalkan, pembayaran tidak dapat dicatat.');
            }

            $balance = $this->computeBalance($locked, lock: true);

            if ($balance->remaining === 0) {
                throw new PaymentRuleViolation('Nota ini sudah lunas, tidak ada sisa tagihan.', 0);
            }

            if ($amount > $balance->remaining) {
                throw new PaymentRuleViolation(
                    'Nominal melebihi sisa tagihan '.Rupiah::format($balance->remaining).'.',
                    $balance->remaining,
                );
            }

            /** @var Payment $payment */
            $payment = Payment::query()->create([
                'invoice_id' => $locked->id,
                'method' => $method,
                'amount' => $amount,
                'status' => PaymentStatus::Berhasil,
                'paid_at' => now(),
                'recorded_by' => $actor->id,
            ]);

            // Muatan pembayaran pada instans pemanggil sudah basi.
            $invoice->unsetRelation('payments');

            return $payment;
        });
    }

    /**
     * Posisi tagihan nota saat ini: total, dibayar, DP, sisa, dan status (Belum dibayar, Sebagian, Lunas).
     */
    public function balance(Invoice $invoice): InvoiceBalance
    {
        return $this->computeBalance($invoice, lock: false);
    }

    /**
     * Pembayaran berstatus Berhasil pada nota, urut waktu bayar lalu id (untuk rincian S12, S20, dan PDF).
     *
     * @return Collection<int, Payment>
     */
    public function payments(Invoice $invoice): Collection
    {
        return Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Berhasil->value)
            ->with('recorder')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  bool  $lock  baca dengan FOR UPDATE agar melihat data terbaru di dalam transaksi pencatatan
     */
    private function computeBalance(Invoice $invoice, bool $lock): InvoiceBalance
    {
        $query = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Berhasil->value)
            ->selectRaw(
                'COALESCE(SUM(amount), 0) AS paid, COALESCE(SUM(CASE WHEN method = ? THEN amount ELSE 0 END), 0) AS down_payment',
                [PaymentMethod::Dp->value],
            );

        if ($lock) {
            $query->lockForUpdate();
        }

        $row = $query->first();

        return new InvoiceBalance(
            total: Rupiah::fromDecimal($invoice->total),
            paid: Rupiah::fromDecimal($row?->getAttribute('paid')),
            downPayment: Rupiah::fromDecimal($row?->getAttribute('down_payment')),
        );
    }

    /**
     * @throws ValidationException
     */
    private function resolveMethod(PaymentMethod|string $method): PaymentMethod
    {
        $resolved = $method instanceof PaymentMethod ? $method : PaymentMethod::tryFrom(strtolower(trim($method)));

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'method' => 'Pilih metode pembayaran: tunai, QRIS, transfer, atau DP.',
            ]);
        }

        return $resolved;
    }

    /**
     * @throws ValidationException
     */
    private function resolveAmount(int|string $amount): int
    {
        $whole = Rupiah::parseWhole($amount);

        if ($whole === null) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal harus berupa angka rupiah bulat, contoh 150000.',
            ]);
        }

        if ($whole < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal harus lebih dari Rp0.',
            ]);
        }

        return $whole;
    }
}
