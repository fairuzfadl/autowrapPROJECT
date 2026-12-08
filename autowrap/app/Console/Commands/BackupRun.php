<?php

namespace App\Console\Commands;

use App\Exceptions\BackupFailed;
use App\Services\BackupService;
use App\Support\Backup\BackupFile;
use Illuminate\Console\Command;

/**
 * Cadangan manual (T-411): alur yang sama dengan BackupJob 02.00, tetapi dijalankan dari konsol dan hasilnya
 * ditampilkan. Kode keluar bukan nol bila gagal ATAU bila ada peringatan (mis. salinan offsite gagal), supaya
 * skrip atau pemantau dapat menangkapnya. Tidak mengirim email (operatornya sudah melihat hasilnya).
 */
class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Buat cadangan basis data sekarang: dimampatkan, dienkripsi, disimpan di server dan offsite, yang lama dirapikan';

    public function handle(BackupService $backups): int
    {
        $this->components->info('Membuat cadangan basis data ...');

        try {
            $result = $backups->run();
        } catch (BackupFailed $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Berkas', $result->file->name.' ('.$result->file->sizeLabel().')');
        $this->components->twoColumnDetail('Disk utama', $result->file->disk);
        $this->components->twoColumnDetail('Salinan offsite', $result->offsite === null ? 'tidak ada' : $result->offsite->disk.' ('.$result->offsite->sizeLabel().')');
        $this->components->twoColumnDetail('Isi', $result->verification->tables.' tabel, dump SQL '.BackupFile::humanSize($result->sqlBytes));
        $this->components->twoColumnDetail('Lama', number_format($result->durationMs / 1000, 1, ',', '.').' detik');
        $this->components->twoColumnDetail('Cadangan lama dibuang', (string) count($result->pruned));

        foreach ($result->warnings as $warning) {
            $this->components->warn($warning);
        }

        if ($result->hasWarnings()) {
            $this->components->warn('Cadangan dibuat, tetapi ada masalah yang perlu ditangani.');

            return self::FAILURE;
        }

        $this->components->info('Cadangan selesai dan sudah diperiksa ulang.');

        return self::SUCCESS;
    }
}
