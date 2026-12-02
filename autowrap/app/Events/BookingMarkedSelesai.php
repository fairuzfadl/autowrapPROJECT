<?php

namespace App\Events;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Pesanan baru saja masuk tahap Selesai. Dikirim SINKRON di DALAM transaksi
 * QueueService::advanceStage, sehingga listener (pengurangan stok S4, pembuatan garansi
 * dan pengingat S3) ikut commit atau ikut rollback bersama perubahan tahap.
 *
 * Jangan menandai event atau listener-nya ShouldQueue / ShouldHandleEventsAfterCommit.
 * Pekerjaan di luar transaksi (WhatsApp) memakai BookingFinished.
 */
class BookingMarkedSelesai
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public User $actor,
    ) {}
}
