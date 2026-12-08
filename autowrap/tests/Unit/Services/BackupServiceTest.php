<?php

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;
use App\Services\BackupService;
use App\Support\Backup\BackupCipher;
use App\Support\Backup\BackupFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Unit\Support\Backup\BackupTestKit;
use Tests\Unit\Support\Backup\FakeDatabaseDumper;

/*
 * BackupService (T-411, NFR-05, SDD 3.10.11 BackupJob): dump -> gzip -> AES-256-GCM -> disk utama (+ pemeriksaan ulang)
 * -> salinan offsite (+ pemeriksaan) -> retensi. Memakai dumper palsu dan disk Storage::fake; jalur mysqldump/mysql
 * sungguhan ada di tests/Feature/Integration/BackupMysqlTest.php.
 *
 * "Sekarang" dibekukan di Selasa 8 Des 2026 02.00 WIB.
 */

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-08 02:00:00'));

    $this->tempBase = BackupTestKit::scratchDir();
    $this->dumper = new FakeDatabaseDumper;
    app()->instance(DatabaseDumper::class, $this->dumper);

    Storage::fake('backups');
    Storage::fake('backups_offsite');

    $this->key = BackupCipher::generateKey();
    $this->name = 'autowrap-20261208-020000.sql.gz.enc';

    config([
        'backup.encryption_key' => $this->key,
        'backup.disk' => 'backups',
        'backup.offsite_disk' => 'backups_offsite',
        'backup.directory' => 'database',
        'backup.retention_days' => 14,
        'backup.min_keep' => 3,
        'backup.temp_directory' => $this->tempBase,
    ]);
});

afterEach(function () {
    BackupTestKit::removeDir($this->tempBase);
});

/**
 * Ganti sebuah disk dengan disk yang berperilaku buruk dengan cara tertentu (dibangun di atas disk palsu yang sama).
 */
function backupServiceBreak(string $disk, string $behaviour): void
{
    $base = Storage::fake($disk);

    $broken = match ($behaviour) {
        'tulis gagal' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function writeStream($path, $resource, array $options = [])
            {
                throw new RuntimeException('disk penuh (simulasi)');
            }
        },
        'tulis ditolak' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function writeStream($path, $resource, array $options = [])
            {
                return false;
            }
        },
        'tulis rusak' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function writeStream($path, $resource, array $options = [])
            {
                $data = (string) stream_get_contents($resource);
                $data[60] = chr(ord($data[60]) ^ 0x01);

                return $this->put($path, $data);
            }
        },
        'ukuran salah' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function size($path)
            {
                return parent::size($path) + 1;
            }
        },
        'hapus gagal' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function delete($paths)
            {
                throw new RuntimeException('izin hapus ditolak (simulasi)');
            }
        },
        'daftar gagal' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function files($directory = null, $recursive = false)
            {
                throw new RuntimeException('penyimpanan tidak terjangkau (simulasi)');
            }
        },
        'baca gagal' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function readStream($path)
            {
                return false;
            }
        },
    };

    Storage::set($disk, $broken);
}

function backupServiceLeftovers(): array
{
    return glob(config('backup.temp_directory').DIRECTORY_SEPARATOR.'run-*') ?: [];
}

// ---------------------------------------------------------------------------------------------------------------
// run(): jalur sukses
// ---------------------------------------------------------------------------------------------------------------

it('run membuat cadangan terenkripsi di disk utama dan offsite dengan nama dari waktu Jakarta', function () {
    $result = app(BackupService::class)->run();

    expect($result->file->name)->toBe($this->name)
        ->and($result->file->disk)->toBe('backups')
        ->and($result->offsite->disk)->toBe('backups_offsite')
        ->and(BackupTestKit::names('backups'))->toBe([$this->name])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([$this->name])
        ->and($result->isComplete())->toBeTrue()
        ->and($result->warnings)->toBe([])
        ->and($result->pruned)->toBe([])
        ->and($result->verification->ok)->toBeTrue()
        ->and($result->verification->tables)->toBe(3)
        ->and($result->sqlBytes)->toBe(strlen($this->dumper->sql))
        ->and($result->file->size)->toBe(Storage::disk('backups')->size('database/'.$this->name))
        ->and($result->offsite->size)->toBe($result->file->size)
        ->and($result->durationMs)->toBeGreaterThanOrEqual(0)
        ->and($result->startedAt->format('Y-m-d H:i:s'))->toBe('2026-12-08 02:00:00')
        ->and($this->dumper->dumps)->toBe(1);
});

