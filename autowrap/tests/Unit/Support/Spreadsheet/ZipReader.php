<?php

namespace Tests\Unit\Support\Spreadsheet;

use RuntimeException;

/**
 * Pembaca ZIP khusus tes, ditulis terpisah dari ZipWriter (membaca direktori pusat, bukan menebak urutan) supaya
 * tes ekspor tidak sekadar memeriksa penulis dengan dirinya sendiri. Memverifikasi tanda tangan, ukuran, dan CRC32
 * setiap berkas.
 */
final class ZipReader
{
    /**
     * @return array<string, array{method: int, crc: int, size: int, compressed: int, time: int, date: int, flags: int, contents: string}>
     *
     * @throws RuntimeException arsip rusak
     */
    public static function inspect(string $zip): array
    {
        $eocdPosition = strrpos($zip, "PK\x05\x06");

        if ($eocdPosition === false || strlen($zip) < $eocdPosition + 22) {
            throw new RuntimeException('Akhir direktori pusat ZIP tidak ditemukan.');
        }

        $eocd = unpack('Vsignature/vdisk/vcentralDisk/vdiskEntries/ventries/Vsize/Voffset/vcommentLength', substr($zip, $eocdPosition, 22));

        if ($eocd['disk'] !== 0 || $eocd['diskEntries'] !== $eocd['entries']) {
            throw new RuntimeException('Arsip ZIP berjilid tidak didukung.');
        }

        if ($eocdPosition !== $eocd['offset'] + $eocd['size']) {
            throw new RuntimeException('Ukuran atau posisi direktori pusat ZIP tidak cocok.');
        }

        $entries = [];
        $cursor = $eocd['offset'];

        for ($i = 0; $i < $eocd['entries']; $i++) {
            $central = unpack(
                'Vsignature/vmadeBy/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength/vcommentLength/vdisk/vinternal/Vexternal/Voffset',
                substr($zip, $cursor, 46),
            );

            if ($central['signature'] !== 0x02014B50) {
                throw new RuntimeException('Tanda tangan direktori pusat ZIP salah pada berkas ke-'.($i + 1).'.');
            }

            $name = substr($zip, $cursor + 46, $central['nameLength']);
            $cursor += 46 + $central['nameLength'] + $central['extraLength'] + $central['commentLength'];

            $local = unpack(
                'Vsignature/vneeded/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLength/vextraLength',
                substr($zip, $central['offset'], 30),
            );

            if ($local['signature'] !== 0x04034B50) {
                throw new RuntimeException('Tanda tangan header lokal ZIP salah: '.$name);
            }

            if (substr($zip, $central['offset'] + 30, $local['nameLength']) !== $name) {
                throw new RuntimeException('Nama berkas header lokal dan direktori pusat berbeda: '.$name);
            }

            $payload = substr($zip, $central['offset'] + 30 + $local['nameLength'] + $local['extraLength'], $central['compressed']);

            $contents = match ($central['method']) {
                0 => $payload,
                8 => gzinflate($payload),
                default => throw new RuntimeException('Metode pemampatan ZIP tidak didukung: '.$central['method']),
            };

            if ($contents === false || strlen($contents) !== $central['size']) {
                throw new RuntimeException('Ukuran isi tidak cocok: '.$name);
            }

            if (crc32($contents) !== $central['crc']) {
                throw new RuntimeException('CRC32 tidak cocok: '.$name);
            }

            $entries[$name] = [
                'method' => $central['method'],
                'crc' => $central['crc'],
                'size' => $central['size'],
                'compressed' => $central['compressed'],
                'time' => $central['time'],
                'date' => $central['date'],
                'flags' => $central['flags'],
                'contents' => $contents,
            ];
        }

        return $entries;
    }

    /**
     * @return array<string, string> nama berkas => isi
     */
    public static function entries(string $zip): array
    {
        return array_map(static fn (array $entry): string => $entry['contents'], self::inspect($zip));
    }
}
