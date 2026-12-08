<?php

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;
use App\Services\BackupService;
use App\Support\Backup\BackupCipher;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Unit\Support\Backup\BackupTestKit;
use Tests\Unit\Support\Backup\FakeDatabaseDumper;

/*
 * Perintah artisan cadangan (T-411): backup:run, backup:list, backup:verify, backup:restore, backup:key.
 * Memakai dumper palsu; jalur mysqldump/mysql sungguhan ada di BackupMysqlTest.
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

/** Ubah satu byte di tengah berkas tersimpan (cadangan rusak). */
function backupCommandCorrupt(string $disk, string $path): void
{
    $raw = BackupTestKit::raw($disk, $path);
    Storage::disk($disk)->put($path, substr($raw, 0, 90).chr(ord($raw[90]) ^ 0x04).substr($raw, 91));
}

// ---------------------------------------------------------------------------------------------------------------
// backup:key
// ---------------------------------------------------------------------------------------------------------------

it('backup:key menampilkan kunci baru siap tempel ke .env dan kunci itu dapat dipakai', function () {
    $this->artisan('backup:key')
        ->expectsOutputToContain('BACKUP_ENCRYPTION_KEY=base64:')
        ->expectsOutputToContain('TEMPAT LAIN')
        ->assertSuccessful();

    Artisan::call('backup:key');
    $line = collect(explode("\n", Artisan::output()))->first(fn (string $line) => str_starts_with($line, 'BACKUP_ENCRYPTION_KEY='));

    expect($line)->not->toBeNull()
        ->and(strlen(BackupCipher::parseKey(trim(substr($line, strlen('BACKUP_ENCRYPTION_KEY='))))))->toBe(32);
});

it('backup:key menghasilkan kunci berbeda setiap kali dan tidak menulis ke .env', function () {
    $env = base_path('.env');
    $before = file_exists($env) ? filemtime($env) : null;

    Artisan::call('backup:key');
    $first = Artisan::output();
    Artisan::call('backup:key');
    $second = Artisan::output();

    expect($first)->not->toBe($second)
        ->and(file_exists($env) ? filemtime($env) : null)->toBe($before);
});

// ---------------------------------------------------------------------------------------------------------------
// backup:run
// ---------------------------------------------------------------------------------------------------------------

it('backup:run membuat cadangan dan menampilkan ringkasannya', function () {
    $this->artisan('backup:run')
        ->expectsOutputToContain($this->name)
        ->expectsOutputToContain('backups_offsite')
        ->expectsOutputToContain('3 tabel')
        ->expectsOutputToContain('Cadangan selesai dan sudah diperiksa ulang')
        ->assertExitCode(0);

    expect(BackupTestKit::names('backups'))->toBe([$this->name])
        ->and(BackupTestKit::names('backups_offsite'))->toBe([$this->name]);
});

it('backup:run gagal dengan kode keluar 1 dan pesan jelas bila mysqldump gagal atau kunci belum diisi', function (string $case, string $message) {
    if ($case === 'mysqldump gagal') {
        $this->dumper->failDump = BackupFailed::dumpFailed('Access denied for user');
    } else {
        config(['backup.encryption_key' => null]);
    }

    $this->artisan('backup:run')
        ->expectsOutputToContain($message)
        ->assertExitCode(1);

    expect(BackupTestKit::names('backups'))->toBe([]);
})->with([
    ['mysqldump gagal', 'Access denied for user'],
    ['kunci kosong', 'BACKUP_ENCRYPTION_KEY belum diisi'],
]);

it('backup:run berkode keluar 1 dan menampilkan peringatan bila salinan offsite gagal, walau cadangan utama dibuat', function () {
    $base = Storage::fake('backups_offsite');
    Storage::set('backups_offsite', new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
    {
        public function writeStream($path, $resource, array $options = [])
        {
            throw new RuntimeException('offsite tidak terjangkau (simulasi)');
        }
    });

    $this->artisan('backup:run')
        ->expectsOutputToContain('offsite tidak terjangkau (simulasi)')
        ->expectsOutputToContain('ada masalah yang perlu ditangani')
        ->assertExitCode(1);

    expect(BackupTestKit::names('backups'))->toBe([$this->name]);
});

