<?php

namespace App\Support\Backup;

use App\Exceptions\BackupFailed;

/**
 * Enkripsi berkas cadangan (T-411, SDD 3.10.11 "encrypt(dump)", NFR-05).
 *
 * AES-256-GCM per potongan: berkas dipecah menjadi potongan plaintext (bawaan 1 MiB) yang masing-masing dienkripsi
 * dan diautentikasi sendiri, sehingga berkas besar tidak dimuat utuh ke memori dan kerusakan atau pengubahan
 * terdeteksi pada potongan yang bersangkutan. Kunci per berkas diturunkan dari kunci utama dengan HKDF-SHA256
 * (salt acak per berkas); nonce = awalan acak 8 byte + nomor potongan 4 byte, jadi pasangan (kunci, nonce) tidak
 * pernah berulang. Potongan terakhir bertanda "akhir" di dalam data yang diautentikasi, sehingga berkas yang
 * terpotong (di batas potongan sekalipun), potongan yang diurutkan ulang, dihapus, atau diduplikasi, serta data
 * sisipan di ujung berkas, semuanya ditolak.
 *
 * FORMAT (semua bilangan big-endian), agar cadangan dapat dibuka tanpa kode ini bila perlu:
 *   header 41 byte : "AWBK" | versi (1 byte, = 1) | ukuran potongan plaintext (4) | salt (16)
 *                    | awalan nonce (8) | cek kunci (8)
 *   lalu potongan berurutan, nomor i = 0, 1, 2, ...:
 *                    bendera akhir (1: potongan terakhir, 0: bukan) | panjang ciphertext (4) | ciphertext | tag GCM (16)
 *   kunci berkas   = HKDF-SHA256(ikm = kunci utama, salt = salt berkas, info = "autowrap-backup-v1", panjang 32)
 *   cek kunci      = 8 byte pertama HMAC-SHA256(kunci = kunci utama, data = "autowrap-backup-kcv" + salt)
 *   nonce potongan = awalan nonce | i (4 byte)                 (12 byte)
 *   AAD potongan   = header (41 byte) | i (4 byte) | bendera akhir (1 byte)
 * Isi hasil dekripsi adalah aliran gzip dari dump SQL.
 *
 * Penggunaan: dekripsi menulis plaintext potongan demi potongan SEBELUM potongan berikutnya terverifikasi,
 * jadi pemanggil wajib membuang keluaran bila terjadi BackupFailed (decryptFile() melakukannya sendiri).
 */
final class BackupCipher
{
    public const MAGIC = 'AWBK';

    public const VERSION = 1;

    /** Ukuran potongan plaintext bawaan: 1 MiB. */
    public const CHUNK_SIZE = 1_048_576;

    public const HEADER_LENGTH = 41;

    public const KEY_BYTES = 32;

    private const MAX_CHUNK_SIZE = 67_108_864;

    private const SALT_LENGTH = 16;

    private const NONCE_PREFIX_LENGTH = 8;

    private const KCV_LENGTH = 8;

    private const TAG_LENGTH = 16;

    private const CIPHER = 'aes-256-gcm';

    private const KDF_INFO = 'autowrap-backup-v1';

    private const KCV_INFO = 'autowrap-backup-kcv';

    private const MAX_CHUNKS = 4_294_967_295;

    /**
     * @param  string  $masterKey  kunci utama mentah (>= 32 byte), bukan bentuk "base64:..."
     * @param  int  $chunkSize  ukuran potongan plaintext saat mengenkripsi (dekripsi mengikuti isi header)
     */
    public function __construct(private readonly string $masterKey, private readonly int $chunkSize = self::CHUNK_SIZE)
    {
        if (strlen($masterKey) < self::KEY_BYTES) {
            throw BackupFailed::invalidKey();
        }

        if ($chunkSize < 1 || $chunkSize > self::MAX_CHUNK_SIZE) {
            throw new \InvalidArgumentException('Ukuran potongan enkripsi harus antara 1 byte dan 64 MiB.');
        }
    }

    /**
     * Pembuat dari konfigurasi (`backup.encryption_key`).
     *
     * @throws BackupFailed kunci kosong atau bentuknya salah
     */
    public static function fromConfig(): self
    {
        return new self(self::parseKey(config('backup.encryption_key')));
    }

