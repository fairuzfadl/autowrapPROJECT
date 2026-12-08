<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Status pembayaran sebuah nota. Tidak disimpan di basis data: selalu dihitung dari total nota
 * dan pembayaran berstatus Berhasil (PaymentService::balance).
 *
 *  - BelumBayar  belum ada pembayaran yang berhasil
 *  - Sebagian    sudah ada pembayaran (mis. DP) tetapi masih ada sisa
 *  - Lunas       sisa tagihan Rp0
 */
enum InvoiceStatus: string
{
    use HasValues;

    case BelumBayar = 'belum_bayar';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';

    public function label(): string
    {
        return match ($this) {
            self::BelumBayar => 'Belum dibayar',
            self::Sebagian => 'Dibayar sebagian',
            self::Lunas => 'Lunas',
        };
    }
}
