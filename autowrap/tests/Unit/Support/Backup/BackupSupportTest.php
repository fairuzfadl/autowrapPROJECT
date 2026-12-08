<?php

use App\Exceptions\BackupFailed;
use App\Support\Backup\BackupFile;
use App\Support\Backup\BackupResult;
use App\Support\Backup\BackupVerification;
use App\Support\Backup\BackupWorkspace;
use App\Support\Backup\DumpScanner;
use App\Support\Backup\Gzip;
use Carbon\CarbonImmutable;
use Tests\Unit\Support\Backup\BackupTestKit;

/*
 * Bagian kecil cadangan (T-411): penamaan dan pembacaan nama berkas, pemindai dump SQL, gzip bertahap, folder kerja
 * sementara, dan objek hasil.
 */

function backupScan(string $sql, int $chunk = 0): DumpScanner
{
    $scanner = new DumpScanner;

    foreach ($chunk > 0 ? str_split($sql, $chunk) : [$sql] as $piece) {
        $scanner->feed($piece);
    }

    $scanner->finish();

    return $scanner;
}

// ---------------------------------------------------------------------------------------------------------------
// BackupFile
// ---------------------------------------------------------------------------------------------------------------

it('membuat nama cadangan dari waktu Jakarta, termasuk urutan untuk waktu yang sama', function () {
    $at = jakarta('2026-12-08 02:00:00');

    expect(BackupFile::makeName($at))->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and(BackupFile::makeName($at, 2))->toBe('autowrap-20261208-020000-2.sql.gz.enc')
        ->and(BackupFile::makeName($at, 11))->toBe('autowrap-20261208-020000-11.sql.gz.enc');
});

it('nama cadangan memakai waktu Jakarta walau waktunya diberikan dalam UTC', function () {
    $utc = CarbonImmutable::parse('2026-12-07 19:00:00', 'UTC'); // = 08 Des 02.00 WIB

    expect(BackupFile::makeName($utc))->toBe('autowrap-20261208-020000.sql.gz.enc');
});

it('membaca waktu dan urutan dari nama berkas, di folder mana pun', function (string $path, string $created, int $sequence) {
    $file = BackupFile::fromPath('backups', $path, 1234);

    expect($file)->not->toBeNull()
        ->and($file->createdAt->format('Y-m-d H:i:s'))->toBe($created)
        ->and($file->createdAt->timezoneName)->toBe('Asia/Jakarta')
        ->and($file->sequence)->toBe($sequence)
        ->and($file->size)->toBe(1234)
        ->and($file->disk)->toBe('backups')
        ->and($file->path)->toBe($path)
        ->and($file->name)->toBe(basename($path));
})->with([
    'nama saja' => ['autowrap-20261208-020000.sql.gz.enc', '2026-12-08 02:00:00', 1],
    'dalam folder' => ['database/autowrap-20261231-235959.sql.gz.enc', '2026-12-31 23:59:59', 1],
    'urutan 2' => ['database/autowrap-20261208-020000-2.sql.gz.enc', '2026-12-08 02:00:00', 2],
    'jalur Windows' => ['database\\autowrap-20270101-000000.sql.gz.enc', '2027-01-01 00:00:00', 1],
    '29 Februari kabisat' => ['autowrap-20280229-120000.sql.gz.enc', '2028-02-29 12:00:00', 1],
]);

it('menolak nama yang bukan nama cadangan atau bertanggal mustahil', function (string $path) {
    expect(BackupFile::fromPath('backups', $path, 1))->toBeNull();
})->with([
    'bulan 13' => ['autowrap-20261340-020000.sql.gz.enc'],
    'tanggal 31 November' => ['autowrap-20261131-020000.sql.gz.enc'],
    '29 Februari bukan kabisat' => ['autowrap-20270229-020000.sql.gz.enc'],
    'jam 25' => ['autowrap-20261208-250000.sql.gz.enc'],
    'menit 60' => ['autowrap-20261208-026000.sql.gz.enc'],
    'tanpa .enc' => ['autowrap-20261208-020000.sql.gz'],
    'berkas sisa .part' => ['autowrap-20261208-020000.sql.gz.enc.part'],
    'awalan lain' => ['backup-20261208-020000.sql.gz.enc'],
    'awalan tambahan' => ['xautowrap-20261208-020000.sql.gz.enc'],
    'berkas lain' => ['catatan.txt'],
    'kosong' => [''],
    'urutan bukan angka' => ['autowrap-20261208-020000-x.sql.gz.enc'],
]);

