<?php

namespace App\Console\Commands;

use App\Exceptions\BackupFailed;
use App\Services\BackupService;
use App\Support\Backup\BackupFile;
use Illuminate\Console\Command;

/**
 * Periksa bahwa cadangan benar-benar dapat dibuka (T-411): kunci cocok, tidak rusak atau terpotong, gzip utuh,
 * dump SQL lengkap. Cadangan yang tidak pernah diperiksa baru ketahuan rusak saat dibutuhkan, jadi jalankan
 * `backup:verify --all` berkala. Kode keluar bukan nol bila ada yang gagal.
 */
class BackupVerify extends Command
{
    protected $signature = 'backup:verify
        {file? : Nama berkas cadangan (kosong = yang terbaru)}
        {--offsite : Periksa salinan di disk offsite}
        {--all : Periksa semua cadangan pada disk, bukan satu}';

    protected $description = 'Periksa cadangan basis data: dapat didekripsi, tidak rusak, dan dump SQL utuh';

    public function handle(BackupService $backups): int
    {
        $disk = $this->option('offsite') ? $backups->offsiteDiskName() : $backups->primaryDiskName();

        if ($disk === null) {
            $this->components->error('Disk offsite tidak diatur (BACKUP_OFFSITE_DISK kosong).');

            return self::FAILURE;
        }

        try {
            $files = $this->option('all')
                ? $backups->files($disk)
                : collect([$backups->find($this->argument('file'), $disk)]);

            if ($files->isEmpty()) {
                $this->components->warn('Belum ada cadangan pada disk "'.$disk.'".');

                return self::FAILURE;
            }

            $allOk = true;

            foreach ($files as $file) {
                $result = $backups->verify($file);

                if ($result->ok) {
                    $this->components->twoColumnDetail($file->name, '<fg=green>OK</> '.$result->tables.' tabel, '.BackupFile::humanSize($result->sqlBytes).' SQL');

                    continue;
                }

                $allOk = false;
                $this->components->twoColumnDetail($file->name, '<fg=red>GAGAL</>');
                $this->components->error((string) $result->problem);
            }
        } catch (BackupFailed $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        return $allOk ? self::SUCCESS : self::FAILURE;
    }
}
