<?php

namespace Tests\Unit\Support\Backup;

use App\Support\Backup\BackupCipher;
use App\Support\Backup\BackupFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Pembantu bersama tes cadangan (T-411). Berupa kelas (bukan fungsi global) agar tiap berkas tes tetap
 * mandiri bila dijalankan sendirian dan tidak ada dua berkas yang mendefinisikan fungsi bernama sama.
 */
final class BackupTestKit
{
    /** Folder sementara baru di luar proyek. */
    public static function scratchDir(): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bk-'.bin2hex(random_bytes(5));
        mkdir($dir);

        return $dir;
    }

    public static function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir.DIRECTORY_SEPARATOR.$entry;
            is_dir($path) ? self::removeDir($path) : unlink($path);
        }

        rmdir($dir);
    }

    /**
     * Nama berkas pada folder cadangan sebuah disk, urut abjad.
     *
     * @return list<string>
     */
    public static function names(string $disk, string $directory = 'database'): array
    {
        return collect(Storage::disk($disk)->files($directory))
            ->map(fn (string $path): string => basename($path))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Taruh berkas cadangan palsu (isi bebas) bernama sesuai waktunya, untuk tes retensi dan daftar.
     */
    public static function plant(string $at, string $disk = 'backups', int $sequence = 1, string $content = 'x'): string
    {
        $name = BackupFile::makeName(jakarta($at), $sequence);
        Storage::disk($disk)->put('database/'.$name, $content);

        return $name;
    }

    /**
     * Enkripsi $gzipBytes dengan kunci tes lalu simpan di disk sebagai cadangan bernama $name, seolah-olah dibuat
     * BackupService (untuk menguji pemeriksaan terhadap isi yang rusak tetapi terenkripsi dengan benar).
     */
    public static function plantEncrypted(string $gzipBytes, string $key, string $name, string $disk = 'backups'): BackupFile
    {
        $cipher = new BackupCipher(BackupCipher::parseKey($key));
        $in = fopen('php://temp', 'r+');
        fwrite($in, $gzipBytes);
        rewind($in);
        $out = fopen('php://temp', 'r+');
        $cipher->encrypt($in, $out);
        rewind($out);

        Storage::disk($disk)->put('database/'.$name, (string) stream_get_contents($out));
        fclose($in);
        fclose($out);

        return BackupFile::fromPath($disk, 'database/'.$name, (int) Storage::disk($disk)->size('database/'.$name));
    }

    /**
     * Buka cadangan tersimpan: dekripsi lalu gunzip, hasilnya dump SQL teks biasa.
     */
    public static function open(string $disk, string $path, string $key): string
    {
        $cipher = new BackupCipher(BackupCipher::parseKey($key));
        $in = Storage::disk($disk)->readStream($path);
        $out = fopen('php://temp', 'r+');
        $cipher->decrypt($in, $out);
        rewind($out);
        $gz = (string) stream_get_contents($out);
        fclose($in);
        fclose($out);

        return (string) gzdecode($gz);
    }

    /**
     * Isi mentah sebuah berkas pada disk.
     */
    public static function raw(string $disk, string $path): string
    {
        return (string) Storage::disk($disk)->get($path);
    }

    /**
     * @param  Collection<int, mixed>|array<int, mixed>  $items
     * @return list<mixed>
     */
    public static function values(Collection|array $items): array
    {
        return collect($items)->values()->all();
    }
}
