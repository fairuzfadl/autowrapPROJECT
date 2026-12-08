<?php

namespace App\Support\Backup;

use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Satu berkas cadangan di sebuah disk (T-411). Waktu dibaca dari NAMA berkas (waktu Jakarta saat cadangan dibuat),
 * bukan dari waktu ubah berkas, agar retensi tetap benar setelah berkas disalin atau dipulihkan dari arsip.
 *
 * Nama: autowrap-20261208-020000.sql.gz.enc (urutan -2, -3, ... bila ada dua cadangan pada detik yang sama).
 */
final readonly class BackupFile
{
    public const PREFIX = 'autowrap-';

    public const SUFFIX = '.sql.gz.enc';

    private const PATTERN = '/^autowrap-(\d{8})-(\d{6})(?:-(\d{1,4}))?\.sql\.gz\.enc$/';

    public function __construct(
        public string $disk,
        public string $path,
        public string $name,
        public int $size,
        public CarbonImmutable $createdAt,
        public int $sequence = 1,
    ) {}

    /**
     * Nama berkas baku untuk waktu $at.
     */
    public static function makeName(CarbonInterface $at, int $sequence = 1): string
    {
        $stamp = CarbonImmutable::instance($at)->setTimezone(TimeHelper::TIMEZONE)->format('Ymd-His');

        return self::PREFIX.$stamp.($sequence > 1 ? '-'.$sequence : '').self::SUFFIX;
    }

    /**
     * Kenali berkas cadangan dari path-nya; null bila namanya bukan nama cadangan kita (berkas asing di folder
     * cadangan tidak pernah dianggap cadangan dan tidak pernah ikut dihapus).
     */
    public static function fromPath(string $disk, string $path, int $size): ?self
    {
        $name = basename(str_replace('\\', '/', $path));

        if (preg_match(self::PATTERN, $name, $match) !== 1) {
            return null;
        }

        try {
            $createdAt = CarbonImmutable::createFromFormat('Ymd-His', $match[1].'-'.$match[2], TimeHelper::TIMEZONE);
        } catch (Throwable) {
            return null;
        }

        // Tanggal mustahil (bulan 13, jam 25) diluapkan Carbon ke tanggal lain; tolak bila tidak kembali sama.
        if ($createdAt === false || $createdAt->format('Ymd-His') !== $match[1].'-'.$match[2]) {
            return null;
        }

        return new self($disk, $path, $name, $size, $createdAt, (int) ($match[3] ?? 1));
    }

    /**
     * "12,4 MB", "830 KB", "512 B".
     */
    public static function humanSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1_048_576) {
            return number_format($bytes / 1024, $bytes < 10_240 ? 1 : 0, ',', '.').' KB';
        }

        if ($bytes < 1_073_741_824) {
            return number_format($bytes / 1_048_576, 1, ',', '.').' MB';
        }

        return number_format($bytes / 1_073_741_824, 2, ',', '.').' GB';
    }

    public function sizeLabel(): string
    {
        return self::humanSize($this->size);
    }

    /**
     * @return array{disk: string, path: string, name: string, size: int, size_label: string, created_at: string, sequence: int}
     */
    public function toArray(): array
    {
        return [
            'disk' => $this->disk,
            'path' => $this->path,
            'name' => $this->name,
            'size' => $this->size,
            'size_label' => $this->sizeLabel(),
            'created_at' => $this->createdAt->format('Y-m-d H:i:s'),
            'sequence' => $this->sequence,
        ];
    }
}
