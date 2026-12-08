<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Pencadangan atau pemulihan basis data gagal (T-411, NFR-05). Berbeda dari BookingRuleViolation: ini bukan
 * pelanggaran aturan bisnis oleh staf (tidak ada HTTP 409), melainkan masalah operasional (kunci enkripsi belum
 * diisi, mysqldump tidak ditemukan, disk penuh, berkas rusak). Dilempar oleh BackupService dan ditangkap
 * BackupJob (dicatat di log lalu dikirim ke email Pemilik) serta perintah `backup:*` (ditampilkan di konsol).
 *
 * Pesan berbahasa Indonesia, menyebut apa yang harus diperiksa, dan TIDAK PERNAH memuat kata sandi basis data
 * maupun kunci enkripsi.
 */
class BackupFailed extends RuntimeException
{
    public static function missingKey(): self
    {
        return new self('BACKUP_ENCRYPTION_KEY belum diisi. Buat kunci dengan "php artisan backup:key", simpan di .env, '
            .'dan simpan juga salinannya di luar server (tanpa kunci ini cadangan tidak dapat dibuka).');
    }

    public static function invalidKey(): self
    {
        return new self('BACKUP_ENCRYPTION_KEY tidak valid: harus berbentuk "base64:" diikuti kunci acak minimal 32 byte. '
            .'Buat yang baru dengan "php artisan backup:key".');
    }

    public static function wrongKey(): self
    {
        return new self('Kunci enkripsi tidak cocok dengan cadangan ini (atau bagian awal berkas rusak). '
            .'Pastikan BACKUP_ENCRYPTION_KEY sama dengan kunci saat cadangan dibuat.');
    }

    public static function notABackup(): self
    {
        return new self('Berkas ini bukan cadangan 317 Autowrap: penanda awal berkas tidak dikenal.');
    }

    public static function unsupportedVersion(int $version): self
    {
        return new self("Versi format cadangan ({$version}) tidak didukung oleh aplikasi ini.");
    }

    public static function corrupt(string $detail): self
    {
        return new self('Cadangan rusak: '.$detail);
    }

    public static function truncated(): self
    {
        return new self('Cadangan terpotong: berkas berakhir sebelum bagian penutup. Salin ulang dari cadangan lain.');
    }

    public static function tampered(int $chunk): self
    {
        return new self('Cadangan rusak atau telah diubah: bagian ke-'.($chunk + 1).' gagal diverifikasi.');
    }

    public static function unsupportedConnection(string $driver): self
    {
        return new self("Pencadangan hanya mendukung MySQL (koneksi bawaan memakai \"{$driver}\").");
    }

    public static function invalidDatabaseName(string $name): self
    {
        return new self("Nama basis data \"{$name}\" tidak valid: hanya huruf, angka, garis bawah, dan tanda dolar (maksimal 64 karakter).");
    }

    public static function dumpFailed(string $detail, ?Throwable $previous = null): self
    {
        return new self('mysqldump gagal: '.$detail, 0, $previous);
    }

    public static function restoreFailed(string $detail, ?Throwable $previous = null): self
    {
        return new self('Pemulihan ke basis data gagal: '.$detail, 0, $previous);
    }

    public static function incompleteDump(): self
    {
        return new self('Dump SQL tidak lengkap: baris penutup "-- Dump completed" tidak ditemukan '
            .'(jangan memakai --skip-comments pada BACKUP_MYSQLDUMP_OPTIONS).');
    }

    public static function storageFailed(string $disk, string $detail, ?Throwable $previous = null): self
    {
        return new self("Gagal menulis atau membaca cadangan pada disk \"{$disk}\": {$detail}", 0, $previous);
    }

    public static function fileNotFound(string $name): self
    {
        return new self("Cadangan \"{$name}\" tidak ditemukan. Lihat daftar dengan \"php artisan backup:list\".");
    }

    public static function noBackups(): self
    {
        return new self('Belum ada cadangan. Buat yang pertama dengan "php artisan backup:run".');
    }

    public static function verificationFailed(string $detail): self
    {
        return new self('Pemeriksaan ulang cadangan yang baru ditulis gagal, jadi cadangan itu dibuang. '.$detail);
    }

    public static function unusable(string $detail): self
    {
        return new self('Cadangan tidak dapat dipakai: '.$detail);
    }

    public static function alreadyRunning(): self
    {
        return new self('Cadangan lain sedang berjalan. Tunggu sampai selesai, lalu coba lagi.');
    }

    public static function writeFailed(string $what): self
    {
        return new self("Gagal menulis {$what} (ruang disk penuh atau tidak ada izin tulis?).");
    }

    public static function workspace(string $detail): self
    {
        return new self('Folder kerja sementara cadangan bermasalah: '.$detail);
    }
}