it('backup:run menolak bila cadangan lain sedang berjalan', function () {
    $lock = Cache::lock(BackupService::LOCK_KEY, 60);
    $lock->get();

    $this->artisan('backup:run')
        ->expectsOutputToContain('Cadangan lain sedang berjalan')
        ->assertExitCode(1);

    $lock->release();
});

// ---------------------------------------------------------------------------------------------------------------
// backup:list
// ---------------------------------------------------------------------------------------------------------------

it('backup:list tanpa cadangan memberi petunjuk membuat yang pertama', function () {
    $this->artisan('backup:list')
        ->expectsOutputToContain('Belum ada cadangan')
        ->assertExitCode(0);
});

it('backup:list menampilkan cadangan di server dan offsite, terbaru lebih dulu', function () {
    BackupTestKit::plant('2026-12-01 02:00:00');
    BackupTestKit::plant('2026-12-08 02:00:00', content: str_repeat('x', 8303));
    BackupTestKit::plant('2026-12-08 02:00:00', 'backups_offsite', content: str_repeat('x', 8303));

    $this->artisan('backup:list')
        ->expectsTable(['Disk', 'Berkas', 'Dibuat (WIB)', 'Ukuran'], [
            ['backups', 'autowrap-20261208-020000.sql.gz.enc', '08-12-2026 02:00:00', '8,1 KB'],
            ['backups', 'autowrap-20261201-020000.sql.gz.enc', '01-12-2026 02:00:00', '1 B'],
            ['backups_offsite', 'autowrap-20261208-020000.sql.gz.enc', '08-12-2026 02:00:00', '8,1 KB'],
        ])
        ->assertExitCode(0);
});

it('backup:list tetap menampilkan disk yang bisa dibaca dan melaporkan disk yang bermasalah dengan kode keluar 1', function () {
    BackupTestKit::plant('2026-12-08 02:00:00');
    $base = Storage::fake('backups_offsite');
    Storage::set('backups_offsite', new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
    {
        public function files($directory = null, $recursive = false)
        {
            throw new RuntimeException('offsite tidak terjangkau (simulasi)');
        }
    });

    $this->artisan('backup:list')
        ->expectsOutputToContain('offsite tidak terjangkau (simulasi)')
        ->expectsOutputToContain('autowrap-20261208-020000.sql.gz.enc')
        ->assertExitCode(1);
});

// ---------------------------------------------------------------------------------------------------------------
// backup:verify
// ---------------------------------------------------------------------------------------------------------------

it('backup:verify memeriksa cadangan terbaru dan menyatakan OK', function () {
    app(BackupService::class)->run();

    $exit = Artisan::call('backup:verify');
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain($this->name)
        ->and($output)->toContain('OK 3 tabel')
        ->and($output)->not->toContain('GAGAL');
});

it('backup:verify memeriksa cadangan bernama, dan gagal untuk nama yang tidak ada', function () {
    app(BackupService::class)->run();

    $this->artisan('backup:verify', ['file' => $this->name])->assertExitCode(0);

    $this->artisan('backup:verify', ['file' => 'tidak-ada.sql.gz.enc'])
        ->expectsOutputToContain('tidak ditemukan')
        ->assertExitCode(1);
});

it('backup:verify tanpa cadangan gagal dengan petunjuk, baik satu maupun --all', function () {
    $this->artisan('backup:verify')->expectsOutputToContain('Belum ada cadangan')->assertExitCode(1);
    $this->artisan('backup:verify', ['--all' => true])->expectsOutputToContain('Belum ada cadangan')->assertExitCode(1);
});

