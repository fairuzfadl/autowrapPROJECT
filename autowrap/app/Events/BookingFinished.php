<?php

namespace App\Events;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Pesanan Selesai dan transaksinya sudah COMMIT. Laravel menunda event ini sampai commit
 * (ShouldDispatchAfterCommit); bila transaksi di-rollback, event tidak pernah terkirim.
 * Dipakai S3 untuk menyiapkan atau mengirim pesan WhatsApp (SDD 3.8 notifyFinished,
 * "di luar transaksi").
 */
class BookingFinished implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Booking $booking,
        public User $actor,
    ) {}
}
