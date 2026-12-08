<?php

namespace App\Support\Backup;

use App\Exceptions\BackupFailed;
use Throwable;

/**
 * Pemampat gzip bertahap (T-411, SDD 3.10.11 "compress(dump)"): berkas dibaca dan ditulis per potongan sehingga
 * dump besar tidak masuk memori. Memakai API deflate_*()/inflate_*() dari ekstensi zlib, yang menghasilkan dan
 * memeriksa format gzip standar (dapat dibuka dengan `gunzip`, termasuk pemeriksaan CRC32 dan ukuran di akhir).
 */
final class Gzip
{
    private const READ_BYTES = 262_144;

    /**
     * Mampatkan $from menjadi $to (gzip).
     *
     * @return int ukuran berkas hasil dalam byte
     *
     * @throws BackupFailed
     */
    public static function compress(string $from, string $to, int $level = 6): int
    {
        $in = @fopen($from, 'rb');
        $out = $in === false ? false : @fopen($to, 'wb');

        if ($in === false || $out === false) {
            if (is_resource($in)) {
                fclose($in);
            }

            throw BackupFailed::writeFailed('berkas dump terkompresi');
        }

        try {
            $context = deflate_init(ZLIB_ENCODING_GZIP, ['level' => $level]);
            $written = 0;

            while (! feof($in)) {
                $chunk = fread($in, self::READ_BYTES);

                if ($chunk === false) {
                    throw BackupFailed::corrupt('dump tidak dapat dibaca.');
                }

                if ($chunk === '') {
                    break;
                }

                $written += self::write($out, (string) deflate_add($context, $chunk, ZLIB_NO_FLUSH));
            }

            $written += self::write($out, (string) deflate_add($context, '', ZLIB_FINISH));

            return $written;
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /**
     * Bentangkan berkas gzip $gzFile; setiap potongan hasilnya diberikan ke $onChunk. Gagal bila aliran gzip
     * rusak atau tidak berakhir dengan benar (terpotong).
     *
     * @param  callable(string): void  $onChunk
     * @return int jumlah byte hasil bentangan
     *
     * @throws BackupFailed
     */
    public static function expand(string $gzFile, callable $onChunk): int
    {
        $in = @fopen($gzFile, 'rb');

        if ($in === false) {
            throw BackupFailed::corrupt('berkas terkompresi tidak dapat dibuka.');
        }

        try {
            $context = inflate_init(ZLIB_ENCODING_GZIP);
            $total = 0;

            while (! feof($in)) {
                $chunk = fread($in, self::READ_BYTES);

                if ($chunk === false) {
                    throw BackupFailed::corrupt('berkas terkompresi tidak dapat dibaca.');
                }

                if ($chunk === '') {
                    break;
                }

                $plain = inflate_add($context, $chunk, ZLIB_NO_FLUSH);

                if ($plain === false) {
                    throw BackupFailed::corrupt('aliran gzip rusak.');
                }

                if ($plain !== '') {
                    $total += strlen($plain);
                    $onChunk($plain);
                }
            }

            if (inflate_get_status($context) !== ZLIB_STREAM_END) {
                throw BackupFailed::corrupt('aliran gzip terpotong (penutup tidak ditemukan).');
            }

            return $total;
        } catch (BackupFailed $e) {
            throw $e;
        } catch (Throwable $e) {
            // inflate_add() melapor data rusak sebagai peringatan PHP (dijadikan ErrorException oleh Laravel).
            throw BackupFailed::corrupt('aliran gzip rusak ('.$e->getMessage().').');
        } finally {
            fclose($in);
        }
    }

    /**
     * @param  resource  $out
     */
    private static function write($out, string $data): int
    {
        if ($data === '') {
            return 0;
        }

        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $count = fwrite($out, substr($data, $written));

            if ($count === false || $count === 0) {
                throw BackupFailed::writeFailed('berkas dump terkompresi');
            }

            $written += $count;
        }

        return $length;
    }
}
