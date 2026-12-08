<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppGateway;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Support\WhatsAppLink;

/**
 * Gateway R1-R2: tidak ada pesan yang dikirim server. Hanya menyiapkan tautan wa.me berisi draf; pesan
 * baru terkirim saat Kasir menekan "Kirim WhatsApp" lalu menekan kirim di aplikasi WhatsApp-nya sendiri.
 * Karena itu hasilnya selalu berstatus Siap; NotificationService::markSentManually mencatat klik Kasir.
 */
class ManualWhatsApp implements WhatsAppGateway
{
    public function channel(): MessageChannel
    {
        return MessageChannel::Tautan;
    }

    public function deliver(WhatsAppMessage $message): WhatsAppDelivery
    {
        return new WhatsAppDelivery(
            status: MessageStatus::Siap,
            link: WhatsAppLink::make($message->to, $message->text),
        );
    }
}
