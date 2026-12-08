<?php

namespace App\Services;

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;
use App\Support\Backup\BackupCipher;
use App\Support\Backup\BackupFile;
use App\Support\Backup\BackupResult;
use App\Support\Backup\BackupVerification;
use App\Support\Backup\BackupWorkspace;
use App\Support\Backup\DumpScanner;
use App\Support\Backup\Gzip;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Cadangan basis data harian (T-411, NFR-05, SDD 3.10.11 "BackupJob"; tertulis di pseudo-kode sebagai
 * `mysqldump --single-transaction` -> compress -> encrypt -> copyToOffsiteStorage -> deleteBackupsOlderThan(14 hari)`).
 *
 * Alur run():
 *   1. kunci enkripsi diperiksa lebih dulu (kosong/salah bentuk: gagal sebelum ada pekerjaan),
 *   2. dump SQL ditulis ke folder kerja sementara, dimampatkan (gzip), lalu dienkripsi (AES-256-GCM,
 *      BackupCipher); dump teks biasa dihapus begitu terenkripsi,
 *   3. berkas terenkripsi ditulis ke disk utama (menumpang nama ".part" lalu dipindah agar tidak ada berkas
 *      setengah jadi bernama cadangan) dan DIPERIKSA ULANG dari disk itu: dekripsi, gunzip, baris penutup mysqldump,
 *      minimal satu tabel. Cadangan yang gagal diperiksa dibuang dan run() gagal,
 *   4. salinan ke disk offsite dengan pemeriksaan yang sama. Kegagalan tahap ini TIDAK membatalkan cadangan
 *      (cadangan utama sudah aman) melainkan menjadi peringatan di BackupResult agar Pemilik diberi tahu,
 *   5. cadangan kedaluwarsa dibuang dari tiap disk, hanya SETELAH cadangan baru terbukti utuh.
 *
 * Retensi (config backup.retention_days / min_keep): yang disimpan adalah N hari kalender terakhir (hari ini
 * termasuk), dan `min_keep` cadangan terbaru tidak pernah dibuang berapa pun umurnya. Berkas yang namanya bukan nama
 * cadangan tidak pernah disentuh.
 */
class BackupService
{
    /** Nama kunci-cache yang menjaga satu cadangan pada satu waktu; kedaluwarsa sendiri bila proses mati. */
    public const LOCK_KEY = 'backup-run';

    public const LOCK_SECONDS = 7200;

    public function __construct(
        private readonly DatabaseDumper $dumper,
        private readonly FilesystemFactory $storage,
    ) {}

    /**
     * Buat, simpan, salin, periksa, dan rapikan satu cadangan baru.
     *
     * @throws BackupFailed kunci belum diisi, mysqldump gagal, disk utama tidak dapat ditulis, atau cadangan
     *                      yang baru ditulis gagal diperiksa
     */
    public function run(): BackupResult
    {
        $startedAt = CarbonImmutable::now(TimeHelper::TIMEZONE);
        $clock = hrtime(true);

        $cipher = BackupCipher::fromConfig();
        $primaryName = $this->primaryDiskName();
        $offsiteName = $this->offsiteDiskName();
        $primary = $this->disk($primaryName);

        // Satu cadangan pada satu waktu: perintah manual yang berbarengan dengan jadwal 02.00 akan menolak, bukan
        // menimpa berkas ".part" yang sedang ditulis atau membebani basis data dua kali.
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw BackupFailed::alreadyRunning();
        }

        $workspace = null;

        try {
            $temp = $this->tempDirectory();
            BackupWorkspace::purgeStale($temp);
            $workspace = BackupWorkspace::create($temp);

            $warnings = [];
            $offsite = null;

            if ($offsiteName !== null && $offsiteName === $primaryName) {
                $warnings[] = "Disk offsite sama dengan disk utama (\"{$primaryName}\"): tidak ada salinan terpisah. "
                    .'Atur BACKUP_OFFSITE_DISK ke disk lain.';
            } elseif ($offsiteName !== null) {
                try {
                    $offsite = $this->disk($offsiteName);
                } catch (Throwable $e) {
                    $warnings[] = "Disk offsite \"{$offsiteName}\" tidak dapat dipakai: {$e->getMessage()}";
                }
            }

            $sql = $workspace->path('dump.sql');
            $this->dumper->dump($sql);

            $gz = $workspace->path('dump.sql.gz');
            Gzip::compress($sql, $gz);
            @unlink($sql);

            $encrypted = $workspace->path('backup.enc');
            $cipher->encryptFile($gz, $encrypted);
            @unlink($gz);

            $this->removePartials($primary);

            $name = $this->nextName($startedAt, $primary);
            $file = $this->store($primaryName, $primary, $name, $encrypted);

            $verification = $this->inspect($file, $cipher, $workspace);

            if (! $verification->ok) {
                $this->discard($primary, $file);

                throw BackupFailed::verificationFailed((string) $verification->problem);
            }

            $offsiteFile = $offsite === null
                ? null
                : $this->copyOffsite((string) $offsiteName, $offsite, $name, $encrypted, $cipher, $workspace, $warnings);

            $pruned = [];
            $this->pruneInto($primaryName, $startedAt, $pruned, $warnings);

            if ($offsiteFile !== null) {
                $this->pruneInto((string) $offsiteName, $startedAt, $pruned, $warnings);
            }

            return new BackupResult(
                file: $file,
                offsite: $offsiteFile,
                verification: $verification,
                sqlBytes: $verification->sqlBytes,
                durationMs: (int) round((hrtime(true) - $clock) / 1_000_000),
                pruned: $pruned,
                warnings: $warnings,
                startedAt: $startedAt,
            );
        } finally {
            $workspace?->dispose();
            $lock->release();
        }
    }

    /**
     * Cadangan pada sebuah disk, terbaru lebih dulu. Hanya berkas bernama cadangan; folder yang belum ada
     * berarti daftar kosong.
     *
     * @return Collection<int, BackupFile>
     *
     * @throws BackupFailed disk tidak dapat dibaca
     */
    public function files(?string $diskName = null): Collection
    {
        $diskName ??= $this->primaryDiskName();
        $disk = $this->disk($diskName);

        try {
            $paths = $disk->files($this->directory());

            return collect($paths)
                ->map(fn (string $path): ?BackupFile => BackupFile::fromPath($diskName, $path, (int) $disk->size($path)))
                ->filter()
                ->sort(fn (BackupFile $a, BackupFile $b): int => [$b->createdAt->getTimestamp(), $b->sequence] <=> [$a->createdAt->getTimestamp(), $a->sequence])
                ->values();
        } catch (Throwable $e) {
            throw BackupFailed::storageFailed($diskName, $e->getMessage(), $e);
        }
    }

    /**
     * Cadangan terbaru pada disk, atau null bila belum ada.
     */
    public function latest(?string $diskName = null): ?BackupFile
    {
        return $this->files($diskName)->first();
    }

    /**
     * Cari cadangan menurut nama (boleh disertai folder) pada disk; null/kosong berarti yang terbaru.
     *
     * @throws BackupFailed tidak ditemukan, atau belum ada cadangan sama sekali
     */
    public function find(?string $name = null, ?string $diskName = null): BackupFile
    {
        $files = $this->files($diskName);
        $name = $name === null || trim($name) === '' ? null : basename(str_replace('\\', '/', trim($name)));

        if ($name === null) {
            return $files->first() ?? throw BackupFailed::noBackups();
        }

        return $files->firstWhere('name', $name) ?? throw BackupFailed::fileNotFound($name);
    }

    /**
     * Periksa utuh satu cadangan: kunci cocok, tidak rusak/terpotong/diubah, gzip utuh, dump SQL lengkap.
     * Masalah isi dilaporkan sebagai hasil gagal (bukan pengecualian) agar daftar cadangan dapat diperiksa semua.
     *
     * @throws BackupFailed kunci enkripsi belum diisi atau salah bentuk
     */
    public function verify(BackupFile $file): BackupVerification
    {
        $cipher = BackupCipher::fromConfig();
        $workspace = BackupWorkspace::create($this->tempDirectory());

        try {
            return $this->inspect($file, $cipher, $workspace);
        } finally {
            $workspace->dispose();
        }
    }

    /**
     * Pulihkan cadangan ke basis data $database lewat mysql. Diperiksa utuh DULU; dump yang rusak tidak pernah
     * disentuhkan ke basis data. Tabel bernama sama ditimpa. Pemanggil (perintah backup:restore) bertanggung
     * jawab meminta konfirmasi bila $database adalah basis data yang sedang dipakai aplikasi.
     *
     * @throws BackupFailed kunci salah, cadangan tidak utuh, atau mysql gagal
     */
    public function restore(BackupFile $file, string $database, bool $create = false): BackupVerification
    {
        $cipher = BackupCipher::fromConfig();
        $workspace = BackupWorkspace::create($this->tempDirectory());

        try {
            $sql = $workspace->path('restore.sql');
            $verification = $this->inspect($file, $cipher, $workspace, $sql);

            if (! $verification->ok) {
                throw BackupFailed::unusable((string) $verification->problem);
            }

            $this->dumper->restore($sql, $database, $create);

            return $verification;
        } finally {
            $workspace->dispose();
        }
    }

    /**
     * Buang cadangan kedaluwarsa dari sebuah disk (lihat aturan retensi di atas).
     *
     * @return list<BackupFile> berkas yang dibuang
     *
     * @throws BackupFailed
     */
    public function prune(?string $diskName = null, ?CarbonImmutable $now = null): array
    {
        $diskName ??= $this->primaryDiskName();
        $now ??= CarbonImmutable::now(TimeHelper::TIMEZONE);

        $keepNewest = max(1, (int) config('backup.min_keep', 3));
        $days = max(1, (int) config('backup.retention_days', 14));
        $oldestKept = $now->setTimezone(TimeHelper::TIMEZONE)->startOfDay()->subDays($days - 1);

        $disk = $this->disk($diskName);
        $removed = [];

        foreach ($this->files($diskName)->slice($keepNewest) as $file) {
            if ($file->createdAt->lessThan($oldestKept)) {
                try {
                    $disk->delete($file->path);
                } catch (Throwable $e) {
                    throw BackupFailed::storageFailed($diskName, "{$file->name} tidak dapat dihapus: ".$e->getMessage(), $e);
                }

                $removed[] = $file;
            }
        }

        return $removed;
    }

    public function primaryDiskName(): string
    {
        return (string) config('backup.disk', 'backups');
    }

    /**
     * Nama disk offsite, atau null bila dimatikan lewat konfigurasi (BACKUP_OFFSITE_DISK dikosongkan).
     */
    public function offsiteDiskName(): ?string
    {
        $name = trim((string) config('backup.offsite_disk', ''));

        return $name === '' ? null : $name;
    }

    // -- internal -------------------------------------------------------------------------------------------

    /**
     * Salin ke disk offsite dan periksa. Tidak pernah melempar: masalah menjadi peringatan.
     *
     * @param  list<string>  $warnings
     */
    private function copyOffsite(string $diskName, Filesystem $disk, string $name, string $encrypted, BackupCipher $cipher, BackupWorkspace $workspace, array &$warnings): ?BackupFile
    {
        $file = null;

        try {
            $this->removePartials($disk);
            $file = $this->store($diskName, $disk, $name, $encrypted);

            $check = $this->inspect($file, $cipher, $workspace);

            if ($check->ok) {
                return $file;
            }

            $warnings[] = "Salinan offsite pada disk \"{$diskName}\" gagal diperiksa dan dibuang: {$check->problem}";
        } catch (Throwable $e) {
            $warnings[] = "Salinan offsite ke disk \"{$diskName}\" GAGAL: {$e->getMessage()} Cadangan hanya ada di server ini sampai masalah diperbaiki.";
        }

        if ($file !== null) {
            $this->discard($disk, $file);
        }

        return null;
    }

    /**
     * Tulis $localFile ke $disk sebagai $name: ke nama sementara ".part" dulu lalu dipindah, dan ukuran akhir
     * dibandingkan, supaya tidak pernah ada berkas bernama cadangan yang setengah tertulis.
     */
    private function store(string $diskName, Filesystem $disk, string $name, string $localFile): BackupFile
    {
        $path = $this->path($name);
        $part = $path.'.part';
        $expected = (int) filesize($localFile);

        $stream = fopen($localFile, 'rb');

        if ($stream === false) {
            throw BackupFailed::storageFailed($diskName, 'berkas terenkripsi sementara tidak dapat dibaca.');
        }

        try {
            if ($disk->writeStream($part, $stream) === false) {
                throw BackupFailed::storageFailed($diskName, 'penulisan ditolak (disk penuh atau tidak ada izin tulis?).');
            }

            if ((int) $disk->size($part) !== $expected) {
                throw BackupFailed::storageFailed($diskName, 'ukuran berkas setelah ditulis tidak sama dengan aslinya.');
            }

            if ($disk->move($part, $path) === false) {
                throw BackupFailed::storageFailed($diskName, 'berkas tidak dapat dipindah ke nama akhirnya.');
            }
        } catch (BackupFailed $e) {
            $this->forget($disk, $part);

            throw $e;
        } catch (Throwable $e) {
            $this->forget($disk, $part);

            throw BackupFailed::storageFailed($diskName, $e->getMessage(), $e);
        } finally {
            fclose($stream);
        }

        $file = BackupFile::fromPath($diskName, $path, $expected);

        if ($file === null) {
            throw BackupFailed::storageFailed($diskName, "nama {$name} bukan nama cadangan yang sah.");
        }

        return $file;
    }

    /**
     * Dekripsi + gunzip + pindai dump satu cadangan. Bila $sqlTarget diberikan, dump teks biasa juga ditulis ke
     * sana (untuk dipulihkan). Tidak melempar untuk masalah isi: dikembalikan sebagai hasil gagal, dan
     * $sqlTarget dihapus agar tidak menyisakan dump sebagian.
     */
    private function inspect(BackupFile $file, BackupCipher $cipher, BackupWorkspace $workspace, ?string $sqlTarget = null): BackupVerification
    {
        $gz = $workspace->path('inspect-'.bin2hex(random_bytes(4)).'.gz');
        $sqlOut = null;

        try {
            $in = $this->disk($file->disk)->readStream($file->path);

            if (! is_resource($in)) {
                return BackupVerification::failed("Cadangan {$file->name} tidak dapat dibaca dari disk \"{$file->disk}\".", $file->size);
            }

            $out = fopen($gz, 'wb');

            if ($out === false) {
                fclose($in);

                throw BackupFailed::writeFailed('berkas sementara pemeriksaan');
            }

            try {
                $cipher->decrypt($in, $out);
            } finally {
                fclose($in);
                fclose($out);
            }

            $scanner = new DumpScanner;

            if ($sqlTarget !== null) {
                $sqlOut = fopen($sqlTarget, 'wb');

                if ($sqlOut === false) {
                    throw BackupFailed::writeFailed('berkas SQL sementara');
                }
            }

            Gzip::expand($gz, function (string $chunk) use ($scanner, $sqlOut): void {
                $scanner->feed($chunk);

                if ($sqlOut !== null && fwrite($sqlOut, $chunk) !== strlen($chunk)) {
                    throw BackupFailed::writeFailed('berkas SQL sementara');
                }
            });

            $scanner->finish();

            if ($sqlOut !== null) {
                fclose($sqlOut);
                $sqlOut = null;
            }

            if (! $scanner->completed()) {
                throw BackupFailed::incompleteDump();
            }

            if ($scanner->tables() === 0) {
                throw BackupFailed::corrupt('dump SQL tidak memuat satu pun tabel.');
            }

            return BackupVerification::passed($scanner->tables(), $scanner->bytes(), $file->size);
        } catch (BackupFailed $e) {
            if (is_resource($sqlOut)) {
                fclose($sqlOut);
            }

            if ($sqlTarget !== null && is_file($sqlTarget)) {
                @unlink($sqlTarget);
            }

            return BackupVerification::failed($e->getMessage(), $file->size);
        } catch (Throwable $e) {
            if (is_resource($sqlOut)) {
                fclose($sqlOut);
            }

            if ($sqlTarget !== null && is_file($sqlTarget)) {
                @unlink($sqlTarget);
            }

            return BackupVerification::failed("Cadangan {$file->name} tidak dapat diperiksa: ".$e->getMessage(), $file->size);
        } finally {
            if (is_file($gz)) {
                @unlink($gz);
            }
        }
    }

    /**
     * @param  list<string>  $pruned
     * @param  list<string>  $warnings
     */
    private function pruneInto(string $diskName, CarbonImmutable $now, array &$pruned, array &$warnings): void
    {
        try {
            foreach ($this->prune($diskName, $now) as $removed) {
                $pruned[] = $removed->disk.':'.$removed->name;
            }
        } catch (Throwable $e) {
            $warnings[] = "Pembersihan cadangan lama pada disk \"{$diskName}\" gagal: {$e->getMessage()}";
        }
    }

    /**
     * Nama berkas yang belum dipakai pada disk utama (urutan -2, -3, ... bila ada dua cadangan sedetik).
     */
    private function nextName(CarbonImmutable $at, Filesystem $primary): string
    {
        for ($sequence = 1; $sequence <= 9999; $sequence++) {
            $name = BackupFile::makeName($at, $sequence);

            if (! $primary->exists($this->path($name))) {
                return $name;
            }
        }

        throw BackupFailed::storageFailed($this->primaryDiskName(), 'terlalu banyak cadangan dengan waktu yang sama.');
    }

    private function discard(Filesystem $disk, BackupFile $file): void
    {
        $this->forget($disk, $file->path);
    }

    private function forget(Filesystem $disk, string $path): void
    {
        try {
            $disk->delete($path);
        } catch (Throwable) {
            // Pembersihan sebisanya: galat aslinya yang penting dilaporkan.
        }
    }

    /**
     * Buang sisa penulisan yang terputus ("*.part") sebelum menulis cadangan baru.
     */
    private function removePartials(Filesystem $disk): void
    {
        try {
            foreach ($disk->files($this->directory()) as $path) {
                if (str_starts_with(basename($path), BackupFile::PREFIX) && str_ends_with($path, '.part')) {
                    $disk->delete($path);
                }
            }
        } catch (Throwable) {
            // Hanya kerapian; kegagalan sesungguhnya akan muncul saat menulis.
        }
    }

    private function disk(string $name): Filesystem
    {
        return $this->storage->disk($name);
    }

    private function directory(): string
    {
        return trim((string) config('backup.directory', 'database'), '/\\');
    }

    private function path(string $name): string
    {
        $directory = $this->directory();

        return $directory === '' ? $name : $directory.'/'.$name;
    }

    private function tempDirectory(): string
    {
        return (string) config('backup.temp_directory');
    }
}
