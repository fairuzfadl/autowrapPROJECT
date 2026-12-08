<?php

namespace App\Support\Reports;

use Carbon\CarbonInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Penulis ZIP minimal berbahasa PHP murni (tanpa ext-zip): cukup untuk membungkus berkas .xlsx.
 * Tiap berkas dimampatkan dengan DEFLATE mentah (gzdeflate, ext-zlib) atau disimpan apa adanya bila pemampatan
 * tidak memperkecil. Tidak mendukung ZIP64: berkas dan arsip harus di bawah 4 GiB (laporan hanya beberapa KiB).
 *
 * Alasan ada: ext-zip tidak aktif di PHP Laragon, dan menambah PhpSpreadsheet/openspout akan membuat platform_check
 * Composer menghentikan setiap proses PHP di mesin tersebut.
 */
final class ZipWriter
{
    private const LOCAL_HEADER = 0x04034B50;

    private const CENTRAL_HEADER = 0x02014B50;

    private const END_OF_CENTRAL = 0x06054B50;

    /** Bendera bit 11: nama berkas UTF-8. */
    private const FLAG_UTF8 = 0x0800;

    private string $body = '';

    /** @var list<array{name: string, method: int, crc: int, compressed: int, size: int, offset: int}> */
    private array $entries = [];

    private readonly int $dosTime;

    private readonly int $dosDate;

    public function __construct(CarbonInterface $modifiedAt)
    {
        $year = max(1980, $modifiedAt->year);

        $this->dosTime = ($modifiedAt->hour << 11) | ($modifiedAt->minute << 5) | intdiv($modifiedAt->second, 2);
        $this->dosDate = (($year - 1980) << 9) | ($modifiedAt->month << 5) | $modifiedAt->day;
    }

    /**
     * @throws InvalidArgumentException nama kosong, bernama ganda, atau terlalu panjang
     * @throws RuntimeException pemampatan gagal
     */
    public function addFile(string $name, string $contents): void
    {
        if ($name === '' || strlen($name) > 0xFFFF) {
            throw new InvalidArgumentException('Nama berkas dalam arsip tidak sah.');
        }

        foreach ($this->entries as $entry) {
            if ($entry['name'] === $name) {
                throw new InvalidArgumentException('Berkas ganda dalam arsip: '.$name);
            }
        }

        $deflated = gzdeflate($contents, 6);

        if ($deflated === false) {
            throw new RuntimeException('Pemampatan berkas gagal: '.$name);
        }

        $stored = strlen($deflated) >= strlen($contents);
        $method = $stored ? 0 : 8;
        $payload = $stored ? $contents : $deflated;

        // crc32() mengembalikan bilangan positif pada PHP 64-bit.
        $entry = [
            'name' => $name,
            'method' => $method,
            'crc' => crc32($contents),
            'compressed' => strlen($payload),
            'size' => strlen($contents),
            'offset' => strlen($this->body),
        ];

        $this->entries[] = $entry;

        $this->body .= pack(
            'VvvvvvVVVvv',
            self::LOCAL_HEADER,
            20,
            self::FLAG_UTF8,
            $method,
            $this->dosTime,
            $this->dosDate,
            $entry['crc'],
            $entry['compressed'],
            $entry['size'],
            strlen($name),
            0,
        ).$name.$payload;
    }

    /**
     * Arsip lengkap (berkas, direktori pusat, lalu akhir direktori).
     */
    public function toString(): string
    {
        $central = '';

        foreach ($this->entries as $entry) {
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                self::CENTRAL_HEADER,
                20,
                20,
                self::FLAG_UTF8,
                $entry['method'],
                $this->dosTime,
                $this->dosDate,
                $entry['crc'],
                $entry['compressed'],
                $entry['size'],
                strlen($entry['name']),
                0,
                0,
                0,
                0,
                0,
                $entry['offset'],
            ).$entry['name'];
        }

        $count = count($this->entries);

        return $this->body.$central.pack(
            'VvvvvVVv',
            self::END_OF_CENTRAL,
            0,
            0,
            $count,
            $count,
            strlen($central),
            strlen($this->body),
            0,
        );
    }
}
