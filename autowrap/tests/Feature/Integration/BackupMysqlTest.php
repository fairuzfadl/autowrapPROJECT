<?php

use App\Exceptions\BackupFailed;
use App\Services\Backup\MysqldumpDumper;
use App\Services\BackupService;
use App\Support\Backup\BackupCipher;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Unit\Support\Backup\BackupTestKit;

/*
 * Jalur cadangan dengan mysqldump dan mysql SUNGGUHAN (T-411): dump -> gzip -> enkripsi -> disk -> pemeriksaan -> pulihkan
 * ke basis data lain, lalu bandingkan isinya baris demi baris. Seluruhnya memakai basis data sementara
 * (autowrap317_bkt_*) yang dibuat lewat koneksi PDO terpisah dan dibuang sesudahnya, sehingga basis data tes
 * (autowrap317_test, yang dibungkus transaksi RefreshDatabase) tidak tersentuh dan tidak terkena DDL.
 *
 * Dilewati otomatis bila mysqldump/mysql tidak ditemukan atau akun basis data tidak boleh membuat basis data.
 */

beforeEach(function () {
    if (! backupMysqlAvailable()) {
        $this->markTestSkipped('mysqldump/mysql tidak ditemukan, atau akun basis data tidak boleh membuat basis data.');
    }

    $this->travelTo(jakarta('2026-12-08 02:00:00'));

    $this->tempBase = BackupTestKit::scratchDir();
    $this->suffix = bin2hex(random_bytes(4));
    $this->src = "autowrap317_bkt_src_{$this->suffix}";
    $this->dst = "autowrap317_bkt_dst_{$this->suffix}";
    $this->user = "bkt_{$this->suffix}";
    $this->admin = backupMysqlAdmin();

    config([
        'backup.encryption_key' => BackupCipher::generateKey(),
        'backup.disk' => 'backups',
        'backup.offsite_disk' => 'backups_offsite',
        'backup.directory' => 'database',
        'backup.temp_directory' => $this->tempBase,
    ]);

    Storage::fake('backups');
    Storage::fake('backups_offsite');
});

afterEach(function () {
    if (isset($this->admin)) {
        $this->admin->exec("DROP USER IF EXISTS '{$this->user}'@'127.0.0.1'");
        $this->admin->exec("DROP DATABASE IF EXISTS `{$this->src}`");
        $this->admin->exec("DROP DATABASE IF EXISTS `{$this->dst}`");
    }

    if (isset($this->tempBase)) {
        BackupTestKit::removeDir($this->tempBase);
    }
});

function backupMysqlRuns(string $binary): bool
{
    try {
        return (new Process([$binary, '--version']))->setTimeout(15)->run() === 0;
    } catch (Throwable) {
        return false;
    }
}

function backupMysqlAvailable(): bool
{
    foreach (['backup.mysqldump_path', 'backup.mysql_path'] as $key) {
        $binary = (string) config($key);
        $isPath = str_contains($binary, '/') || str_contains($binary, '\\');

        if ($isPath ? ! is_file($binary) : ! backupMysqlRuns($binary)) {
            return false;
        }
    }

    try {
        backupMysqlAdmin()->query('SELECT 1');

        return true;
    } catch (Throwable) {
        return false;
    }
}

/** Koneksi PDO terpisah dari koneksi aplikasi (DDL di sini tidak mengganggu transaksi tes). */
function backupMysqlAdmin(): PDO
{
    $c = config('database.connections.mysql');

    return new PDO(
        sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], $c['port']),
        $c['username'],
        (string) ($c['password'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => true],
    );
}

function backupMysqlDumper(string $database, array $connection = [], ?string $options = null, ?string $dumpPath = null): MysqldumpDumper
{
    return new MysqldumpDumper(
        array_merge(config('database.connections.mysql'), ['database' => $database], $connection),
        $dumpPath ?? (string) config('backup.mysqldump_path'),
        (string) config('backup.mysql_path'),
        MysqldumpDumper::parseOptions($options ?? (string) config('backup.mysqldump_options')),
        120,
        (string) config('backup.temp_directory'),
    );
}

function backupMysqlService(MysqldumpDumper $dumper): BackupService
{
    return new BackupService($dumper, app(FilesystemFactory::class));
}

/**
 * Basis data sumber berisi data yang sengaja "jahat": Unicode/emoji, tanda kutip dan garis miring terbalik, baris baru,
 * NULL versus string kosong, desimal besar, biner dengan byte nol, teks 100 KB, kolom tergenerasi, kunci asing, trigger.
 */
