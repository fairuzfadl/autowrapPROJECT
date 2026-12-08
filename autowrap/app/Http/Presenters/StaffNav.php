<?php

namespace App\Http\Presenters;

use App\Enums\Role;
use App\Services\InventoryService;
use App\Services\ReminderService;

/**
 * Angka lencana menu staf yang dihitung dari data. Prop `badge` layout (stok menipis) menimpa hitungan ini bila diisi.
 */
final class StaffNav
{
    /**
     * Bahan di bawah batas minimum (lencana "Stok" Pemilik dan "Stok menipis" Kasir). Teknisi tidak punya menu stok,
     * jadi tidak menjalankan query. Satu COUNT per halaman.
     */
    public static function lowStockCount(string $role): int
    {
        return in_array($role, [Role::Kasir->value, Role::Pemilik->value], true)
            ? app(InventoryService::class)->lowStockCount()
            : 0;
    }

    /**
     * Pengingat perawatan yang siap dikirim hari ini (lencana "Pengingat"). Hanya Kasir yang memiliki S15,
     * jadi peran lain tidak menjalankan query.
     */
    public static function reminderCount(string $role): int
    {
        return $role === Role::Kasir->value ? app(ReminderService::class)->countDue() : 0;
    }
}