it('isi cadangan dapat dibuka kembali persis sama dengan kunci, di kedua disk, dan kedua salinan identik', function () {
    app(BackupService::class)->run();
    $path = 'database/'.$this->name;

    expect(BackupTestKit::open('backups', $path, $this->key))->toBe($this->dumper->sql)
        ->and(BackupTestKit::open('backups_offsite', $path, $this->key))->toBe($this->dumper->sql)
        ->and(BackupTestKit::raw('backups', $path) === BackupTestKit::raw('backups_offsite', $path))->toBeTrue();
});

it('berkas tersimpan terenkripsi: tidak memuat teks dump, bukan gzip, dan tidak dapat dibuka dengan kunci lain', function () {
    app(BackupService::class)->run();
    $raw = BackupTestKit::raw('backups', 'database/'.$this->name);

    expect(str_starts_with($raw, 'AWBK'))->toBeTrue()
        ->and(str_contains($raw, 'CREATE TABLE'))->toBeFalse()
        ->and(str_contains($raw, 'Pemilik Bengkel'))->toBeFalse()
        ->and(str_starts_with($raw, "\x1f\x8b"))->toBeFalse()
        ->and(fn () => BackupTestKit::open('backups', 'database/'.$this->name, BackupCipher::generateKey()))
        ->toThrow(BackupFailed::class, 'Kunci enkripsi tidak cocok');
});

it('folder kerja sementara bersih setelah cadangan berhasil: dump teks biasa tidak tertinggal di disk', function () {
    app(BackupService::class)->run();

    expect(backupServiceLeftovers())->toBe([])
        ->and(glob($this->tempBase.DIRECTORY_SEPARATOR.'*'))->toBe([]);
});

it('dua cadangan pada detik yang sama diberi urutan -2 dan tidak saling menimpa', function () {
    $service = app(BackupService::class);
    $first = $service->run();
    $second = $service->run();
    $third = $service->run();

    expect($first->file->name)->toBe($this->name)
        ->and($second->file->name)->toBe('autowrap-20261208-020000-2.sql.gz.enc')
        ->and($third->file->name)->toBe('autowrap-20261208-020000-3.sql.gz.enc')
        ->and(BackupTestKit::names('backups'))->toHaveCount(3)
        ->and(BackupTestKit::names('backups_offsite'))->toHaveCount(3)
        ->and($service->files()->pluck('name')->all())->toBe([
            'autowrap-20261208-020000-3.sql.gz.enc',
            'autowrap-20261208-020000-2.sql.gz.enc',
            $this->name,
        ]);
});

it('dump besar (beberapa potongan enkripsi) tetap bolak-balik dan lolos pemeriksaan', function () {
    $filler = '-- '.bin2hex(random_bytes(1_300_000))."\n";
    $this->dumper->sql = str_replace("\n-- Dump completed", "\n".$filler."\n-- Dump completed", FakeDatabaseDumper::sampleSql());

    $result = app(BackupService::class)->run();

    expect($result->isComplete())->toBeTrue()
        ->and($result->sqlBytes)->toBe(strlen($this->dumper->sql))
        ->and($result->file->size)->toBeGreaterThan(1_048_576)
        ->and(BackupTestKit::open('backups', 'database/'.$this->name, $this->key) === $this->dumper->sql)->toBeTrue()
        ->and(backupServiceLeftovers())->toBe([]);
});

it('berkas asing di folder cadangan tidak dihitung dan tidak dihapus, sisa .part dibersihkan', function () {
    Storage::disk('backups')->put('database/README.txt', 'jangan dihapus');
    Storage::disk('backups')->put('database/autowrap-20261340-020000.sql.gz.enc', 'tanggal mustahil');
    Storage::disk('backups')->put('database/autowrap-20261207-020000.sql.gz.enc.part', 'sisa penulisan terputus');

    $service = app(BackupService::class);
    $service->run();

    expect(Storage::disk('backups')->exists('database/README.txt'))->toBeTrue()
        ->and(Storage::disk('backups')->exists('database/autowrap-20261340-020000.sql.gz.enc'))->toBeTrue()
        ->and(Storage::disk('backups')->exists('database/autowrap-20261207-020000.sql.gz.enc.part'))->toBeFalse()
        ->and($service->files()->pluck('name')->all())->toBe([$this->name]);
});

it('folder cadangan dapat dikosongkan (BACKUP_DIRECTORY kosong): berkas diletakkan di akar disk', function () {
    config(['backup.directory' => '']);

    $result = app(BackupService::class)->run();

    expect($result->file->path)->toBe($this->name)
        ->and(Storage::disk('backups')->exists($this->name))->toBeTrue()
        ->and(app(BackupService::class)->latest()?->name)->toBe($this->name);
});