it('humanSize memformat ukuran dengan koma desimal Indonesia', function (int $bytes, string $label) {
    expect(BackupFile::humanSize($bytes))->toBe($label);
})->with([
    [0, '0 B'],
    [1023, '1023 B'],
    [1024, '1,0 KB'],
    [8303, '8,1 KB'],
    [10_240, '10 KB'],
    [1_048_575, '1.024 KB'],
    [1_048_576, '1,0 MB'],
    [12_900_000, '12,3 MB'],
    [1_073_741_824, '1,00 GB'],
]);

it('BackupFile.toArray memuat semua kolom dengan waktu Jakarta', function () {
    $file = BackupFile::fromPath('backups', 'database/autowrap-20261208-020000.sql.gz.enc', 8303);

    expect($file->toArray())->toBe([
        'disk' => 'backups',
        'path' => 'database/autowrap-20261208-020000.sql.gz.enc',
        'name' => 'autowrap-20261208-020000.sql.gz.enc',
        'size' => 8303,
        'size_label' => '8,1 KB',
        'created_at' => '2026-12-08 02:00:00',
        'sequence' => 1,
    ]);
});

// ---------------------------------------------------------------------------------------------------------------
// DumpScanner
// ---------------------------------------------------------------------------------------------------------------

it('menghitung tabel dan mengenali baris penutup walau dump masuk sepotong-sepotong', function (int $chunk) {
    $sql = "-- MySQL dump\nCREATE TABLE `a` (\n  `id` int\n);\nINSERT INTO `a` VALUES (1);\nCREATE TABLE `b` (\n  `id` int\n);\n\n-- Dump completed on 2026-12-08  2:00:01\n";

    $scanner = backupScan($sql, $chunk);

    expect($scanner->tables())->toBe(2)
        ->and($scanner->completed())->toBeTrue()
        ->and($scanner->bytes())->toBe(strlen($sql));
})->with([
    'sekali masuk' => [0],
    'satu byte' => [1],
    'tiga byte' => [3],
    'tujuh byte' => [7],
    'seratus byte' => [100],
]);

it('dump tanpa baris penutup tidak dianggap lengkap', function (string $sql) {
    expect(backupScan($sql)->completed())->toBeFalse();
})->with([
    'terpotong di tengah' => ["CREATE TABLE `a` (\n  `id` int\n"],
    'kosong' => [''],
    'tanpa penutup' => ["CREATE TABLE `a` (\n  `id` int\n);\nINSERT INTO `a` VALUES (1);\n"],
    'penutup palsu di tengah data' => ["-- Dump completed on 2026-12-08  2:00:01\nINSERT INTO `a` VALUES (1);\n"],
    'penutup tidak di awal baris' => ["INSERT INTO `a` VALUES ('-- Dump completed on 2026-12-08  2:00:01');\n"],
    'penutup terpotong' => ["CREATE TABLE `a` (`id` int);\n-- Dump comple"],
]);

it('baris penutup boleh diikuti baris kosong dan CRLF', function (string $ending) {
    $scanner = backupScan("CREATE TABLE `a` (`id` int);\n-- Dump completed on 2026-12-08  2:00:01".$ending);

    expect($scanner->completed())->toBeTrue()->and($scanner->tables())->toBe(1);
})->with([
    'tanpa baris baru' => [''],
    'satu baris baru' => ["\n"],
    'baris kosong' => ["\n\n"],
    'CRLF' => ["\r\n"],
]);

it('hanya CREATE TABLE di awal baris yang dihitung sebagai tabel', function () {
    $sql = "CREATE TABLE `a` (`id` int);\n"
        ."INSERT INTO `a` VALUES ('CREATE TABLE `palsu`');\n"
        ."  CREATE TABLE `menjorok` (`id` int);\n"
        ."-- CREATE TABLE `komentar`\n"
        ."create table `huruf_kecil` (`id` int);\n"
        .'CREATE TABLE `tanpa_baris_baru_di_akhir` (`id` int)';

    expect(backupScan($sql)->tables())->toBe(2);
});

it('pemindai tahan dipanggil finish() berulang kali dan tidak menghitung ganda', function () {
    $scanner = new DumpScanner;
    $scanner->feed('CREATE TABLE `a` (`id` int)');
    $scanner->finish();
    $scanner->finish();

    expect($scanner->tables())->toBe(1);
});

// ---------------------------------------------------------------------------------------------------------------
// Gzip
// ---------------------------------------------------------------------------------------------------------------

