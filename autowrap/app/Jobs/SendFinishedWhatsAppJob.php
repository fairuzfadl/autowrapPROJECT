<?php

namespace App\Jobs;

use App\Enums\Stage;
use App\Models\Booking;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Antrean pengiriman pesan WhatsApp otomatis saat mobil berstatus Selesai (R3, T-504, FR-09.2).
 *
 * Jadwal percobaan ulang singkat (backoff 10s, 20s) menjaga pengiriman selesai dalam <= 1 menit.
 * Idempoten: NotificationService::notifyFinished menolak pengiriman ganda bila sudah Terkirim.
 */
class SendFinishedWhatsAppJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 20];

    public function __construct(
        public readonly int $bookingId,
    ) {}

    public function handle(NotificationService $notifications): void
    {
        $booking = Booking::query()->find($this->bookingId);

        if ($booking === null || $booking->stage !== Stage::Selesai) {
            return;
        }

        $notifications->notifyFinished($booking);
    }
}