// ---------------------------------------------------------------------------------------------------------------
// run(): kegagalan
// ---------------------------------------------------------------------------------------------------------------

it('kunci enkripsi kosong atau salah bentuk menggagalkan cadangan sebelum ada pekerjaan', function (?string $key, string $message) {
    config(['backup.encryption_key' => $key]);

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class, $message)
        ->and($this->dumper->dumps)->toBe(0)
        ->and(BackupTestKit::names('backups'))->toBe([])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([]);
})->with([
    'kosong' => [null, 'BACKUP_ENCRYPTION_KEY belum diisi'],
    'bukan base64' => ['kunci-asal-asalan', 'tidak valid'],
    'terlalu pendek' => ['base64:AAAA', 'tidak valid'],
]);

it('mysqldump yang gagal menggagalkan cadangan tanpa menyisakan berkas apa pun dan tanpa membuang cadangan lama', function () {
    $old = BackupTestKit::plant('2026-10-01 02:00:00');
    BackupTestKit::plant('2026-10-01 02:00:00', 'backups_offsite');
    $this->dumper->failDump = BackupFailed::dumpFailed('Access denied for user');

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class, 'Access denied for user')
        ->and(BackupTestKit::names('backups'))->toBe([$old])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([$old])
        ->and(backupServiceLeftovers())->toBe([]);
});

it('setelah cadangan gagal, kunci dilepas sehingga cadangan berikutnya dapat berjalan', function () {
    $this->dumper->failDump = BackupFailed::dumpFailed('sementara gagal');

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class);

    $this->dumper->failDump = null;

    expect(app(BackupService::class)->run()->isComplete())->toBeTrue();
});

it('menolak berjalan bila cadangan lain sedang berjalan (perintah manual berbarengan dengan jadwal 02.00)', function () {
    $lock = Cache::lock(BackupService::LOCK_KEY, 60);
    expect($lock->get())->toBeTrue();

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class, 'Cadangan lain sedang berjalan')
        ->and($this->dumper->dumps)->toBe(0);

    $lock->release();

    expect(app(BackupService::class)->run()->isComplete())->toBeTrue();
});

it('dump yang terpotong (tanpa baris penutup mysqldump) tidak pernah dianggap cadangan', function () {
    $this->dumper->sql = FakeDatabaseDumper::sampleSql(footer: false);

    expect(fn () => app(BackupService::class)->run())
        ->toThrow(BackupFailed::class, 'Dump completed')
        ->and(BackupTestKit::names('backups'))->toBe([])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([])
        ->and(backupServiceLeftovers())->toBe([]);
});

it('dump tanpa satu pun tabel ditolak', function () {
    $this->dumper->sql = "-- MySQL dump 10.13\n\n-- Dump completed on 2026-12-08  2:00:01\n";

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class, 'tidak memuat satu pun tabel')
        ->and(BackupTestKit::names('backups'))->toBe([]);
});

it('disk utama yang tidak dapat ditulis menggagalkan cadangan dan tidak menyisakan berkas setengah jadi', function (string $behaviour, string $message) {
    backupServiceBreak('backups', $behaviour);

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class, $message)
        ->and(Storage::disk('backups')->allFiles())->toBe([])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([])
        ->and(backupServiceLeftovers())->toBe([]);
})->with([
    'galat tulis' => ['tulis gagal', 'disk penuh (simulasi)'],
    'penulisan ditolak' => ['tulis ditolak', 'penulisan ditolak'],
    'ukuran tidak sama' => ['ukuran salah', 'ukuran berkas setelah ditulis tidak sama'],
]);

it('pesan galat disk menyebut nama disk yang bermasalah', function () {
    backupServiceBreak('backups', 'tulis gagal');

    expect(fn () => app(BackupService::class)->run())->toThrow(BackupFailed::class, 'disk "backups"');
});

it('cadangan yang rusak saat ditulis dibuang dan cadangan dinyatakan gagal (tidak ada salinan offsite dari berkas rusak)', function () {
    backupServiceBreak('backups', 'tulis rusak');

    expect(fn () => app(BackupService::class)->run())
        ->toThrow(BackupFailed::class, 'Pemeriksaan ulang cadangan yang baru ditulis gagal')
        ->and(Storage::disk('backups')->allFiles())->toBe([])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([])
        ->and(backupServiceLeftovers())->toBe([]);
});

// ---------------------------------------------------------------------------------------------------------------
// run(): salinan offsite
// ---------------------------------------------------------------------------------------------------------------

