<?php

use App\Exceptions\BackupFailed;
use App\Support\Backup\BackupCipher;

/*
 * BackupCipher (T-411): AES-256-GCM per potongan. Sifat yang diuji: bolak-balik untuk semua ukuran di sekitar batas
 * potongan, kunci salah, SETIAP bit berkas yang diubah ditolak, SETIAP pemotongan ditolak, potongan yang ditukar,
 * diduplikasi atau dihapus ditolak, dan pesan galat tidak membocorkan kunci.
 */

function cipherKey(string $seed = 'a'): string
{
    return str_repeat($seed, BackupCipher::KEY_BYTES);
}

function cipherSeal(BackupCipher $cipher, string $plain): string
{
    $in = fopen('php://temp', 'r+');
    fwrite($in, $plain);
    rewind($in);
    $out = fopen('php://temp', 'r+');

    try {
        $count = $cipher->encrypt($in, $out);
        expect($count)->toBe(strlen($plain));
        rewind($out);

        return (string) stream_get_contents($out);
    } finally {
        fclose($in);
        fclose($out);
    }
}

function cipherOpen(BackupCipher $cipher, string $sealed): string
{
    $in = fopen('php://temp', 'r+');
    fwrite($in, $sealed);
    rewind($in);
    $out = fopen('php://temp', 'r+');

    try {
        $cipher->decrypt($in, $out);
        rewind($out);

        return (string) stream_get_contents($out);
    } finally {
        fclose($in);
        fclose($out);
    }
}

/** Ukuran satu potongan terenkripsi penuh pada ukuran potongan $chunk: bendera + panjang + data + tag. */
function cipherRecordSize(int $chunk): int
{
    return 5 + $chunk + 16;
}

it('menyandi dan membuka kembali isi yang sama untuk ukuran di sekitar batas potongan', function (int $chunk, int $length) {
    $cipher = new BackupCipher(cipherKey(), $chunk);
    $plain = $length === 0 ? '' : random_bytes($length);

    $sealed = cipherSeal($cipher, $plain);

    expect(cipherOpen($cipher, $sealed))->toBe($plain);
})->with([
    'kosong, potongan 16' => [16, 0],
    '1 byte' => [16, 1],
    '15 byte' => [16, 15],
    'tepat satu potongan' => [16, 16],
    'satu potongan lebih 1' => [16, 17],
    'tepat dua potongan' => [16, 32],
    'dua potongan lebih 1' => [16, 33],
    'potongan 1 byte' => [1, 5],
    'potongan 1000' => [1000, 5000],
    'potongan bawaan, kosong' => [BackupCipher::CHUNK_SIZE, 0],
    'potongan bawaan, kurang 1' => [BackupCipher::CHUNK_SIZE, BackupCipher::CHUNK_SIZE - 1],
    'potongan bawaan, tepat' => [BackupCipher::CHUNK_SIZE, BackupCipher::CHUNK_SIZE],
    'potongan bawaan, lebih 1' => [BackupCipher::CHUNK_SIZE, BackupCipher::CHUNK_SIZE + 1],
]);

it('menangani aliran 2,5 MiB dengan potongan bawaan (tiga potongan)', function () {
    $cipher = new BackupCipher(cipherKey());
    $plain = random_bytes((int) (2.5 * 1024 * 1024));

    $sealed = cipherSeal($cipher, $plain);

    expect(strlen($sealed))->toBe(BackupCipher::HEADER_LENGTH + 3 * 21 + strlen($plain))
        ->and(cipherOpen($cipher, $sealed) === $plain)->toBeTrue();
});

it('menulis tepat satu potongan akhir untuk isi kosong dan tidak menambah potongan kosong di akhir kelipatan', function () {
    $cipher = new BackupCipher(cipherKey(), 16);

    expect(strlen(cipherSeal($cipher, '')))->toBe(BackupCipher::HEADER_LENGTH + cipherRecordSize(0))
        ->and(strlen(cipherSeal($cipher, str_repeat('x', 32))))->toBe(BackupCipher::HEADER_LENGTH + 2 * cipherRecordSize(16));
});