it('backup:verify --all memeriksa semua dan gagal bila ada satu yang rusak, menyebut yang rusak', function () {
    $service = app(BackupService::class);
    $service->run();
    $this->travelTo(jakarta('2026-12-09 02:00:00'));
    $second = $service->run()->file;
    backupCommandCorrupt('backups', $second->path);

    $this->artisan('backup:verify', ['--all' => true])
        ->expectsOutputToContain('GAGAL')
        ->expectsOutputToContain('rusak atau telah diubah')
        ->expectsOutputToContain('3 tabel')
        ->assertExitCode(1);
});

it('backup:verify --offsite memeriksa salinan offsite, bukan salinan di server', function () {
    $result = app(BackupService::class)->run();
    backupCommandCorrupt('backups_offsite', $result->offsite->path);

    $this->artisan('backup:verify')->assertExitCode(0);

    $this->artisan('backup:verify', ['--offsite' => true])
        ->expectsOutputToContain('GAGAL')
        ->assertExitCode(1);
});

it('backup:verify --offsite gagal dengan jelas bila offsite dimatikan', function () {
    config(['backup.offsite_disk' => '']);

    $this->artisan('backup:verify', ['--offsite' => true])
        ->expectsOutputToContain('Disk offsite tidak diatur')
        ->assertExitCode(1);
});

it('backup:verify dengan kunci yang salah melaporkan GAGAL berpesan kunci, dan tanpa kunci melaporkan konfigurasi', function () {
    app(BackupService::class)->run();

    config(['backup.encryption_key' => BackupCipher::generateKey()]);
    $this->artisan('backup:verify')
        ->expectsOutputToContain('Kunci enkripsi tidak cocok')
        ->assertExitCode(1);

    config(['backup.encryption_key' => null]);
    $this->artisan('backup:verify')
        ->expectsOutputToContain('BACKUP_ENCRYPTION_KEY belum diisi')
        ->assertExitCode(1);
});

// ---------------------------------------------------------------------------------------------------------------
// backup:restore
// ---------------------------------------------------------------------------------------------------------------

it('backup:restore tanpa --force dan tanpa interaksi membatalkan dan tidak menyentuh basis data', function () {
    app(BackupService::class)->run();

    // Artisan::call memakai keluaran sungguhan (bukan tiruan PendingCommand) sehingga mode tanpa interaksi berlaku.
    $exit = Artisan::call('backup:restore', ['--database' => 'autowrap_pulih', '--no-interaction' => true]);

    expect($exit)->toBe(1)
        ->and(Artisan::output())->toContain('Dibatalkan. Tidak ada yang diubah.')
        ->and($this->dumper->restores)->toBe([]);
});

it('backup:restore meminta konfirmasi: ya memulihkan, tidak membatalkan', function () {
    app(BackupService::class)->run();

    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih'])
        ->expectsConfirmation('Lanjutkan pemulihan?', 'no')
        ->expectsOutputToContain('Dibatalkan')
        ->assertExitCode(1);

    expect($this->dumper->restores)->toBe([]);

    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih'])
        ->expectsConfirmation('Lanjutkan pemulihan?', 'yes')
        ->expectsOutputToContain('Dipulihkan: 3 tabel ke basis data "autowrap_pulih"')
        ->assertExitCode(0);

    expect($this->dumper->restores)->toHaveCount(1);
});

it('backup:restore --force ke basis data lain membuatnya bila belum ada dan memuat dump yang sama persis', function () {
    app(BackupService::class)->run();

    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain($this->name)
        ->expectsOutputToContain('Dipulihkan: 3 tabel ke basis data "autowrap_pulih"')
        ->assertExitCode(0);

    expect($this->dumper->restores)->toHaveCount(1)
        ->and($this->dumper->restores[0]['database'])->toBe('autowrap_pulih')
        ->and($this->dumper->restores[0]['create'])->toBeTrue()
        ->and($this->dumper->restores[0]['sql'])->toBe($this->dumper->sql);
});