it('salinan offsite yang gagal tidak membatalkan cadangan: peringatan, cadangan utama aman, offsite lama tidak dirapikan', function (string $behaviour, string $message) {
    backupServiceBreak('backups_offsite', $behaviour);

    // Empat cadangan offsite lama yang semuanya kedaluwarsa: bila offsite dirapikan, yang terlama pasti terhapus.
    $oldOffsite = BackupTestKit::plant('2026-09-01 02:00:00', 'backups_offsite');

    foreach (['2026-09-02 02:00:00', '2026-09-03 02:00:00', '2026-09-04 02:00:00'] as $at) {
        BackupTestKit::plant($at, 'backups_offsite');
    }

    $result = app(BackupService::class)->run();

    expect($result->file->name)->toBe($this->name)
        ->and($result->offsite)->toBeNull()
        ->and($result->isComplete())->toBeFalse()
        ->and($result->hasWarnings())->toBeTrue()
        ->and($result->warnings)->toHaveCount(1)
        ->and($result->warnings[0])->toContain('Salinan offsite')->toContain('backups_offsite')->toContain($message)
        ->and(BackupTestKit::names('backups'))->toBe([$this->name])
        ->and(BackupTestKit::open('backups', 'database/'.$this->name, $this->key))->toBe($this->dumper->sql)
        ->and($result->pruned)->toBe([])
        ->and(Storage::disk('backups_offsite')->exists('database/'.$oldOffsite))->toBeTrue()
        ->and(BackupTestKit::names('backups_offsite'))->toHaveCount(4);
})->with([
    'galat tulis' => ['tulis gagal', 'disk penuh (simulasi)'],
    'penulisan ditolak' => ['tulis ditolak', 'penulisan ditolak'],
    'ukuran tidak sama' => ['ukuran salah', 'ukuran berkas setelah ditulis tidak sama'],
]);

it('salinan offsite yang rusak saat ditulis dibuang dan dilaporkan sebagai peringatan', function () {
    backupServiceBreak('backups_offsite', 'tulis rusak');

    $result = app(BackupService::class)->run();

    expect($result->offsite)->toBeNull()
        ->and($result->warnings)->toHaveCount(1)
        ->and($result->warnings[0])->toContain('gagal diperiksa dan dibuang')
        ->and(Storage::disk('backups_offsite')->allFiles())->toBe([])
        ->and(BackupTestKit::names('backups'))->toBe([$this->name]);
});

it('disk offsite yang tidak terdaftar menjadi peringatan, bukan galat', function () {
    config(['backup.offsite_disk' => 'disk_tidak_ada']);

    $result = app(BackupService::class)->run();

    expect($result->offsite)->toBeNull()
        ->and($result->warnings)->toHaveCount(1)
        ->and($result->warnings[0])->toContain('disk_tidak_ada')->toContain('tidak dapat dipakai')
        ->and(BackupTestKit::names('backups'))->toBe([$this->name]);
});

it('disk offsite yang sama dengan disk utama diperingatkan dan tidak digandakan', function () {
    config(['backup.offsite_disk' => 'backups']);

    $result = app(BackupService::class)->run();

    expect($result->offsite)->toBeNull()
        ->and($result->warnings)->toHaveCount(1)
        ->and($result->warnings[0])->toContain('sama dengan disk utama')
        ->and(BackupTestKit::names('backups'))->toBe([$this->name]);
});

it('offsite yang dimatikan lewat konfigurasi (kosong) berjalan tanpa peringatan', function (?string $value) {
    config(['backup.offsite_disk' => $value]);

    $service = app(BackupService::class);
    $result = $service->run();

    expect($service->offsiteDiskName())->toBeNull()
        ->and($result->offsite)->toBeNull()
        ->and($result->warnings)->toBe([])
        ->and($result->isComplete())->toBeFalse()
        ->and(BackupTestKit::names('backups_offsite'))->toBe([]);
})->with([
    'kosong' => [''],
    'null' => [null],
    'spasi' => ['   '],
]);

// ---------------------------------------------------------------------------------------------------------------
// Retensi
// ---------------------------------------------------------------------------------------------------------------

