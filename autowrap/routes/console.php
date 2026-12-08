<?php

use App\Jobs\ReminderJob;
use App\Support\TimeHelper;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tugas terjadwal (SDD 3.8, modul M9)
|--------------------------------------------------------------------------
|
| Dijalankan oleh cron server: `* * * * * php artisan schedule:run`. Waktu selalu Asia/Jakarta,
| bukan zona waktu server. BackupJob 02.00 menyusul di T-411.
|
*/

// Pengingat perawatan 09.00 (T-309, FR-16.1): siapkan pesan untuk pelanggan yang menyetujui pengingat.
Schedule::job(new ReminderJob)
    ->name('pengingat-harian')
    ->dailyAt('09:00')
    ->timezone(TimeHelper::TIMEZONE)
    ->withoutOverlapping();
