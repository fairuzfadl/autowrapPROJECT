<?php

namespace App\Listeners;

use App\Events\BookingFinished;
use App\Jobs\SendFinishedWhatsAppJob;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pesanan Selesai dan transaksinya sudah COMMIT: siapkan atau kirim pesan WhatsApp "mobil selesai"
 * (FR-09.1, FR-09.2, SDD 3.8 notifyFinished "di luar transaksi").
 *
 *  - R1-R2 (WA_MODE=manual): menyimpan draf berstatus Siap untuk tombol "Kirim WhatsApp" di S6.
 *  - R3 (WA_MODE=api): memasukkan SendFinishedWhatsAppJob ke antrean agar dikirim otomatis <= 1 menit.
 *
 * Kegagalan di sini tidak boleh membuat perubahan tahap yang sudah tersimpan tampak gagal bagi Kasir.
 */
class PrepareFinishedMessage
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(BookingFinished $event): void
    {
        try {
            if (config('whatsapp.mode') === 'api') {
                SendFinishedWhatsAppJob::dispatch($event->booking->id);

                return;
            }

            $this->notifications->notifyFinished($event->booking);
        } catch (Throwable $e) {
            Log::error('notification.finished_failed', [
                'booking_id' => $event->booking->id,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