    /**
     * Kunci konfigurasi "base64:..." menjadi byte mentah.
     *
     * @throws BackupFailed kosong (missingKey) atau bukan base64 / kurang dari 32 byte (invalidKey)
     */
    public static function parseKey(?string $configured): string
    {
        $configured = trim((string) $configured);

        if ($configured === '') {
            throw BackupFailed::missingKey();
        }

        if (! str_starts_with($configured, 'base64:')) {
            throw BackupFailed::invalidKey();
        }

        $raw = base64_decode(substr($configured, 7), true);

        if ($raw === false || strlen($raw) < self::KEY_BYTES) {
            throw BackupFailed::invalidKey();
        }

        return $raw;
    }

    /**
     * Kunci baru siap tempel ke .env: "base64:" + 32 byte acak.
     */
    public static function generateKey(): string
    {
        return 'base64:'.base64_encode(random_bytes(self::KEY_BYTES));
    }

    /**
     * Enkripsi seluruh isi aliran $in (dibaca sampai habis) ke aliran $out.
     *
     * @param  resource  $in
     * @param  resource  $out
     * @return int jumlah byte plaintext yang dienkripsi
     *
     * @throws BackupFailed
     */
    public function encrypt($in, $out): int
    {
        $salt = random_bytes(self::SALT_LENGTH);
        $noncePrefix = random_bytes(self::NONCE_PREFIX_LENGTH);

        $header = self::MAGIC.chr(self::VERSION).pack('N', $this->chunkSize).$salt.$noncePrefix.$this->checkValue($salt);
        $fileKey = $this->fileKey($salt);

        $this->put($out, $header);

        $index = 0;
        $total = 0;
        $current = $this->readUpTo($in, $this->chunkSize);

        while (true) {
            // Satu potongan dibaca lebih dulu agar potongan yang sedang ditulis bisa ditandai "akhir".
            $next = $current === '' ? '' : $this->readUpTo($in, $this->chunkSize);
            $final = $next === '';

            if ($index > self::MAX_CHUNKS) {
                throw BackupFailed::corrupt('jumlah potongan melebihi batas format.');
            }

            $tag = '';
            $cipherText = openssl_encrypt(
                $current,
                self::CIPHER,
                $fileKey,
                OPENSSL_RAW_DATA,
                $noncePrefix.pack('N', $index),
                $tag,
                $this->aad($header, $index, $final),
                self::TAG_LENGTH,
            );

            if ($cipherText === false || strlen($tag) !== self::TAG_LENGTH) {
                throw BackupFailed::corrupt('enkripsi AES-GCM gagal (ekstensi openssl bermasalah?).');
            }

            $this->put($out, chr($final ? 1 : 0).pack('N', strlen($cipherText)).$cipherText.$tag);

            $total += strlen($current);
            $index++;

            if ($final) {
                return $total;
            }

            $current = $next;
        }
    }

    /**
     * Dekripsi aliran $in ke aliran $out (aliran gzip dari dump). Memverifikasi setiap potongan, urutan,
     * potongan penutup, dan tidak adanya data sisa.
     *
     * @param  resource  $in
     * @param  resource  $out
     * @return int jumlah byte plaintext
     *
     * @throws BackupFailed kunci salah, bukan cadangan, terpotong, rusak, atau diubah
     */
    public function decrypt($in, $out): int
    {
        $header = $this->readExactly($in, self::HEADER_LENGTH);

        if (strlen($header) < strlen(self::MAGIC) || ! str_starts_with($header, self::MAGIC)) {
            throw BackupFailed::notABackup();
        }

        if (strlen($header) < self::HEADER_LENGTH) {
            throw BackupFailed::truncated();
        }

        $version = ord($header[4]);

        if ($version !== self::VERSION) {
            throw BackupFailed::unsupportedVersion($version);
        }

        $chunkSize = (int) unpack('N', substr($header, 5, 4))[1];
        $salt = substr($header, 9, self::SALT_LENGTH);
        $noncePrefix = substr($header, 25, self::NONCE_PREFIX_LENGTH);
        $storedCheck = substr($header, 33, self::KCV_LENGTH);

        if (! hash_equals($this->checkValue($salt), $storedCheck)) {
            throw BackupFailed::wrongKey();
        }

        if ($chunkSize < 1 || $chunkSize > self::MAX_CHUNK_SIZE) {
            throw BackupFailed::corrupt('ukuran potongan pada header tidak wajar.');
        }

        $fileKey = $this->fileKey($salt);
        $index = 0;
        $total = 0;

        while (true) {
            $meta = $this->readExactly($in, 5);

            if (strlen($meta) < 5) {
                // Berkas berakhir sebelum potongan bertanda "akhir" ditemukan (atau di tengah penanda potongan).
                throw BackupFailed::truncated();
            }

            $flag = ord($meta[0]);
            $length = (int) unpack('N', substr($meta, 1, 4))[1];

            if ($flag > 1 || $length > $chunkSize) {
                throw BackupFailed::corrupt('penanda bagian ke-'.($index + 1).' tidak wajar.');
            }

            $cipherText = $this->readExactly($in, $length);
            $tag = $this->readExactly($in, self::TAG_LENGTH);

            if (strlen($cipherText) < $length || strlen($tag) < self::TAG_LENGTH) {
                throw BackupFailed::truncated();
            }

            $plain = openssl_decrypt(
                $cipherText,
                self::CIPHER,
                $fileKey,
                OPENSSL_RAW_DATA,
                $noncePrefix.pack('N', $index),
                $tag,
                $this->aad($header, $index, $flag === 1),
            );

            if ($plain === false) {
                throw BackupFailed::tampered($index);
            }

            $this->put($out, $plain);
            $total += strlen($plain);
            $index++;

            if ($flag === 1) {
                if ($this->readExactly($in, 1) !== '') {
                    throw BackupFailed::corrupt('ada data berlebih setelah bagian penutup.');
                }

                return $total;
            }
        }
    }