it('mampat lalu bentang kembali isi yang sama dan hasilnya gzip standar', function (int $length) {
    $dir = BackupTestKit::scratchDir();

    try {
        $plain = $length === 0 ? '' : str_repeat('INSERT INTO `t` VALUES (1,\'abc\');'."\n", intdiv($length, 36) + 1).random_bytes(min($length, 5000));
        file_put_contents("{$dir}/in.sql", $plain);

        $size = Gzip::compress("{$dir}/in.sql", "{$dir}/out.gz");
        $chunks = [];
        $total = Gzip::expand("{$dir}/out.gz", function (string $chunk) use (&$chunks): void {
            $chunks[] = $chunk;
        });

        expect($size)->toBe(filesize("{$dir}/out.gz"))
            ->and(implode('', $chunks) === $plain)->toBeTrue()
            ->and($total)->toBe(strlen($plain))
            ->and(gzdecode((string) file_get_contents("{$dir}/out.gz")) === $plain)->toBeTrue();
    } finally {
        BackupTestKit::removeDir($dir);
    }
})->with([
    'kosong' => [0],
    'kecil' => [100],
    'sedang' => [100_000],
    'lebih dari satu potongan baca' => [900_000],
]);

it('bentang menolak gzip rusak, terpotong, atau bukan gzip', function (string $case) {
    $dir = BackupTestKit::scratchDir();

    try {
        file_put_contents("{$dir}/in.sql", str_repeat("CREATE TABLE `a` (`id` int);\n", 5000));
        Gzip::compress("{$dir}/in.sql", "{$dir}/good.gz");
        $good = (string) file_get_contents("{$dir}/good.gz");

        $bad = match ($case) {
            'terpotong di akhir' => substr($good, 0, -8),
            'terpotong sedikit' => substr($good, 0, -1),
            'terpotong di tengah' => substr($good, 0, intdiv(strlen($good), 2)),
            'CRC rusak' => substr($good, 0, -8).chr(ord($good[strlen($good) - 8]) ^ 0xFF).substr($good, -7),
            'bukan gzip' => 'ini teks biasa, bukan gzip sama sekali',
            'kosong' => '',
        };

        file_put_contents("{$dir}/bad.gz", $bad);

        expect(fn () => Gzip::expand("{$dir}/bad.gz", fn (string $chunk) => null))->toThrow(BackupFailed::class);
    } finally {
        BackupTestKit::removeDir($dir);
    }
})->with([
    'terpotong di akhir',
    'terpotong sedikit',
    'terpotong di tengah',
    'CRC rusak',
    'bukan gzip',
    'kosong',
]);

it('mampat dan bentang gagal dengan BackupFailed untuk berkas yang tidak ada', function () {
    $dir = BackupTestKit::scratchDir();

    try {
        expect(fn () => Gzip::compress("{$dir}/tidak-ada.sql", "{$dir}/x.gz"))->toThrow(BackupFailed::class)
            ->and(fn () => Gzip::expand("{$dir}/tidak-ada.gz", fn (string $chunk) => null))->toThrow(BackupFailed::class);
    } finally {
        BackupTestKit::removeDir($dir);
    }
});

// ---------------------------------------------------------------------------------------------------------------
// BackupWorkspace
// ---------------------------------------------------------------------------------------------------------------

it('folder kerja dibuat unik, dapat diisi, dan dispose menghapus semuanya (idempoten)', function () {
    $base = BackupTestKit::scratchDir();

    try {
        $first = BackupWorkspace::create($base);
        $second = BackupWorkspace::create($base);

        expect($first->directory())->not->toBe($second->directory())
            ->and(is_dir($first->directory()))->toBeTrue()
            ->and(basename($first->directory()))->toStartWith('run-');

        file_put_contents($first->path('dump.sql'), 'SELECT 1;');
        mkdir($first->path('dalam'));
        file_put_contents($first->path('dalam/lagi.txt'), 'x');

        $first->dispose();
        $first->dispose();

        expect(is_dir($first->directory()))->toBeFalse()
            ->and(is_dir($second->directory()))->toBeTrue();

        $second->dispose();
    } finally {
        BackupTestKit::removeDir($base);
    }
});

it('folder dasar dibuat bila belum ada', function () {
    $base = BackupTestKit::scratchDir();
    $nested = $base.DIRECTORY_SEPARATOR.'belum'.DIRECTORY_SEPARATOR.'ada';

    try {
        $workspace = BackupWorkspace::create($nested);

        expect(is_dir($nested))->toBeTrue();

        $workspace->dispose();
    } finally {
        BackupTestKit::removeDir($base);
    }
});