it('retensi menyimpan N hari kalender terakhir dan min_keep cadangan terbaru, selebihnya dibuang', function (int $days, int $minKeep, array $files, array $kept) {
    config(['backup.retention_days' => $days, 'backup.min_keep' => $minKeep]);

    foreach ($files as $at) {
        BackupTestKit::plant($at);
    }

    $removed = app(BackupService::class)->prune();
    $name = fn (string $at): string => BackupFile::makeName(jakarta($at));
    $expected = collect($kept)->map($name)->sort()->values()->all();

    expect(BackupTestKit::names('backups'))->toBe($expected)
        ->and($removed)->toHaveCount(count($files) - count($kept))
        ->and(collect($removed)->every(fn (BackupFile $file) => $file->disk === 'backups'))->toBeTrue();
})->with([
    '14 hari: tepat di batas (25 Nov 00.00 disimpan, 24 Nov 23.59 dibuang)' => [14, 3,
        ['2026-12-08 02:00:00', '2026-12-07 02:00:00', '2026-12-01 02:00:00', '2026-11-25 00:00:00', '2026-11-24 23:59:59', '2026-11-10 02:00:00', '2026-10-01 02:00:00'],
        ['2026-12-08 02:00:00', '2026-12-07 02:00:00', '2026-12-01 02:00:00', '2026-11-25 00:00:00']],
    'semua kedaluwarsa: min_keep melindungi 3 terbaru' => [14, 3,
        ['2026-11-10 02:00:00', '2026-11-09 02:00:00', '2026-11-08 02:00:00', '2026-11-07 02:00:00', '2026-11-06 02:00:00'],
        ['2026-11-10 02:00:00', '2026-11-09 02:00:00', '2026-11-08 02:00:00']],
    '1 hari: hanya hari ini (7 Des 23.59 dibuang)' => [1, 1,
        ['2026-12-08 02:00:00', '2026-12-08 00:00:00', '2026-12-07 23:59:59', '2026-12-07 02:00:00'],
        ['2026-12-08 02:00:00', '2026-12-08 00:00:00']],
    'min_keep lebih besar dari jumlah berkas menahan semuanya' => [14, 10,
        ['2026-11-10 02:00:00', '2026-11-09 02:00:00', '2026-10-08 02:00:00', '2026-09-07 02:00:00', '2026-08-06 02:00:00'],
        ['2026-11-10 02:00:00', '2026-11-09 02:00:00', '2026-10-08 02:00:00', '2026-09-07 02:00:00', '2026-08-06 02:00:00']],
    'tanpa berkas' => [14, 3, [], []],
    '7 hari dengan hari bolong: 2 Des (hari ke-7) disimpan, 1 Des dibuang' => [7, 2,
        ['2026-12-08 02:00:00', '2026-12-05 02:00:00', '2026-12-02 02:00:00', '2026-12-01 02:00:00', '2026-11-20 02:00:00'],
        ['2026-12-08 02:00:00', '2026-12-05 02:00:00', '2026-12-02 02:00:00']],
    'jam server pernah maju: berkas bertanggal masa depan tetap dihitung terbaru' => [14, 3,
        ['2026-12-09 02:00:00', '2026-12-08 02:00:00', '2026-11-01 02:00:00', '2026-10-01 02:00:00', '2026-09-01 02:00:00'],
        ['2026-12-09 02:00:00', '2026-12-08 02:00:00', '2026-11-01 02:00:00']],
]);

it('retensi menghitung cadangan beruntun sedetik dan tidak membuang yang masih di dalam jendela', function () {
    config(['backup.retention_days' => 2, 'backup.min_keep' => 1]);

    BackupTestKit::plant('2026-12-08 01:00:00');
    BackupTestKit::plant('2026-12-08 01:00:00', sequence: 2);
    BackupTestKit::plant('2026-12-07 23:00:00');
    BackupTestKit::plant('2026-12-06 23:00:00');

    $removed = app(BackupService::class)->prune();

    expect(collect($removed)->pluck('name')->all())->toBe(['autowrap-20261206-230000.sql.gz.enc'])
        ->and(BackupTestKit::names('backups'))->toHaveCount(3);
});

it('batas retensi dan min_keep yang nol atau negatif dipaksa minimal 1: tidak pernah menghapus semua cadangan', function (int $days, int $minKeep) {
    config(['backup.retention_days' => $days, 'backup.min_keep' => $minKeep]);

    $newest = BackupTestKit::plant('2026-12-08 02:00:00');
    BackupTestKit::plant('2026-12-07 02:00:00');
    BackupTestKit::plant('2026-11-01 02:00:00');

    app(BackupService::class)->prune();

    expect(BackupTestKit::names('backups'))->toBe([$newest]);
})->with([
    'nol dan nol' => [0, 0],
    'negatif' => [-5, -1],
]);

