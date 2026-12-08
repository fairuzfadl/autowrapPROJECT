<?php

namespace App\Listeners;

use App\Events\BookingMarkedSelesai;
use App\Services\WarrantyService;

/**
 * Pesanan masuk Selesai: buat garansi dan pengingat perawatan (FR-15, FR-16, SDD 3.8 advanceStage).
 *
 * SINKRON dan di DALAM transaksi QueueService::advanceStage: jangan menambahkan ShouldQueue atau
 * ShouldHandleEventsAfterCommit. Bila gagal, perubahan tahap ikut di-rollback. Idempoten
 * (WarrantyService::createForBooking), jadi Selesai berulang tidak menggandakan garansi.
 *
 * Laravel menemukan listener ini otomatis dari tipe parameter handle() (folder app/Listeners);
 * jangan mendaftarkannya lagi dengan Event::listen agar tidak berjalan dua kali.
 */
class CreateWarrantyOnSelesai
{
    public function __construct(private readonly WarrantyService $warranties) {}

    public function handle(BookingMarkedSelesai $event): void
    {
        $this->warranties->createForBooking($event->booking);
    }
}
