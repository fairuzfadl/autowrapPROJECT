<?php

namespace App\Support\Backup;

use App\Exceptions\BackupFailed;

/**
 * Folder kerja sementara satu proses cadangan/pemulihan (T-411). Berisi dump SQL teks biasa untuk sesaat,
 * sehingga SELALU dibuang di blok `finally` oleh pemakainya (dispose()); folder yang tertinggal karena proses
 * mati mendadak disapu purgeStale() pada proses berikutnya agar dump tak terenkripsi tidak menumpuk di disk.
 */
final class BackupWorkspace
{
    /** Umur (detik) folder kerja terbengkalai yang disapu: lebih lama dari batas waktu mysqldump wajar. */
    public const STALE_AFTER_SECONDS = 21_600;

    private bool $disposed = false;

    private function __construct(private readonly string $directory) {}

    /**
     * Buat folder kerja baru bernama acak di dalam $base (dibuat bila belum ada).
     *
     * @throws BackupFailed
     */
    public static function create(string $base): self
    {
        if (! is_dir($base) && ! @mkdir($base, 0700, true) && ! is_dir($base)) {
            throw BackupFailed::workspace("folder {$base} tidak dapat dibuat");
        }

        $directory = rtrim($base, '/\\').DIRECTORY_SEPARATOR.'run-'.bin2hex(random_bytes(8));

        if (! @mkdir($directory, 0700) && ! is_dir($directory)) {
            throw BackupFailed::workspace("folder {$directory} tidak dapat dibuat");
        }

        return new self($directory);
    }

    /**
     * Sapu folder kerja lama di $base (sisa proses yang mati mendadak). Hanya folder bernama "run-..." yang
     * disentuh; berkas lain tidak pernah dihapus.
     *
     * @return int jumlah folder yang dibuang
     */
    public static function purgeStale(string $base, ?int $now = null, int $olderThanSeconds = self::STALE_AFTER_SECONDS): int
    {
        if (! is_dir($base)) {
            return 0;
        }

        $now ??= time();
        $removed = 0;

        foreach (scandir($base) ?: [] as $entry) {
            $path = rtrim($base, '/\\').DIRECTORY_SEPARATOR.$entry;

            if (! str_starts_with($entry, 'run-') || ! is_dir($path) || is_link($path)) {
                continue;
            }

            $modified = @filemtime($path);

            if ($modified !== false && ($now - $modified) > $olderThanSeconds) {
                self::deleteDirectory($path);
                $removed++;
            }
        }

        return $removed;
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function path(string $name): string
    {
        return $this->directory.DIRECTORY_SEPARATOR.$name;
    }

    /**
     * Hapus folder dan isinya. Aman dipanggil berkali-kali.
     */
    public function dispose(): void
    {
        if ($this->disposed) {
            return;
        }

        $this->disposed = true;
        self::deleteDirectory($this->directory);
    }

    private static function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory) || is_link($directory)) {
            return;
        }

        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$entry;

            if (is_dir($path) && ! is_link($path)) {
                self::deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
