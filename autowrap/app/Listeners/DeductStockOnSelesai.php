<?php

namespace App\Listeners;

use App\Events\BookingMarkedSelesai;
use App\Services\InventoryService;

/**
 * Pesanan masuk Selesai: kurangi stok bahan sesuai takaran layanan (FR-18.2, SDD 3.8 advanceStage).
 *
 * SINKRON dan di DALAM transaksi QueueService::advanceStage: jangan menambahkan ShouldQueue atau
 * ShouldHandleEventsAfterCommit. Pengurangan stok ikut commit atau ikut rollback bersama perubahan tahap.
 * Idempoten (InventoryService::deductStock), jadi Selesai berulang tidak menggandakan pengurangan.
 * Stok yang tidak cukup tidak memblokir Selesai (saldo boleh minus dan tercatat di log).
 *
 * Laravel menemukan listener ini otomatis dari tipe parameter handle() (folder app/Listeners);
 * jangan mendaftarkannya lagi dengan Event::listen agar tidak berjalan dua kali.
 */
class DeductStockOnSelesai
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function handle(BookingMarkedSelesai $event): void
    {
        $this->inventory->deductStock($event->booking, $event->actor);
    }
}