it('backup:restore tanpa --database menimpa basis data aplikasi: memberi peringatan keras dan tidak membuat basis data', function () {
    app(BackupService::class)->run();

    $this->artisan('backup:restore', ['--force' => true])
        ->expectsOutputToContain('basis data aplikasi saat ini')
        ->expectsOutputToContain('DITIMPA')
        ->expectsOutputToContain('Dipulihkan: 3 tabel ke basis data "autowrap_fake"')
        ->assertExitCode(0);

    expect($this->dumper->restores[0]['database'])->toBe('autowrap_fake')
        ->and($this->dumper->restores[0]['create'])->toBeFalse();
});

it('backup:restore ke basis data aplikasi tetap meminta konfirmasi tanpa --force', function () {
    app(BackupService::class)->run();

    $this->artisan('backup:restore')
        ->expectsConfirmation('Lanjutkan pemulihan?', 'no')
        ->assertExitCode(1);

    expect($this->dumper->restores)->toBe([]);
});

it('backup:restore memilih cadangan bernama atau yang terbaru, dan dari offsite bila diminta', function () {
    $service = app(BackupService::class);
    $first = $service->run();
    $this->travelTo(jakarta('2026-12-09 02:00:00'));
    $service->run();

    $this->artisan('backup:restore', ['file' => $this->name, '--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain($this->name)
        ->assertExitCode(0);

    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain('autowrap-20261209-020000.sql.gz.enc')
        ->assertExitCode(0);

    // Salinan di server rusak, salinan offsite masih utuh: pemulihan dari offsite tetap berhasil.
    backupCommandCorrupt('backups', $first->file->path);
    $this->artisan('backup:restore', ['file' => $this->name, '--database' => 'autowrap_pulih', '--force' => true])
        ->assertExitCode(1);
    $this->artisan('backup:restore', ['file' => $this->name, '--database' => 'autowrap_pulih', '--force' => true, '--offsite' => true])
        ->assertExitCode(0);

    expect($this->dumper->restores)->toHaveCount(3);
});

it('backup:restore menolak nama basis data yang berbahaya atau tidak sah tanpa memulihkan apa pun', function (string $database) {
    app(BackupService::class)->run();

    $this->artisan('backup:restore', ['--database' => $database, '--force' => true])
        ->expectsOutputToContain('tidak valid')
        ->assertExitCode(1);

    expect($this->dumper->restores)->toBe([]);
})->with([
    'sisipan SQL' => ['x`; DROP DATABASE autowrap317; --'],
    'tanda hubung' => ['autowrap-pulih'],
    'spasi' => ['autowrap pulih'],
    'terlalu panjang' => [str_repeat('a', 65)],
    'titik' => ['db.tabel'],
]);

it('backup:restore menolak cadangan yang rusak sebelum menyentuh basis data', function () {
    $file = app(BackupService::class)->run()->file;
    backupCommandCorrupt('backups', $file->path);

    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain('Cadangan tidak dapat dipakai')
        ->assertExitCode(1);

    expect($this->dumper->restores)->toBe([]);
});

it('backup:restore melaporkan kegagalan mysql dan cadangan yang tidak ada', function () {
    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain('Belum ada cadangan')
        ->assertExitCode(1);

    app(BackupService::class)->run();
    $this->dumper->failRestore = BackupFailed::restoreFailed('ERROR 1044: Access denied');

    $this->artisan('backup:restore', ['--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain('ERROR 1044: Access denied')
        ->assertExitCode(1);

    $this->artisan('backup:restore', ['file' => 'tidak-ada.sql.gz.enc', '--database' => 'autowrap_pulih', '--force' => true])
        ->expectsOutputToContain('tidak ditemukan')
        ->assertExitCode(1);
});

it('backup:restore --offsite gagal dengan jelas bila offsite dimatikan', function () {
    config(['backup.offsite_disk' => '']);

    $this->artisan('backup:restore', ['--offsite' => true, '--force' => true])
        ->expectsOutputToContain('Disk offsite tidak diatur')
        ->assertExitCode(1);
});
