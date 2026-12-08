<?php

namespace App\Jobs;

use App\Services\Backup\BackupAlerter;
use App\Services\BackupService;
use App\Support\Backup\BackupFile;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tugas terjadwal 02.00 Asia/Jakarta (routes/console.php, SDD 3.8 "BackupJob 02:00", NFR-05): cadangan basis data
 * harian yang dimampatkan, dienkripsi, disimpan di server dan disalin offsite, lalu cadangan lama dirapikan
 * (BackupService::run()).
 *
 *  - Berhasil: dicatat di log (info).
 *  - Berhasil sebagian (salinan offsite atau pembersihan gagal): dicatat (warning) dan Pemilik diberi email.
 *  - Gagal: dicatat (error), Pemilik diberi email, lalu galat dilempar ulang agar penjadwal ikut melaporkannya.
 *
 * Seperti ReminderJob, sengaja TIDAK memakai ShouldQueue: server produksi hanya menjalankan cron `schedule:run`
 * tanpa pekerja antrean (T-412), dan antrean database akan menjalankan ulang tugas panjang setelah `retry_after`.
 */
class BackupJob
{
    use Dispatchable;

    public function handle(BackupService $backups, BackupAlerter $alerter): void
    {
        try {
            $result = $backups->run();
        } catch (Throwable $e) {
            Log::error('Cadangan harian GAGAL: '.$e->getMessage(), ['exception' => $e]);

            $alerter->failed($e->getMessage(), $this->lastGood($backups));

            throw $e;
        }

        if ($result->hasWarnings()) {
            Log::warning('Cadangan harian selesai dengan peringatan: '.implode(' | ', $result->warnings), $result->toArray());

            $alerter->incomplete($result);

            return;
        }

        Log::info('Cadangan harian selesai: '.$result->file->name.' ('.$result->file->sizeLabel().', '.$result->verification->tables.' tabel).', $result->toArray());
    }

    /**
     * Cadangan terakhir yang masih ada, untuk isi email. Disk yang sedang bermasalah tidak boleh menggagalkan peringatannya.
     */
    private function lastGood(BackupService $backups): ?BackupFile
    {
        try {
            return $backups->latest();
        } catch (Throwable) {
            return null;
        }
    }
}
