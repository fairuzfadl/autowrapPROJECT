<?php

namespace App\Listeners;

use App\Events\BookingFinished;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pesanan Selesai dan transaksinya sudah COMMIT: siapkan pesan WhatsApp "mobil selesai" (FR-09.1, SDD 3.8
 * notifyFinished "di luar transaksi"). R1-R2 menyimpan draf berstatus Siap untuk tombol "Kirim WhatsApp" di S6.
 *
 * Kegagalan di sini tidak boleh membuat perubahan tahap yang sudah tersimpan tampak gagal bagi Kasir:
 * galat dicatat di log (tanpa data pribadi) dan tombol S6 tetap dapat membuat catatannya sendiri
 * (NotificationService::markFinishedSent).
 *
 * Ditemukan otomatis oleh Laravel dari folder app/Listeners; jangan didaftarkan ulang dengan Event::listen.
 */
class PrepareFinishedMessage
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(BookingFinished $event): void
    {
        try {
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
