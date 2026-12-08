<?php

namespace App\Console\Commands;

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;
use App\Services\Backup\MysqldumpDumper;
use App\Services\BackupService;
use App\Support\IndonesianDate;
use Illuminate\Console\Command;

/**
 * Pulihkan cadangan ke basis data (T-411). Cadangan diperiksa utuh dulu; dump yang rusak tidak pernah dimuat.
 *
 * TANPA --database, tujuannya adalah basis data aplikasi yang sedang dipakai: seluruh tabelnya DITIMPA dengan
 * keadaan saat cadangan dibuat, jadi selalu meminta konfirmasi (atau --force untuk skrip). Untuk sekadar
 * memeriksa isi cadangan, pulihkan ke basis data lain: `backup:restore --database=autowrap_pulih`.
 */
class BackupRestore extends Command
{
    protected $signature = 'backup:restore
        {file? : Nama berkas cadangan (kosong = yang terbaru)}
        {--database= : Basis data tujuan (kosong = basis data aplikasi saat ini, DATANYA DITIMPA)}
        {--offsite : Ambil cadangan dari disk offsite}
        {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Pulihkan cadangan basis data (diperiksa utuh dulu, minta konfirmasi sebelum menimpa data)';

    public function handle(BackupService $backups, DatabaseDumper $dumper): int
    {
        $disk = $this->option('offsite') ? $backups->offsiteDiskName() : $backups->primaryDiskName();

        if ($disk === null) {
            $this->components->error('Disk offsite tidak diatur (BACKUP_OFFSITE_DISK kosong).');

            return self::FAILURE;
        }

        $live = $dumper->database();
        $target = trim((string) $this->option('database')) ?: $live;
        $overwritesLive = $target === $live;

        if (! MysqldumpDumper::isValidDatabaseName($target)) {
            $this->components->error(BackupFailed::invalidDatabaseName($target)->getMessage());

            return self::FAILURE;
        }

        try {
            $file = $backups->find($this->argument('file'), $disk);

            $this->components->twoColumnDetail('Cadangan', $file->name.' ('.IndonesianDate::date($file->createdAt).' '.$file->createdAt->format('H.i').', '.$file->sizeLabel().')');
            $this->components->twoColumnDetail('Basis data tujuan', $target.($overwritesLive ? ' (basis data aplikasi saat ini)' : ''));

            if ($overwritesLive) {
                $this->components->warn('Seluruh tabel pada basis data aplikasi akan DITIMPA dengan keadaan saat cadangan dibuat. Data sesudahnya hilang.');
            }

            if (! $this->option('force') && ! $this->confirm('Lanjutkan pemulihan?', false)) {
                $this->components->warn('Dibatalkan. Tidak ada yang diubah.');

                return self::FAILURE;
            }

            $result = $backups->restore($file, $target, create: ! $overwritesLive);
        } catch (BackupFailed $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Dipulihkan: '.$result->tables.' tabel ke basis data "'.$target.'".');

        return self::SUCCESS;
    }
}