it('prune memilih disk dan tidak menyentuh disk lain', function () {
    config(['backup.retention_days' => 1, 'backup.min_keep' => 1]);

    foreach (['backups', 'backups_offsite'] as $disk) {
        BackupTestKit::plant('2026-12-08 02:00:00', $disk);
        BackupTestKit::plant('2026-10-01 02:00:00', $disk);
    }

    $removed = app(BackupService::class)->prune('backups_offsite');

    expect($removed)->toHaveCount(1)
        ->and($removed[0]->disk)->toBe('backups_offsite')
        ->and(BackupTestKit::names('backups'))->toHaveCount(2)
        ->and(BackupTestKit::names('backups_offsite'))->toHaveCount(1);
});

it('run merapikan cadangan kedaluwarsa di kedua disk setelah cadangan baru terbukti utuh', function () {
    foreach (['backups', 'backups_offsite'] as $disk) {
        BackupTestKit::plant('2026-12-07 02:00:00', $disk);
        BackupTestKit::plant('2026-12-06 02:00:00', $disk);
        BackupTestKit::plant('2026-12-05 02:00:00', $disk);
        BackupTestKit::plant('2026-10-01 02:00:00', $disk);
        BackupTestKit::plant('2026-09-01 02:00:00', $disk);
    }

    $result = app(BackupService::class)->run();

    expect($result->pruned)->toBe([
        'backups:autowrap-20261001-020000.sql.gz.enc',
        'backups:autowrap-20260901-020000.sql.gz.enc',
        'backups_offsite:autowrap-20261001-020000.sql.gz.enc',
        'backups_offsite:autowrap-20260901-020000.sql.gz.enc',
    ])
        ->and(BackupTestKit::names('backups'))->toHaveCount(4)
        ->and(BackupTestKit::names('backups_offsite'))->toHaveCount(4)
        ->and($result->isComplete())->toBeTrue();
});

it('kegagalan membuang cadangan lama hanya menjadi peringatan, cadangan baru tetap berhasil', function () {
    backupServiceBreak('backups', 'hapus gagal');

    foreach (['2026-09-01 02:00:00', '2026-09-02 02:00:00', '2026-09-03 02:00:00', '2026-09-04 02:00:00'] as $at) {
        BackupTestKit::plant($at);
    }

    $result = app(BackupService::class)->run();

    expect($result->file->name)->toBe($this->name)
        ->and($result->offsite)->not->toBeNull()
        ->and($result->warnings)->toHaveCount(1)
        ->and($result->warnings[0])->toContain('Pembersihan cadangan lama pada disk "backups" gagal')->toContain('izin hapus ditolak')
        ->and($result->isComplete())->toBeFalse();
});

// ---------------------------------------------------------------------------------------------------------------
// Daftar dan pencarian
// ---------------------------------------------------------------------------------------------------------------

it('files mengurutkan terbaru lebih dulu dan hanya memuat berkas bernama cadangan', function () {
    BackupTestKit::plant('2026-12-01 02:00:00');
    BackupTestKit::plant('2026-12-08 02:00:00');
    BackupTestKit::plant('2026-12-05 02:00:00', content: 'isi lima belas.');
    Storage::disk('backups')->put('database/catatan.txt', 'bukan cadangan');
    Storage::disk('backups')->put('database/autowrap-20261340-020000.sql.gz.enc', 'tanggal mustahil');

    $files = app(BackupService::class)->files();

    expect($files->pluck('name')->all())->toBe([
        'autowrap-20261208-020000.sql.gz.enc',
        'autowrap-20261205-020000.sql.gz.enc',
        'autowrap-20261201-020000.sql.gz.enc',
    ])
        ->and($files[1]->size)->toBe(15)
        ->and($files[0]->disk)->toBe('backups')
        ->and($files[0]->createdAt->format('Y-m-d H:i:s'))->toBe('2026-12-08 02:00:00');
});

it('files untuk folder yang belum ada mengembalikan daftar kosong, dan memilih disk offsite', function () {
    expect(app(BackupService::class)->files()->all())->toBe([])
        ->and(app(BackupService::class)->latest())->toBeNull();

    BackupTestKit::plant('2026-12-08 02:00:00', 'backups_offsite');

    expect(app(BackupService::class)->files('backups_offsite'))->toHaveCount(1)
        ->and(app(BackupService::class)->latest('backups_offsite')?->disk)->toBe('backups_offsite');
});

it('files melaporkan disk yang tidak terjangkau sebagai BackupFailed berisi nama disk', function () {
    backupServiceBreak('backups', 'daftar gagal');

    expect(fn () => app(BackupService::class)->files())
        ->toThrow(BackupFailed::class, 'penyimpanan tidak terjangkau (simulasi)');
});

