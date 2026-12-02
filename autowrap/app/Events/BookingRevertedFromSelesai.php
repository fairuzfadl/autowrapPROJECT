<?php

namespace App\Events;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Kasir memundurkan pesanan dari Selesai (FR-07.3). Dikirim SINKRON di DALAM transaksi
 * QueueService::rollbackStage, sehingga listener pengembalian stok (S4, FR-18.2) ikut
 * commit atau rollback bersama perubahan tahap.
 */
class BookingRevertedFromSelesai
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public User $actor,
        public string $reason,
    ) {}
}
