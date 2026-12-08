<?php

namespace App\Contracts;

use App\Enums\MessageChannel;
use App\Services\WhatsApp\WhatsAppDelivery;
use App\Services\WhatsApp\WhatsAppMessage;

/**
 * Gerbang pesan WhatsApp (SDD 3.3 dan 3.5 M8). NotificationService hanya bergantung pada antarmuka ini,
 * sehingga peralihan dari tombol (R1-R2, ManualWhatsApp) ke pengiriman otomatis (R3, CloudApiWhatsApp)
 * cukup mengganti pengikatan di CoreServiceProvider.
 */
interface WhatsAppGateway
{
    /**
     * Saluran yang dicatat di `message_logs.channel`.
     */
    public function channel(): MessageChannel;

    /**
     * Serahkan pesan. Tidak melempar untuk kegagalan pengiriman: kembalikan WhatsAppDelivery berstatus Gagal.
     *
     *  - ManualWhatsApp tidak mengirim apa pun; ia menyiapkan tautan wa.me (status Siap) yang dibuka Kasir.
     *  - CloudApiWhatsApp (R3) mengirim lewat Cloud API (status Terkirim atau Gagal).
     */
    public function deliver(WhatsAppMessage $message): WhatsAppDelivery;
}
