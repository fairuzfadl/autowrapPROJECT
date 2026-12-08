<?php

namespace App\Support;

use App\Enums\InvoiceStatus;

/**
 * Posisi tagihan sebuah nota pada satu saat: total, yang sudah dibayar, sisa, dan status.
 * Seluruh angka rupiah bulat (int). Dihasilkan PaymentService::balance(); tidak disimpan.
 *
 * Hanya pembayaran berstatus Berhasil yang dihitung. `downPayment` adalah bagian dari `paid` yang
 * dicatat dengan metode DP (uang muka).
 */
final readonly class InvoiceBalance
{
    public InvoiceStatus $status;

    public int $remaining;

    public function __construct(
        public int $total,
        public int $paid,
        public int $downPayment,
    ) {
        $this->remaining = max(0, $total - $paid);

        $this->status = match (true) {
            $this->remaining === 0 => InvoiceStatus::Lunas,
            $paid > 0 => InvoiceStatus::Sebagian,
            default => InvoiceStatus::BelumBayar,
        };
    }

    public function isPaid(): bool
    {
        return $this->status === InvoiceStatus::Lunas;
    }

    /**
     * @return array{total: int, paid: int, down_payment: int, remaining: int, status: string, status_label: string, is_paid: bool}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'paid' => $this->paid,
            'down_payment' => $this->downPayment,
            'remaining' => $this->remaining,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_paid' => $this->isPaid(),
        ];
    }
}
