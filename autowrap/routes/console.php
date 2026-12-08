<?php

use App\Jobs\BackupJob;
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
| bukan zona waktu server.
|
*/

// Pengingat perawatan 09.00 (T-309, FR-16.1): siapkan pesan untuk pelanggan yang menyetujui pengingat.
Schedule::job(new ReminderJob)
    ->name('pengingat-harian')
    ->dailyAt('09:00')
    ->timezone(TimeHelper::TIMEZONE)
    ->withoutOverlapping();

// Cadangan basis data 02.00 (T-411, NFR-05): mysqldump, gzip, enkripsi, simpan di server + salinan offsite, rapikan
// yang lama, email Pemilik bila gagal. Jam dan penonaktifan lewat config/backup.php (BACKUP_TIME, BACKUP_ENABLED).
// Kunci withoutOverlapping kedaluwarsa dalam 120 menit agar proses yang mati tidak memblokir cadangan berikutnya.
if (config('backup.enabled')) {
    Schedule::job(new BackupJob)
        ->name('cadangan-harian')
        ->dailyAt((string) config('backup.time'))
        ->timezone(TimeHelper::TIMEZONE)
        ->withoutOverlapping(120);
}