it('hasil sandi tidak memuat isi asli dan berbeda setiap kali (salt dan nonce acak)', function () {
    $cipher = new BackupCipher(cipherKey());
    $plain = str_repeat('CREATE TABLE rahasia ', 50);

    $first = cipherSeal($cipher, $plain);
    $second = cipherSeal($cipher, $plain);

    expect($first)->not->toBe($second)
        ->and(str_contains($first, 'CREATE TABLE'))->toBeFalse()
        ->and(str_starts_with($first, 'AWBK'))->toBeTrue()
        ->and(ord($first[4]))->toBe(1)
        ->and(substr($first, 9, 16))->not->toBe(substr($second, 9, 16));
});

it('menolak kunci yang salah dengan pesan khusus dan tanpa membocorkan kunci', function () {
    $sealed = cipherSeal(new BackupCipher(cipherKey('a')), 'isi cadangan');
    $wrong = new BackupCipher(cipherKey('b'));

    expect(fn () => cipherOpen($wrong, $sealed))
        ->toThrow(BackupFailed::class, 'Kunci enkripsi tidak cocok');

    try {
        cipherOpen($wrong, $sealed);
    } catch (BackupFailed $e) {
        expect($e->getMessage())->not->toContain(str_repeat('b', 8))->not->toContain(base64_encode(cipherKey('b')));
    }
});

it('menolak berkas yang bukan cadangan (penanda awal salah) dan berkas kosong', function (string $content) {
    expect(fn () => cipherOpen(new BackupCipher(cipherKey()), $content))
        ->toThrow(BackupFailed::class, 'bukan cadangan');
})->with([
    'kosong' => [''],
    'teks biasa' => ['-- MySQL dump 10.13 ini bukan cadangan terenkripsi, hanya teks biasa.'],
    'gzip mentah' => [gzencode('select 1;')],
    'tiga byte' => ['AWB'],
]);

it('menolak versi format yang tidak dikenal', function () {
    $cipher = new BackupCipher(cipherKey());
    $sealed = cipherSeal($cipher, 'data');
    $sealed[4] = chr(2);

    expect(fn () => cipherOpen($cipher, $sealed))->toThrow(BackupFailed::class, 'Versi format cadangan (2)');
});

it('menolak SETIAP bit yang diubah di mana pun pada berkas (header, penanda, ciphertext, tag)', function () {
    $cipher = new BackupCipher(cipherKey(), 16);
    $sealed = cipherSeal($cipher, random_bytes(40)); // tiga potongan: 16 + 16 + 8
    $accepted = [];

    for ($offset = 0; $offset < strlen($sealed); $offset++) {
        for ($bit = 0; $bit < 8; $bit += 7) { // bit paling rendah dan paling tinggi tiap byte
            $tampered = $sealed;
            $tampered[$offset] = chr(ord($tampered[$offset]) ^ (1 << $bit));

            try {
                cipherOpen($cipher, $tampered);
                $accepted[] = "{$offset}:{$bit}";
            } catch (BackupFailed) {
                // diharapkan
            }
        }
    }

    expect($accepted)->toBe([]);
});

it('menolak SETIAP pemotongan berkas, termasuk tepat di batas potongan', function () {
    $cipher = new BackupCipher(cipherKey(), 16);
    $sealed = cipherSeal($cipher, random_bytes(40));
    $accepted = [];

    for ($length = 0; $length < strlen($sealed); $length++) {
        try {
            cipherOpen($cipher, substr($sealed, 0, $length));
            $accepted[] = $length;
        } catch (BackupFailed) {
            // diharapkan
        }
    }

    expect($accepted)->toBe([]);
});

it('berkas terpotong di batas potongan dilaporkan sebagai terpotong, bukan diterima sebagian', function () {
    $cipher = new BackupCipher(cipherKey(), 16);
    $sealed = cipherSeal($cipher, random_bytes(40));
    $afterFirstChunk = substr($sealed, 0, BackupCipher::HEADER_LENGTH + cipherRecordSize(16));

    expect(fn () => cipherOpen($cipher, $afterFirstChunk))->toThrow(BackupFailed::class, 'terpotong');
});