it('find mencari menurut nama (boleh dengan folder), dan tanpa nama mengembalikan yang terbaru', function () {
    BackupTestKit::plant('2026-12-01 02:00:00');
    BackupTestKit::plant('2026-12-08 02:00:00');
    $service = app(BackupService::class);

    expect($service->find()->name)->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and($service->find('')->name)->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and($service->find('   ')->name)->toBe('autowrap-20261208-020000.sql.gz.enc')
        ->and($service->find('autowrap-20261201-020000.sql.gz.enc')->name)->toBe('autowrap-20261201-020000.sql.gz.enc')
        ->and($service->find('database/autowrap-20261201-020000.sql.gz.enc')->name)->toBe('autowrap-20261201-020000.sql.gz.enc')
        ->and($service->find('database\\autowrap-20261201-020000.sql.gz.enc')->name)->toBe('autowrap-20261201-020000.sql.gz.enc');
});

it('find gagal dengan pesan jelas untuk nama yang tidak ada dan untuk disk tanpa cadangan', function () {
    $service = app(BackupService::class);

    expect(fn () => $service->find())->toThrow(BackupFailed::class, 'Belum ada cadangan')
        ->and(fn () => $service->find('tidak-ada.sql.gz.enc'))->toThrow(BackupFailed::class, 'tidak ditemukan');

    BackupTestKit::plant('2026-12-08 02:00:00');

    expect(fn () => $service->find('autowrap-20250101-020000.sql.gz.enc'))->toThrow(BackupFailed::class, 'tidak ditemukan');
});

// ---------------------------------------------------------------------------------------------------------------
// verify()
// ---------------------------------------------------------------------------------------------------------------

it('verify menyatakan cadangan yang baru dibuat utuh, di disk utama maupun offsite', function () {
    $service = app(BackupService::class);
    $result = $service->run();

    foreach ([$result->file, $result->offsite] as $file) {
        $check = $service->verify($file);

        expect($check->ok)->toBeTrue()
            ->and($check->problem)->toBeNull()
            ->and($check->tables)->toBe(3)
            ->and($check->sqlBytes)->toBe(strlen($this->dumper->sql))
            ->and($check->fileBytes)->toBe($file->size);
    }

    expect(backupServiceLeftovers())->toBe([]);
});

it('verify mendeteksi berkas yang diubah satu byte, terpotong, atau diganti teks biasa', function (string $case, string $message) {
    $service = app(BackupService::class);
    $file = $service->run()->file;
    $path = $file->path;
    $raw = BackupTestKit::raw('backups', $path);

    $mutated = match ($case) {
        'ubah satu byte' => substr($raw, 0, 100).chr(ord($raw[100]) ^ 0x10).substr($raw, 101),
        'terpotong' => substr($raw, 0, intdiv(strlen($raw), 2)),
        'tanpa potongan penutup' => substr($raw, 0, BackupCipher::HEADER_LENGTH),
        'teks biasa' => $this->dumper->sql,
        'kosong' => '',
    };

    Storage::disk('backups')->put($path, $mutated);

    $check = $service->verify($file);

    expect($check->ok)->toBeFalse()
        ->and($check->problem)->toContain($message);
})->with([
    ['ubah satu byte', 'rusak atau telah diubah'],
    ['terpotong', 'terpotong'],
    ['tanpa potongan penutup', 'terpotong'],
    ['teks biasa', 'bukan cadangan'],
    ['kosong', 'bukan cadangan'],
]);

it('verify dengan kunci yang salah memberi hasil gagal berpesan khusus; tanpa kunci melempar kesalahan konfigurasi', function () {
    $service = app(BackupService::class);
    $file = $service->run()->file;

    config(['backup.encryption_key' => BackupCipher::generateKey()]);
    $check = app(BackupService::class)->verify($file);

    expect($check->ok)->toBeFalse()->and($check->problem)->toContain('Kunci enkripsi tidak cocok');

    config(['backup.encryption_key' => '']);

    expect(fn () => app(BackupService::class)->verify($file))->toThrow(BackupFailed::class, 'belum diisi');
});

it('verify untuk berkas yang hilang atau tidak terbaca memberi hasil gagal', function () {
    $service = app(BackupService::class);
    $file = $service->run()->file;

    Storage::disk('backups')->delete($file->path);

    expect($service->verify($file)->ok)->toBeFalse();

    BackupTestKit::plant('2026-12-07 02:00:00');
    backupServiceBreak('backups', 'baca gagal');
    $planted = BackupFile::fromPath('backups', 'database/autowrap-20261207-020000.sql.gz.enc', 1);
    $check = app(BackupService::class)->verify($planted);

    expect($check->ok)->toBeFalse()->and($check->problem)->toContain('tidak dapat dibaca');
});