it('purgeStale hanya membuang folder run-* yang sudah lama dan tidak menyentuh yang lain', function () {
    $base = BackupTestKit::scratchDir();
    $now = time();

    try {
        $old = $base.DIRECTORY_SEPARATOR.'run-old';
        $young = $base.DIRECTORY_SEPARATOR.'run-young';
        $foreign = $base.DIRECTORY_SEPARATOR.'catatan-penting';

        foreach ([$old, $young, $foreign] as $dir) {
            mkdir($dir);
            file_put_contents($dir.DIRECTORY_SEPARATOR.'isi.txt', 'x');
        }

        file_put_contents($base.DIRECTORY_SEPARATOR.'run-berkas.txt', 'bukan folder');

        touch($old, $now - BackupWorkspace::STALE_AFTER_SECONDS - 60);
        touch($foreign, $now - 10 * BackupWorkspace::STALE_AFTER_SECONDS);

        expect(BackupWorkspace::purgeStale($base, $now))->toBe(1)
            ->and(is_dir($old))->toBeFalse()
            ->and(is_dir($young))->toBeTrue()
            ->and(is_dir($foreign))->toBeTrue()
            ->and(file_exists($base.DIRECTORY_SEPARATOR.'run-berkas.txt'))->toBeTrue();
    } finally {
        BackupTestKit::removeDir($base);
    }
});

it('purgeStale pada folder yang belum ada tidak melakukan apa-apa', function () {
    expect(BackupWorkspace::purgeStale(sys_get_temp_dir().DIRECTORY_SEPARATOR.'tidak-ada-'.bin2hex(random_bytes(4))))->toBe(0);
});

// ---------------------------------------------------------------------------------------------------------------
// Hasil
// ---------------------------------------------------------------------------------------------------------------

function backupFixtureResult(?BackupFile $offsite, array $warnings): BackupResult
{
    $file = BackupFile::fromPath('backups', 'database/autowrap-20261208-020000.sql.gz.enc', 8303);

    return new BackupResult(
        file: $file,
        offsite: $offsite,
        verification: BackupVerification::passed(31, 51_882, 8303),
        sqlBytes: 51_882,
        durationMs: 812,
        pruned: ['backups:autowrap-20261120-020000.sql.gz.enc'],
        warnings: $warnings,
        startedAt: jakarta('2026-12-08 02:00:00'),
    );
}

it('hasil lengkap hanya bila salinan offsite ada dan tanpa peringatan', function () {
    $file = BackupFile::fromPath('backups_offsite', 'database/autowrap-20261208-020000.sql.gz.enc', 8303);

    expect(backupFixtureResult($file, [])->isComplete())->toBeTrue()
        ->and(backupFixtureResult(null, [])->isComplete())->toBeFalse()
        ->and(backupFixtureResult($file, ['pembersihan gagal'])->isComplete())->toBeFalse()
        ->and(backupFixtureResult($file, ['pembersihan gagal'])->hasWarnings())->toBeTrue()
        ->and(backupFixtureResult($file, [])->hasWarnings())->toBeFalse();
});

it('hasil dan verifikasi dapat dijadikan larik untuk log', function () {
    $file = BackupFile::fromPath('backups_offsite', 'database/autowrap-20261208-020000.sql.gz.enc', 8303);
    $array = backupFixtureResult($file, [])->toArray();

    expect($array['file']['name'])->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and($array['offsite']['disk'])->toBe('backups_offsite')
        ->and($array['tables'])->toBe(31)
        ->and($array['sql_bytes'])->toBe(51_882)
        ->and($array['duration_ms'])->toBe(812)
        ->and($array['pruned'])->toBe(['backups:autowrap-20261120-020000.sql.gz.enc'])
        ->and($array['started_at'])->toBe('2026-12-08 02:00:00')
        ->and($array['complete'])->toBeTrue()
        ->and(BackupVerification::failed('rusak', 10)->toArray())->toBe(['ok' => false, 'problem' => 'rusak', 'tables' => 0, 'sql_bytes' => 0, 'file_bytes' => 10])
        ->and(BackupVerification::passed(3, 100, 40)->toArray())->toBe(['ok' => true, 'problem' => null, 'tables' => 3, 'sql_bytes' => 100, 'file_bytes' => 40]);
});