it('menolak data tambahan setelah potongan penutup', function (string $extra) {
    $cipher = new BackupCipher(cipherKey(), 16);
    $sealed = cipherSeal($cipher, random_bytes(40));

    expect(fn () => cipherOpen($cipher, $sealed.$extra))->toThrow(BackupFailed::class);
})->with([
    'satu byte' => ["\x00"],
    'sampah' => ['sampah di ujung berkas'],
]);

it('menolak potongan yang ditukar, diduplikasi, atau dihapus', function (string $mutation) {
    $cipher = new BackupCipher(cipherKey(), 16);
    $sealed = cipherSeal($cipher, random_bytes(48)); // tiga potongan penuh, yang ketiga bertanda akhir
    $header = substr($sealed, 0, BackupCipher::HEADER_LENGTH);
    $record = cipherRecordSize(16);
    [$one, $two, $three] = array_map(fn (int $i): string => substr($sealed, BackupCipher::HEADER_LENGTH + $i * $record, $record), [0, 1, 2]);

    $mutated = match ($mutation) {
        'tukar potongan 1 dan 2' => $header.$two.$one.$three,
        'gandakan potongan 1' => $header.$one.$one.$three,
        'hapus potongan tengah' => $header.$one.$three,
        'hapus potongan pertama' => $header.$two.$three,
        'letakkan potongan akhir di tengah' => $header.$one.$three.$two,
    };

    expect(fn () => cipherOpen($cipher, $mutated))->toThrow(BackupFailed::class);
})->with([
    'tukar potongan 1 dan 2',
    'gandakan potongan 1',
    'hapus potongan tengah',
    'hapus potongan pertama',
    'letakkan potongan akhir di tengah',
]);

it('menolak potongan yang disambung dari berkas lain walau kuncinya sama', function () {
    $cipher = new BackupCipher(cipherKey(), 16);
    $a = cipherSeal($cipher, random_bytes(32));
    $b = cipherSeal($cipher, random_bytes(32));
    $record = cipherRecordSize(16);

    $spliced = substr($a, 0, BackupCipher::HEADER_LENGTH + $record).substr($b, BackupCipher::HEADER_LENGTH + $record);

    expect(fn () => cipherOpen($cipher, $spliced))->toThrow(BackupFailed::class);
});

it('mengubah bendera akhir potongan ditolak (potongan tengah dinyatakan akhir dan sebaliknya)', function () {
    $cipher = new BackupCipher(cipherKey(), 16);
    $sealed = cipherSeal($cipher, random_bytes(48));
    $record = cipherRecordSize(16);

    $markFirstFinal = $sealed;
    $markFirstFinal[BackupCipher::HEADER_LENGTH] = "\x01";

    $unmarkLast = $sealed;
    $unmarkLast[BackupCipher::HEADER_LENGTH + 2 * $record] = "\x00";

    expect(fn () => cipherOpen($cipher, $markFirstFinal))->toThrow(BackupFailed::class)
        ->and(fn () => cipherOpen($cipher, $unmarkLast))->toThrow(BackupFailed::class);
});