it('verify menolak isi yang terenkripsi benar tetapi rusak di dalamnya (gzip terpotong, dump tanpa penutup, tanpa tabel)', function (string $case, string $message) {
    $good = gzencode($this->dumper->sql);

    $inner = match ($case) {
        'gzip terpotong' => substr($good, 0, -6),
        'bukan gzip' => 'ini bukan gzip',
        'dump tanpa penutup' => gzencode(FakeDatabaseDumper::sampleSql(footer: false)),
        'dump tanpa tabel' => gzencode("-- MySQL dump\n\n-- Dump completed on 2026-12-08  2:00:01\n"),
    };

    $file = BackupTestKit::plantEncrypted($inner, $this->key, 'autowrap-20261207-020000.sql.gz.enc');
    $check = app(BackupService::class)->verify($file);

    expect($check->ok)->toBeFalse()->and($check->problem)->toContain($message);
})->with([
    ['gzip terpotong', 'gzip'],
    ['bukan gzip', 'gzip'],
    ['dump tanpa penutup', 'Dump completed'],
    ['dump tanpa tabel', 'tidak memuat satu pun tabel'],
]);

// ---------------------------------------------------------------------------------------------------------------
// restore()
// ---------------------------------------------------------------------------------------------------------------

it('restore memberikan dump SQL hasil dekripsi ke dumper untuk basis data tujuan, dan membersihkan folder kerja', function () {
    $service = app(BackupService::class);
    $file = $service->run()->file;

    $check = $service->restore($file, 'autowrap_pulih', create: true);

    expect($check->ok)->toBeTrue()
        ->and($check->tables)->toBe(3)
        ->and($this->dumper->restores)->toHaveCount(1)
        ->and($this->dumper->restores[0]['database'])->toBe('autowrap_pulih')
        ->and($this->dumper->restores[0]['create'])->toBeTrue()
        ->and($this->dumper->restores[0]['sql'])->toBe($this->dumper->sql)
        ->and(backupServiceLeftovers())->toBe([])
        ->and(file_exists($this->dumper->restores[0]['file']))->toBeFalse();
});

it('restore ke basis data aplikasi tidak meminta pembuatan basis data (create = false bawaan)', function () {
    $service = app(BackupService::class);
    $service->restore($service->run()->file, 'autowrap_fake');

    expect($this->dumper->restores[0]['create'])->toBeFalse();
});

it('restore tidak menyentuh basis data bila cadangan rusak, kuncinya salah, atau dump terpotong', function (string $case) {
    $service = app(BackupService::class);
    $file = $service->run()->file;

    if ($case === 'berkas diubah') {
        $raw = BackupTestKit::raw('backups', $file->path);
        Storage::disk('backups')->put($file->path, substr($raw, 0, 80).chr(ord($raw[80]) ^ 1).substr($raw, 81));
    }

    if ($case === 'kunci salah') {
        config(['backup.encryption_key' => BackupCipher::generateKey()]);
    }

    if ($case === 'dump terpotong') {
        $file = BackupTestKit::plantEncrypted(gzencode(FakeDatabaseDumper::sampleSql(footer: false)), $this->key, 'autowrap-20261207-020000.sql.gz.enc');
    }

    expect(fn () => app(BackupService::class)->restore($file, 'autowrap_pulih', create: true))
        ->toThrow(BackupFailed::class, 'Cadangan tidak dapat dipakai')
        ->and($this->dumper->restores)->toBe([])
        ->and(backupServiceLeftovers())->toBe([]);
})->with(['berkas diubah', 'kunci salah', 'dump terpotong']);

it('restore meneruskan kegagalan mysql dan tetap membersihkan folder kerja', function () {
    $service = app(BackupService::class);
    $file = $service->run()->file;
    $this->dumper->failRestore = BackupFailed::restoreFailed('ERROR 1049: Unknown database');

    expect(fn () => $service->restore($file, 'autowrap_pulih'))
        ->toThrow(BackupFailed::class, 'Unknown database')
        ->and(backupServiceLeftovers())->toBe([]);
});

it('restore tanpa kunci enkripsi melempar kesalahan konfigurasi dan tidak memanggil dumper', function () {
    $service = app(BackupService::class);
    $file = $service->run()->file;
    config(['backup.encryption_key' => null]);

    expect(fn () => app(BackupService::class)->restore($file, 'autowrap_pulih'))->toThrow(BackupFailed::class, 'belum diisi')
        ->and($this->dumper->restores)->toBe([]);
});