function backupMysqlSeed(PDO $admin, string $database): void
{
    $admin->exec("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $admin->exec("USE `{$database}`");

    $admin->exec('CREATE TABLE pelanggan (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        nama VARCHAR(100) NOT NULL,
        catatan MEDIUMTEXT NULL,
        saldo DECIMAL(12,2) NOT NULL DEFAULT 0,
        dibuat DATETIME NOT NULL,
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        foto BLOB NULL,
        UNIQUE KEY uq_nama (nama)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $admin->exec('CREATE TABLE pesanan (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        pelanggan_id BIGINT UNSIGNED NOT NULL,
        total INT NOT NULL,
        jam_mulai DATETIME NOT NULL,
        durasi_menit INT NOT NULL,
        jam_selesai DATETIME GENERATED ALWAYS AS (DATE_ADD(jam_mulai, INTERVAL durasi_menit MINUTE)) STORED,
        CONSTRAINT fk_pesanan_pelanggan FOREIGN KEY (pelanggan_id) REFERENCES pelanggan (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $admin->exec('CREATE TRIGGER trg_pelanggan_rapikan BEFORE INSERT ON pelanggan FOR EACH ROW SET NEW.nama = TRIM(NEW.nama)');

    $binary = '';

    for ($i = 0; $i < 256; $i++) {
        $binary .= chr($i);
    }

    $rows = [
        ['Budi Santoso', null, '1500000.50', '2026-12-08 02:00:00', 1, null],
        ["O'Reilly \\ \"Tuan\" `x`", "baris satu\nbaris dua\r\nbaris tiga\ttab \\n bukan baris baru", '0.00', '2026-12-08 02:00:01', 0, $binary],
        ["Siti Nurhaliza \u{1F600} \u{00F1} \u{00E9} \u{6F22}\u{5B57}", str_repeat('lorem ipsum dolor ', 6000), '9999999999.99', '2026-01-01 00:00:00', 1, null],
        ['Kosong', '', '0.01', '2026-12-31 23:59:59', 1, ''],
    ];

    for ($i = 1; $i <= 200; $i++) {
        $rows[] = ["Pelanggan {$i}", "catatan {$i}", (string) ($i * 1000).'.25', '2026-11-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT).' 10:00:00', $i % 2, null];
    }

    $insert = $admin->prepare('INSERT INTO pelanggan (nama, catatan, saldo, dibuat, aktif, foto) VALUES (?, ?, ?, ?, ?, ?)');

    foreach ($rows as $row) {
        $insert->bindValue(1, $row[0]);
        $insert->bindValue(2, $row[1], $row[1] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $insert->bindValue(3, $row[2]);
        $insert->bindValue(4, $row[3]);
        $insert->bindValue(5, $row[4], PDO::PARAM_INT);
        $insert->bindValue(6, $row[5], $row[5] === null ? PDO::PARAM_NULL : PDO::PARAM_LOB);
        $insert->execute();
    }

    $order = $admin->prepare('INSERT INTO pesanan (pelanggan_id, total, jam_mulai, durasi_menit) VALUES (?, ?, ?, ?)');

    for ($i = 1; $i <= 150; $i++) {
        $order->execute([$i, $i * 50_000, '2026-12-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT).' 09:30:00', 30 * (1 + $i % 6)]);
    }
}

/**
 * @return array<string, mixed>
 */
function backupMysqlSnapshot(PDO $admin, string $database): array
{
    $snapshot = ['tables' => $admin->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$database}' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN)];

    foreach (['pelanggan', 'pesanan'] as $table) {
        $snapshot[$table] = $admin->query("SELECT * FROM `{$database}`.`{$table}` ORDER BY id")->fetchAll();
    }

    $snapshot['trigger'] = $admin->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = '{$database}'")->fetchAll(PDO::FETCH_COLUMN);
    $snapshot['auto_increment'] = $admin->query("SELECT TABLE_NAME, AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$database}' ORDER BY TABLE_NAME")->fetchAll();
    $snapshot['fk'] = $admin->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = '{$database}' AND CONSTRAINT_TYPE = 'FOREIGN KEY'")->fetchAll(PDO::FETCH_COLUMN);

    return $snapshot;
}

// ---------------------------------------------------------------------------------------------------------------
// mysqldump dan mysql sungguhan
// ---------------------------------------------------------------------------------------------------------------

it('dump lalu pulihkan mengembalikan basis data persis sama (Unicode, biner, NULL, tergenerasi, FK, trigger)', function () {
    backupMysqlSeed($this->admin, $this->src);
    $dumper = backupMysqlDumper($this->src);
    $file = $this->tempBase.DIRECTORY_SEPARATOR.'dump.sql';

    $dumper->dump($file);
    $sql = (string) file_get_contents($file);

    expect($sql)->toContain('CREATE TABLE `pelanggan`')
        ->toContain('CREATE TABLE `pesanan`')
        ->toContain('-- Dump completed on')
        ->and(str_contains($sql, "\r\n"))->toBeFalse() // baris baru LF (bukan CRLF seperti keluaran standar Windows)
        ->and($dumper->database())->toBe($this->src);

    $dumper->restore($file, $this->dst, create: true);

    expect(backupMysqlSnapshot($this->admin, $this->dst) === backupMysqlSnapshot($this->admin, $this->src))->toBeTrue();

    $snapshot = backupMysqlSnapshot($this->admin, $this->dst);

    expect($snapshot['tables'])->toBe(['pelanggan', 'pesanan'])
        ->and($snapshot['pelanggan'])->toHaveCount(204)
        ->and($snapshot['pesanan'])->toHaveCount(150)
        ->and($snapshot['trigger'])->toBe(['trg_pelanggan_rapikan'])
        ->and($snapshot['fk'])->toBe(['fk_pesanan_pelanggan'])
        ->and($snapshot['pelanggan'][1]['foto'])->toBe(implode('', array_map('chr', range(0, 255))))
        ->and($snapshot['pelanggan'][1]['nama'])->toBe("O'Reilly \\ \"Tuan\" `x`")
        ->and($snapshot['pelanggan'][2]['nama'])->toContain("\u{1F600}")
        ->and($snapshot['pelanggan'][3]['catatan'])->toBe('')
        ->and($snapshot['pelanggan'][0]['catatan'])->toBeNull();
});

it('pemulihan menimpa tabel yang bernama sama dan tidak menghapus tabel lain di basis data tujuan', function () {
    backupMysqlSeed($this->admin, $this->src);
    $dumper = backupMysqlDumper($this->src);
    $file = $this->tempBase.DIRECTORY_SEPARATOR.'dump.sql';
    $dumper->dump($file);

    $this->admin->exec("CREATE DATABASE `{$this->dst}`");
    $this->admin->exec("CREATE TABLE `{$this->dst}`.pelanggan (id INT PRIMARY KEY, nama VARCHAR(10))");
    $this->admin->exec("INSERT INTO `{$this->dst}`.pelanggan VALUES (1, 'lama')");
    $this->admin->exec("CREATE TABLE `{$this->dst}`.sisa (id INT PRIMARY KEY)");

    $dumper->restore($file, $this->dst, create: true); // CREATE DATABASE IF NOT EXISTS tidak merusak yang sudah ada

    $snapshot = backupMysqlSnapshot($this->admin, $this->dst);
    $source = backupMysqlSnapshot($this->admin, $this->src);

    expect($snapshot['pelanggan'] === $source['pelanggan'])->toBeTrue()
        ->and($snapshot['tables'])->toBe(['pelanggan', 'pesanan', 'sisa']);
});

it('BackupService dengan mysqldump sungguhan: cadangan terenkripsi di dua disk, terverifikasi, dan pulih sama persis', function () {
    backupMysqlSeed($this->admin, $this->src);
    $service = backupMysqlService(backupMysqlDumper($this->src));

    $result = $service->run();

    expect($result->isComplete())->toBeTrue()
        ->and($result->verification->tables)->toBe(2)
        ->and($result->file->name)->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and(BackupTestKit::raw('backups', $result->file->path))->not->toContain('Budi Santoso')
        ->and($service->verify($result->offsite)->ok)->toBeTrue()
        ->and(glob($this->tempBase.DIRECTORY_SEPARATOR.'*'))->toBe([]);

    $restored = $service->restore($result->file, $this->dst, create: true);

    expect($restored->tables)->toBe(2)
        ->and(backupMysqlSnapshot($this->admin, $this->dst) === backupMysqlSnapshot($this->admin, $this->src))->toBeTrue()
        ->and(glob($this->tempBase.DIRECTORY_SEPARATOR.'*'))->toBe([]);
});

it('cadangan konsisten (--single-transaction): perubahan sesudah cadangan tidak ikut, pemulihan menghasilkan keadaan saat dump', function () {
    backupMysqlSeed($this->admin, $this->src);
    $service = backupMysqlService(backupMysqlDumper($this->src));
    $result = $service->run();

    $this->admin->exec("INSERT INTO `{$this->src}`.pelanggan (nama, saldo, dibuat) VALUES ('Sesudah Cadangan', 1, '2026-12-08 03:00:00')");
    $service->restore($result->file, $this->dst, create: true);

    $names = $this->admin->query("SELECT nama FROM `{$this->dst}`.pelanggan WHERE nama = 'Sesudah Cadangan'")->fetchAll();

    expect($names)->toBe([])
        ->and($this->admin->query("SELECT COUNT(*) FROM `{$this->dst}`.pelanggan")->fetchColumn())->toEqual(204);
});

it('akun basis data berhak terbatas dengan kata sandi berkarakter khusus dapat mencadangkan (SDD 4.1: akun berhak terbatas)', function () {
    backupMysqlSeed($this->admin, $this->src);
    $password = "p\"a\\ss #w;d' \$HOME \u{00E9}\u{1F512}=";

    $this->admin->exec("CREATE USER '{$this->user}'@'127.0.0.1' IDENTIFIED BY ".$this->admin->quote($password));
    $this->admin->exec("GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON `{$this->src}`.* TO '{$this->user}'@'127.0.0.1'");

    $dumper = backupMysqlDumper($this->src, ['username' => $this->user, 'password' => $password, 'host' => '127.0.0.1']);
    $service = backupMysqlService($dumper);

    $result = $service->run();

    // Pemulihan dijalankan akun penuh (root): akun cadangan sengaja tidak berhak atas basis data tujuan.
    backupMysqlService(backupMysqlDumper($this->src))->restore($result->file, $this->dst, create: true);

    expect($result->isComplete())->toBeTrue()
        ->and(backupMysqlSnapshot($this->admin, $this->dst)['pelanggan'] === backupMysqlSnapshot($this->admin, $this->src)['pelanggan'])->toBeTrue()
        ->and(glob($this->tempBase.DIRECTORY_SEPARATOR.'*'))->toBe([]); // berkas kredensial sementara sudah dibuang
});

it('kata sandi salah gagal dengan pesan jelas tanpa membocorkan kata sandi', function () {
    backupMysqlSeed($this->admin, $this->src);
    $this->admin->exec("CREATE USER '{$this->user}'@'127.0.0.1' IDENTIFIED BY 'sandi-yang-benar'");
    $this->admin->exec("GRANT SELECT ON `{$this->src}`.* TO '{$this->user}'@'127.0.0.1'");

    $dumper = backupMysqlDumper($this->src, ['username' => $this->user, 'password' => 'RAHASIA-salah-123']);

    try {
        $dumper->dump($this->tempBase.DIRECTORY_SEPARATOR.'dump.sql');
        $this->fail('Seharusnya BackupFailed.');
    } catch (BackupFailed $e) {
        expect($e->getMessage())->toStartWith('mysqldump gagal:')
            ->toContain('Access denied')
            ->not->toContain('RAHASIA-salah-123')
            ->not->toContain('sandi-yang-benar');
    }

    // Folder kerja dumper (berisi berkas kredensial sementara) sudah dibuang walau mysqldump gagal.
    expect(glob($this->tempBase.DIRECTORY_SEPARATOR.'run-*'))->toBe([]);
});

it('kata sandi yang kebetulan muncul di pesan galat MySQL disamarkan', function () {
    // Nama akun = kata sandi, dan MySQL menyebut nama akun di pesan "Access denied for user 'x'@..." .
    $secret = 'samaran_'.$this->suffix;
    $dumper = backupMysqlDumper($this->src, ['username' => $secret, 'password' => $secret]);

    try {
        $dumper->dump($this->tempBase.DIRECTORY_SEPARATOR.'dump.sql');
        $this->fail('Seharusnya BackupFailed.');
    } catch (BackupFailed $e) {
        expect($e->getMessage())->toContain('***')->not->toContain($secret);
    }
});

it('basis data yang tidak ada dan mysqldump yang tidak ditemukan dilaporkan jelas', function () {
    $dumper = backupMysqlDumper("autowrap317_bkt_tidak_ada_{$this->suffix}");

    expect(fn () => $dumper->dump($this->tempBase.DIRECTORY_SEPARATOR.'dump.sql'))
        ->toThrow(BackupFailed::class, 'Unknown database');

    $missing = backupMysqlDumper($this->src, dumpPath: $this->tempBase.DIRECTORY_SEPARATOR.'tidak-ada'.DIRECTORY_SEPARATOR.'mysqldump.exe');

    expect(fn () => $missing->dump($this->tempBase.DIRECTORY_SEPARATOR.'dump.sql'))
        ->toThrow(BackupFailed::class, 'BACKUP_MYSQLDUMP_PATH');
});

it('opsi --skip-comments membuang baris penutup sehingga cadangan ditolak (peringatan di config/backup.php)', function () {
    backupMysqlSeed($this->admin, $this->src);
    $service = backupMysqlService(backupMysqlDumper($this->src, options: '--single-transaction --skip-comments --no-tablespaces'));

    expect(fn () => $service->run())->toThrow(BackupFailed::class, 'Dump completed')
        ->and(BackupTestKit::names('backups'))->toBe([]);
});

// ---------------------------------------------------------------------------------------------------------------
// Pemulihan yang salah
// ---------------------------------------------------------------------------------------------------------------

it('restore menolak nama basis data yang berbahaya sebelum menjalankan apa pun', function (string $name) {
    $dumper = backupMysqlDumper($this->src);
    $file = $this->tempBase.DIRECTORY_SEPARATOR.'x.sql';
    file_put_contents($file, "SELECT 1;\n");

    expect(fn () => $dumper->restore($file, $name, create: true))->toThrow(BackupFailed::class, 'tidak valid')
        ->and(glob($this->tempBase.DIRECTORY_SEPARATOR.'*'))->toBe([$file]);
})->with([
    'sisipan SQL' => ['x`; DROP DATABASE mysql; --'],
    'tanda hubung' => ['a-b'],
    'kosong' => [''],
    'terlalu panjang' => [str_repeat('a', 65)],
]);

it('restore dengan SQL rusak atau berkas yang tidak ada gagal dengan pesan MySQL', function () {
    $dumper = backupMysqlDumper($this->src);
    $broken = $this->tempBase.DIRECTORY_SEPARATOR.'rusak.sql';
    file_put_contents($broken, "CREATE TABLE ini bukan sql yang benar;\n");

    expect(fn () => $dumper->restore($broken, $this->dst, create: true))->toThrow(BackupFailed::class, 'ERROR 1064')
        ->and(fn () => $dumper->restore($this->tempBase.DIRECTORY_SEPARATOR.'tidak-ada.sql', $this->dst))->toThrow(BackupFailed::class, 'tidak ditemukan');
});

// ---------------------------------------------------------------------------------------------------------------
// Konfigurasi
// ---------------------------------------------------------------------------------------------------------------

it('fromConfig memakai koneksi bawaan MySQL dan menolak koneksi lain', function () {
    expect(MysqldumpDumper::fromConfig()->database())->toBe(config('database.connections.mysql.database'));

    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
    ]);

    expect(fn () => MysqldumpDumper::fromConfig())->toThrow(BackupFailed::class, 'hanya mendukung MySQL');
});

it('parseOptions memecah opsi dan membuang yang bukan opsi agar tidak terbaca sebagai nama basis data', function () {
    expect(MysqldumpDumper::parseOptions('--single-transaction  --quick --max-allowed-packet=64M'))
        ->toBe(['--single-transaction', '--quick', '--max-allowed-packet=64M'])
        ->and(MysqldumpDumper::parseOptions("  --a \n --b\t-c  "))->toBe(['--a', '--b', '-c'])
        ->and(MysqldumpDumper::parseOptions('mysql.user --quick tabel'))->toBe(['--quick'])
        ->and(MysqldumpDumper::parseOptions(''))->toBe([]);
});

it('isValidDatabaseName menerima huruf, angka, garis bawah dan dolar sampai 64 karakter', function (string $name, bool $valid) {
    expect(MysqldumpDumper::isValidDatabaseName($name))->toBe($valid);
})->with([
    ['autowrap317', true],
    ['autowrap317_test', true],
    ['db$1', true],
    [str_repeat('a', 64), true],
    [str_repeat('a', 65), false],
    ['', false],
    ['a-b', false],
    ['a b', false],
    ['a.b', false],
    ['`a`', false],
    ["a\nb", false],
    ['a;b', false],
]);