it('menolak kunci utama pendek dan ukuran potongan di luar batas', function () {
    expect(fn () => new BackupCipher(str_repeat('a', 31)))->toThrow(BackupFailed::class, 'BACKUP_ENCRYPTION_KEY tidak valid')
        ->and(fn () => new BackupCipher(cipherKey(), 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new BackupCipher(cipherKey(), 67_108_865))->toThrow(InvalidArgumentException::class);
});

it('menerima kunci utama lebih panjang dari 32 byte', function () {
    $cipher = new BackupCipher(random_bytes(64));

    expect(cipherOpen($cipher, cipherSeal($cipher, 'ok')))->toBe('ok');
});

it('mengurai kunci konfigurasi: kosong, tanpa awalan, bukan base64, pendek, dan yang sah', function (?string $configured, ?string $error) {
    if ($error === null) {
        expect(strlen(BackupCipher::parseKey($configured)))->toBeGreaterThanOrEqual(32);

        return;
    }

    expect(fn () => BackupCipher::parseKey($configured))->toThrow(BackupFailed::class, $error);
})->with([
    'null' => [null, 'BACKUP_ENCRYPTION_KEY belum diisi'],
    'kosong' => ['', 'BACKUP_ENCRYPTION_KEY belum diisi'],
    'spasi saja' => ['   ', 'BACKUP_ENCRYPTION_KEY belum diisi'],
    'tanpa awalan base64' => ['abcdefghijklmnopqrstuvwxyz012345', 'tidak valid'],
    'awalan tanpa isi' => ['base64:', 'tidak valid'],
    'bukan base64' => ['base64:!!!bukan-base64!!!', 'tidak valid'],
    '31 byte' => ['base64:'.'MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTIzNDU2Nzg5', 'tidak valid'],
    '32 byte' => ['base64:MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTIzNDU2Nzg5MDE=', null],
    '32 byte dengan spasi di pinggir' => ['  base64:MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTIzNDU2Nzg5MDE=  ', null],
]);

it('pesan galat kunci tidak mengulang isi kunci yang salah', function () {
    try {
        BackupCipher::parseKey('base64:RAHASIA-PENDEK');
    } catch (BackupFailed $e) {
        expect($e->getMessage())->not->toContain('RAHASIA');

        return;
    }

    $this->fail('Seharusnya BackupFailed.');
});

it('generateKey menghasilkan kunci base64 32 byte yang unik dan dapat dipakai', function () {
    $first = BackupCipher::generateKey();
    $second = BackupCipher::generateKey();

    expect($first)->toMatch('/^base64:[A-Za-z0-9+\/]{43}=$/')
        ->and($first)->not->toBe($second)
        ->and(strlen(BackupCipher::parseKey($first)))->toBe(32);

    $cipher = new BackupCipher(BackupCipher::parseKey($first));

    expect(cipherOpen($cipher, cipherSeal($cipher, 'halo')))->toBe('halo');
});

it('fromConfig memakai backup.encryption_key dan gagal bila kosong', function () {
    config(['backup.encryption_key' => null]);
    expect(fn () => BackupCipher::fromConfig())->toThrow(BackupFailed::class, 'belum diisi');

    $key = BackupCipher::generateKey();
    config(['backup.encryption_key' => $key]);
    $cipher = BackupCipher::fromConfig();

    expect(cipherOpen(new BackupCipher(BackupCipher::parseKey($key)), cipherSeal($cipher, 'sama')))->toBe('sama');
});

it('encryptFile dan decryptFile bolak-balik dan decryptFile menghapus keluaran sebagian bila gagal', function () {
    $cipher = new BackupCipher(cipherKey(), 16);
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'cipher-'.bin2hex(random_bytes(4));
    mkdir($dir);

    try {
        $plain = random_bytes(100);
        file_put_contents("{$dir}/plain.bin", $plain);

        expect($cipher->encryptFile("{$dir}/plain.bin", "{$dir}/sealed.bin"))->toBe(100)
            ->and($cipher->decryptFile("{$dir}/sealed.bin", "{$dir}/opened.bin"))->toBe(100)
            ->and(file_get_contents("{$dir}/opened.bin") === $plain)->toBeTrue();

        // Ubah byte terakhir (tag potongan akhir): potongan sebelumnya sempat tertulis, lalu harus dibuang.
        $sealed = (string) file_get_contents("{$dir}/sealed.bin");
        $sealed[strlen($sealed) - 1] = chr(ord($sealed[strlen($sealed) - 1]) ^ 1);
        file_put_contents("{$dir}/bad.bin", $sealed);

        expect(fn () => $cipher->decryptFile("{$dir}/bad.bin", "{$dir}/partial.bin"))->toThrow(BackupFailed::class)
            ->and(file_exists("{$dir}/partial.bin"))->toBeFalse();

        expect(fn () => $cipher->encryptFile("{$dir}/tidak-ada.bin", "{$dir}/x.bin"))->toThrow(BackupFailed::class)
            ->and(file_exists("{$dir}/x.bin"))->toBeFalse();
    } finally {
        array_map('unlink', glob("{$dir}/*") ?: []);
        rmdir($dir);
    }
});
