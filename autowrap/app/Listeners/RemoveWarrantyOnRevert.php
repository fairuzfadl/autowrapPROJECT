<?php

namespace App\Listeners;

use App\Events\BookingRevertedFromSelesai;
use App\Services\WarrantyService;

/**
 * Kasir memundurkan pesanan dari Selesai: cabut garansi dan pengingat yang dibuat saat Selesai, karena
 * masa garansi baru mulai ketika pekerjaan benar-benar selesai. Selesai berikutnya membuat yang baru.
 * Garansi yang sudah punya keluhan dipertahankan (lihat WarrantyService::removeForBooking).
 *
 * SINKRON di DALAM transaksi QueueService::rollbackStage (ikut commit atau rollback bersama perubahan tahap).
 * Ditemukan otomatis oleh Laravel dari folder app/Listeners; jangan didaftarkan ulang dengan Event::listen.
 */
class RemoveWarrantyOnRevert
{
    public function __construct(private readonly WarrantyService $warranties) {}

    public function handle(BookingRevertedFromSelesai $event): void
    {
        $this->warranties->removeForBooking($event->booking);
    }
}
