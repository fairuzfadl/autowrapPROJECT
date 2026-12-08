<?php

namespace App\Http\Presenters;

use App\Enums\Role;
use App\Services\ReminderService;

/**
 * Angka lencana menu staf yang dihitung dari data, di luar prop `badge` (stok menipis) milik layout.
 */
final class StaffNav
{
    /**
     * Pengingat perawatan yang siap dikirim hari ini (lencana "Pengingat"). Hanya Kasir yang memiliki S15,
     * jadi peran lain tidak menjalankan query.
     */
    public static function reminderCount(string $role): int
    {
        return $role === Role::Kasir->value ? app(ReminderService::class)->countDue() : 0;
    }
}