    /**
     * Enkripsi berkas $from menjadi $to. Bila gagal, $to dihapus.
     *
     * @return int jumlah byte plaintext
     */
    public function encryptFile(string $from, string $to): int
    {
        return $this->transformFile($from, $to, $this->encrypt(...));
    }

    /**
     * Dekripsi berkas $from menjadi $to. Bila gagal (kunci salah, rusak, terpotong), $to dihapus agar tidak
     * tertinggal plaintext sebagian.
     *
     * @return int jumlah byte plaintext
     */
    public function decryptFile(string $from, string $to): int
    {
        return $this->transformFile($from, $to, $this->decrypt(...));
    }

    /**
     * @param  callable(resource, resource): int  $operation
     */
    private function transformFile(string $from, string $to, callable $operation): int
    {
        $in = @fopen($from, 'rb');

        if ($in === false) {
            throw BackupFailed::corrupt('berkas sumber tidak dapat dibuka.');
        }

        $out = @fopen($to, 'wb');

        if ($out === false) {
            fclose($in);

            throw BackupFailed::writeFailed('berkas sementara');
        }

        $ok = false;

        try {
            $result = $operation($in, $out);
            $ok = true;

            return $result;
        } finally {
            fclose($in);
            fclose($out);

            if (! $ok && is_file($to)) {
                @unlink($to);
            }
        }
    }

    private function fileKey(string $salt): string
    {
        return hash_hkdf('sha256', $this->masterKey, 32, self::KDF_INFO, $salt);
    }

    private function checkValue(string $salt): string
    {
        return substr(hash_hmac('sha256', self::KCV_INFO.$salt, $this->masterKey, true), 0, self::KCV_LENGTH);
    }

    private function aad(string $header, int $index, bool $final): string
    {
        return $header.pack('N', $index).($final ? "\x01" : "\x00");
    }

    /**
     * Baca sampai $length byte (kurang bila aliran habis lebih dulu).
     *
     * @param  resource  $in
     */
    private function readUpTo($in, int $length): string
    {
        $buffer = '';

        while (strlen($buffer) < $length && ! feof($in)) {
            $piece = fread($in, $length - strlen($buffer));

            if ($piece === false) {
                throw BackupFailed::corrupt('berkas tidak dapat dibaca.');
            }

            if ($piece === '') {
                break;
            }

            $buffer .= $piece;
        }

        return $buffer;
    }

    /**
     * Sama dengan readUpTo(), tetapi aman dipanggil dengan $length = 0.
     *
     * @param  resource  $in
     */
    private function readExactly($in, int $length): string
    {
        return $length === 0 ? '' : $this->readUpTo($in, $length);
    }

    /**
     * @param  resource  $out
     */
    private function put($out, string $data): void
    {
        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $count = fwrite($out, substr($data, $written));

            if ($count === false || $count === 0) {
                throw BackupFailed::writeFailed('berkas cadangan');
            }

            $written += $count;
        }
    }
}
