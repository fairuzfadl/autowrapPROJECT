<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageStatus;

/**
 * Hasil penyerahan pesan ke gateway.
 *
 *  - status     Siap (draf menunggu klik Kasir), Terkirim, atau Gagal
 *  - link       tautan wa.me untuk tombol Kasir; ada pada ManualWhatsApp, null pada gateway API
 *  - reference  id pesan dari penyedia (R3), bila ada
 *  - error      alasan kegagalan, hanya saat status Gagal
 */
final readonly class WhatsAppDelivery
{
    public function __construct(
        public MessageStatus $status,
        public ?string $link = null,
        public ?string $reference = null,
        public ?string $error = null,
    ) {}
}
