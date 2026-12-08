<?php

namespace App\Console\Commands;

use App\Exceptions\BackupFailed;
use App\Services\BackupService;
use Illuminate\Console\Command;

/**
 * Daftar cadangan pada disk utama dan disk offsite (T-411), terbaru lebih dulu.
 */
class BackupList extends Command
{
    protected $signature = 'backup:list';

    protected $description = 'Tampilkan daftar cadangan basis data di server dan di disk offsite';

    public function handle(BackupService $backups): int
    {
        $disks = array_values(array_unique(array_filter([$backups->primaryDiskName(), $backups->offsiteDiskName()])));
        $rows = [];
        $failed = false;

        foreach ($disks as $disk) {
            try {
                foreach ($backups->files($disk) as $file) {
                    $rows[] = [$file->disk, $file->name, $file->createdAt->format('d-m-Y H:i:s'), $file->sizeLabel()];
                }
            } catch (BackupFailed $e) {
                $failed = true;
                $this->components->error($e->getMessage());
            }
        }

        if ($rows === []) {
            $this->components->warn('Belum ada cadangan. Buat yang pertama dengan "php artisan backup:run".');

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        $this->table(['Disk', 'Berkas', 'Dibuat (WIB)', 'Ukuran'], $rows);

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
