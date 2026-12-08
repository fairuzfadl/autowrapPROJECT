<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Status `message_logs.status`. Kolomnya VARCHAR(30) bebas (SDD 4.3 tidak memberi enum), jadi
 * nilai yang sah dijaga di sini.
 *
 *  - Siap      draf pesan sudah disiapkan, menunggu Kasir menekan "Kirim WhatsApp" (R1-R2, saluran tautan)
 *  - Terkirim  Kasir sudah membuka WhatsApp dengan draf (tautan) atau gateway menerima pesan (api, R3)
 *  - Gagal     gateway menolak atau gagal mengirim (api, R3)
 */
enum MessageStatus: string
{
    use HasValues;

    case Siap = 'siap';
    case Terkirim = 'terkirim';
    case Gagal = 'gagal';

    public function label(): string
    {
        return match ($this) {
            self::Siap => 'Siap dikirim',
            self::Terkirim => 'Terkirim',
            self::Gagal => 'Gagal kirim',
        };
    }
}
