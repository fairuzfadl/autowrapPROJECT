<?php

namespace App\Listeners;

use App\Events\BookingRevertedFromSelesai;
use App\Services\InventoryService;

/**
 * Kasir memundurkan pesanan dari Selesai: kembalikan stok bahan yang dikurangi saat Selesai (FR-18.2). Inilah
 * yang membuat janji dialog mundur di layar "Stok bahan untuk pesanan ini akan dikembalikan." benar.
 *
 * SINKRON di DALAM transaksi QueueService::rollbackStage (ikut commit atau rollback bersama perubahan tahap).
 * Idempoten (InventoryService::restoreStock): tanpa pengurangan aktif tidak melakukan apa pun, jadi mundur
 * berulang (Selesai, mundur, Selesai, mundur) tidak pernah menggandakan pengembalian.
 *
 * Ditemukan otomatis oleh Laravel dari folder app/Listeners; jangan didaftarkan ulang dengan Event::listen.
 */
class RestoreStockOnRevert
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function handle(BookingRevertedFromSelesai $event): void
    {
        $this->inventory->restoreStock($event->booking, $event->actor, $event->reason);
    }
}
