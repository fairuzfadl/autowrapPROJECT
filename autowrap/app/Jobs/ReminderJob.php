<?php

namespace App\Jobs;

use App\Services\ReminderService;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * Tugas terjadwal 09.00 Asia/Jakarta (routes/console.php, SDD 3.8 "ReminderJob 09:00"): menyiapkan pesan
 * untuk pengingat perawatan yang jatuh tempo, hanya untuk pelanggan yang menyetujui (FR-16.1, TC-12).
 *
 * R1-R2: menyimpan draf berstatus Siap; Kasir mengirimnya dari S15 (ReminderService::markSent).
 * R3 (T-504): ReminderService/NotificationService mengirim otomatis lewat gateway.
 *
 * Sengaja TIDAK memakai ShouldQueue: pekerjaannya ringan dan server produksi hanya menjalankan cron
 * `schedule:run` tanpa pekerja antrean (T-412), sehingga tugas berjalan langsung di dalam penjadwal.
 */
class ReminderJob
{
    use Dispatchable;

    public function handle(ReminderService $reminders): void
    {
        $reminders->prepareDueReminders();
    }
}
