<?php

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;
use App\Jobs\BackupJob;
use App\Models\User;
use App\Support\Backup\BackupCipher;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Unit\Support\Backup\BackupTestKit;
use Tests\Unit\Support\Backup\FakeDatabaseDumper;

/*
 * BackupJob (T-411, SDD 3.8 "BackupJob 02:00"): jadwal, pencatatan log, dan email peringatan ke Pemilik bila gagal
 * atau hanya sebagian berhasil (SDD 3.10.11: IF gagal THEN alert(email pemilik)). Email diperiksa lewat transport
 * "array" (MAIL_MAILER=array di phpunit.xml).
 */

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-08 02:00:00'));

    $this->tempBase = BackupTestKit::scratchDir();
    $this->dumper = new FakeDatabaseDumper;
    app()->instance(DatabaseDumper::class, $this->dumper);

    Storage::fake('backups');
    Storage::fake('backups_offsite');

    config([
        'backup.encryption_key' => BackupCipher::generateKey(),
        'backup.disk' => 'backups',
        'backup.offsite_disk' => 'backups_offsite',
        'backup.directory' => 'database',
        'backup.retention_days' => 14,
        'backup.min_keep' => 3,
        'backup.temp_directory' => $this->tempBase,
        'backup.alert_owner' => true,
        'app.name' => '317 Autowrap',
    ]);

    $this->pemilik = User::factory()->pemilik()->create(['email' => 'pemilik@autowrap.test']);
});

afterEach(function () {
    BackupTestKit::removeDir($this->tempBase);
});

/**
 * @return list<array{to: list<string>, subject: string, body: string}>
 */
function backupJobMails(): array
{
    return app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->map(fn ($sent): array => [
            'to' => collect($sent->getOriginalMessage()->getTo())->map(fn ($address) => $address->getAddress())->values()->all(),
            'subject' => (string) $sent->getOriginalMessage()->getSubject(),
            'body' => (string) $sent->getOriginalMessage()->getTextBody(),
        ])
        ->values()
        ->all();
}

function backupJobBreak(string $disk, string $method, string $message): void
{
    $base = Storage::fake($disk);

    $broken = match ($method) {
        'writeStream' => new class($base->getDriver(), $base->getAdapter(), $base->getConfig()) extends FilesystemAdapter
        {
            public function writeStream($path, $resource, array $options = [])
            {
                throw new RuntimeException('disk penuh (simulasi)');
            }
        },
    };

    Storage::set($disk, $broken);
}

/**
 * Daftarkan ulang routes/console.php ke penjadwal baru dengan konfigurasi tertentu dan kembalikan penjadwalnya.
 */
function backupJobSchedule(array $config = []): Schedule
{
    config($config);

    $schedule = new Schedule('Asia/Jakarta');
    app()->instance(Schedule::class, $schedule);
    Facade::clearResolvedInstance(Schedule::class);

    require base_path('routes/console.php');

    return $schedule;
}

function backupJobEvent(Schedule $schedule): ?CallbackEvent
{
    return collect($schedule->events())
        ->first(fn ($event) => $event instanceof CallbackEvent && $event->description === 'cadangan-harian');
}

/**
 * Evaluasi config/backup.php dengan BACKUP_TIME tertentu (dan kembalikan setelahnya).
 *
 * @return array<string, mixed>
 */
function backupJobConfigWith(string $time): array
{
    $previous = [$_ENV['BACKUP_TIME'] ?? null, $_SERVER['BACKUP_TIME'] ?? null, getenv('BACKUP_TIME')];
    $_ENV['BACKUP_TIME'] = $_SERVER['BACKUP_TIME'] = $time;
    putenv("BACKUP_TIME={$time}");

    try {
        return require base_path('config/backup.php');
    } finally {
        foreach (['_ENV', '_SERVER'] as $i => $global) {
            if ($previous[$i] === null) {
                unset($GLOBALS[$global]['BACKUP_TIME']);
            } else {
                $GLOBALS[$global]['BACKUP_TIME'] = $previous[$i];
            }
        }

        $previous[2] === false ? putenv('BACKUP_TIME') : putenv("BACKUP_TIME={$previous[2]}");
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Jadwal
// ---------------------------------------------------------------------------------------------------------------

it('BackupJob berjalan langsung di penjadwal, bukan lewat antrean (produksi hanya punya cron schedule:run)', function () {
    expect(new BackupJob)->not->toBeInstanceOf(ShouldQueue::class);
});

it('terjadwal setiap hari pukul 02.00 zona Asia/Jakarta dengan nama cadangan-harian (SDD 3.8)', function () {
    $event = backupJobEvent(backupJobSchedule(['backup.enabled' => true, 'backup.time' => '02:00']));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 2 * * *')
        ->and($event->timezone)->toBe('Asia/Jakarta')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(120);
});

it('penjadwal menjalankan cadangan tepat pukul 02.00 Jakarta, tidak sebelum atau sesudahnya', function (string $time, bool $due) {
    $event = backupJobEvent(backupJobSchedule(['backup.enabled' => true, 'backup.time' => '02:00']));
    $this->travelTo(jakarta($time));

    expect($event->isDue(app()))->toBe($due);
})->with([
    'tepat 02.00' => ['2026-12-08 02:00:00', true],
    'sebelum 02.00' => ['2026-12-08 01:59:00', false],
    'sesudah 02.00' => ['2026-12-08 02:01:00', false],
    'siang hari' => ['2026-12-08 14:00:00', false],
    '02.00 UTC bukan 02.00 Jakarta' => ['2026-12-08 09:00:00', false],
]);

it('jam cadangan dapat diatur lewat konfigurasi', function (string $time, string $expression) {
    $event = backupJobEvent(backupJobSchedule(['backup.enabled' => true, 'backup.time' => $time]));

    expect($event->expression)->toBe($expression);
})->with([
    '03.30' => ['03:30', '30 3 * * *'],
    'satu digit jam' => ['5:15', '15 5 * * *'],
    'tengah malam' => ['00:00', '0 0 * * *'],
    '23.59' => ['23:59', '59 23 * * *'],
]);

it('BACKUP_ENABLED=false mematikan jadwal cadangan tetapi pengingat tetap terjadwal', function () {
    $schedule = backupJobSchedule(['backup.enabled' => false]);
    $names = collect($schedule->events())->pluck('description')->all();

    expect(backupJobEvent($schedule))->toBeNull()
        ->and($names)->toContain('pengingat-harian')
        ->and($names)->not->toContain('cadangan-harian');
});

it('BACKUP_TIME yang salah bentuk jatuh ke 02:00 agar penjadwal tidak salah jalan', function (string $input, string $expected) {
    expect(backupJobConfigWith($input)['time'])->toBe($expected);
})->with([
    'sah' => ['04:15', '04:15'],
    'satu digit jam sah' => ['4:15', '4:15'],
    'jam 24' => ['24:00', '02:00'],
    'menit 60' => ['02:60', '02:00'],
    'teks' => ['2am', '02:00'],
    'kosong' => ['', '02:00'],
    'ada detik' => ['02:00:30', '02:00'],
    'spasi' => [' 02:00', '02:00'],
]);

// ---------------------------------------------------------------------------------------------------------------
// Hasil: berhasil
// ---------------------------------------------------------------------------------------------------------------

it('cadangan berhasil dicatat di log dan tidak mengirim email', function () {
    Log::spy();

    BackupJob::dispatchSync();

    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message) => str_contains($message, 'Cadangan harian selesai')
        && str_contains($message, 'autowrap-20261208-020000.sql.gz.enc')
        && str_contains($message, '3 tabel'));
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');

    expect(backupJobMails())->toBe([])
        ->and(BackupTestKit::names('backups'))->toBe(['autowrap-20261208-020000.sql.gz.enc'])
        ->and(BackupTestKit::names('backups_offsite'))->toBe(['autowrap-20261208-020000.sql.gz.enc']);
});

it('penjadwal menjalankan acara cadangan-harian dan menghasilkan cadangan', function () {
    $event = backupJobEvent(backupJobSchedule(['backup.enabled' => true, 'backup.time' => '02:00']));

    $event->run(app());

    expect(BackupTestKit::names('backups'))->toBe(['autowrap-20261208-020000.sql.gz.enc'])
        ->and($this->dumper->dumps)->toBe(1);
});

// ---------------------------------------------------------------------------------------------------------------
// Hasil: gagal
// ---------------------------------------------------------------------------------------------------------------

it('cadangan gagal: dicatat sebagai error, Pemilik diemail dengan penyebabnya, dan galat dilempar ulang', function () {
    Log::spy();
    $this->dumper->failDump = BackupFailed::dumpFailed('Access denied for user root');

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class, 'Access denied for user root');

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message) => str_contains($message, 'Cadangan harian GAGAL')
        && str_contains($message, 'Access denied for user root'));

    $mails = backupJobMails();

    expect($mails)->toHaveCount(1)
        ->and($mails[0]['to'])->toBe(['pemilik@autowrap.test'])
        ->and($mails[0]['subject'])->toBe('[317 Autowrap] Cadangan basis data GAGAL, 8 Des 2026')
        ->and($mails[0]['body'])->toContain('GAGAL dibuat')
        ->and($mails[0]['body'])->toContain('Selasa, 8 Des 2026 pukul 02.00 WIB')
        ->and($mails[0]['body'])->toContain('Access denied for user root')
        ->and($mails[0]['body'])->toContain('php artisan backup:run')
        ->and($mails[0]['body'])->toContain('tidak ada cadangan yang dapat ditemukan');
});

it('email kegagalan menyebut cadangan terakhir yang berhasil', function () {
    BackupTestKit::plant('2026-12-07 02:00:00', content: str_repeat('x', 2048));
    $this->dumper->failDump = BackupFailed::dumpFailed('disk penuh');

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class);

    expect(backupJobMails()[0]['body'])->toContain('autowrap-20261207-020000.sql.gz.enc (7 Des 2026 pukul 02.00, 2,0 KB)');
});

it('kunci enkripsi yang belum diisi dilaporkan jelas ke Pemilik', function () {
    config(['backup.encryption_key' => null]);

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class, 'BACKUP_ENCRYPTION_KEY belum diisi');

    expect(backupJobMails())->toHaveCount(1)
        ->and(backupJobMails()[0]['body'])->toContain('BACKUP_ENCRYPTION_KEY belum diisi')
        ->and($this->dumper->dumps)->toBe(0);
});

it('disk cadangan yang tidak terjangkau tidak menggagalkan pembuatan email peringatan', function () {
    backupJobBreak('backups', 'writeStream', 'x');

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class, 'disk penuh (simulasi)');

    expect(backupJobMails())->toHaveCount(1)
        ->and(backupJobMails()[0]['body'])->toContain('disk penuh (simulasi)');
});

// ---------------------------------------------------------------------------------------------------------------
// Hasil: sebagian berhasil
// ---------------------------------------------------------------------------------------------------------------

it('salinan offsite yang gagal: cadangan utama ada, dicatat warning, dan Pemilik diemail tanpa galat dilempar', function () {
    Log::spy();
    backupJobBreak('backups_offsite', 'writeStream', 'x');

    BackupJob::dispatchSync();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'Cadangan harian selesai dengan peringatan')
        && str_contains($message, 'Salinan offsite'));
    Log::shouldNotHaveReceived('error');

    $mails = backupJobMails();

    expect(BackupTestKit::names('backups'))->toBe(['autowrap-20261208-020000.sql.gz.enc'])
        ->and($mails)->toHaveCount(1)
        ->and($mails[0]['subject'])->toBe('[317 Autowrap] Cadangan basis data TIDAK LENGKAP, 8 Des 2026')
        ->and($mails[0]['body'])->toContain('autowrap-20261208-020000.sql.gz.enc')
        ->and($mails[0]['body'])->toContain('TIDAK ADA salinan offsite')
        ->and($mails[0]['body'])->toContain('disk penuh (simulasi)')
        ->and($mails[0]['body'])->toContain('php artisan backup:run');
});

// ---------------------------------------------------------------------------------------------------------------
// Penerima email
// ---------------------------------------------------------------------------------------------------------------

it('email hanya dikirim ke Pemilik aktif, masing-masing satu email, tidak ke Kasir atau Teknisi atau Pemilik nonaktif', function () {
    User::factory()->pemilik()->create(['email' => 'pemilik2@autowrap.test']);
    User::factory()->pemilik()->create(['email' => 'pemilik-nonaktif@autowrap.test', 'is_active' => false]);
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);
    User::factory()->teknisi()->create(['email' => 'teknisi@autowrap.test']);
    $this->dumper->failDump = BackupFailed::dumpFailed('gagal');

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class);

    $recipients = collect(backupJobMails())->pluck('to')->flatten()->sort()->values()->all();

    expect($recipients)->toBe(['pemilik2@autowrap.test', 'pemilik@autowrap.test'])
        ->and(backupJobMails())->toHaveCount(2);
});

it('BACKUP_ALERT_OWNER=false mematikan email tetapi galat tetap dicatat dan dilempar', function () {
    Log::spy();
    config(['backup.alert_owner' => false]);
    $this->dumper->failDump = BackupFailed::dumpFailed('gagal');

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class);

    Log::shouldHaveReceived('error')->once();

    expect(backupJobMails())->toBe([]);
});

it('tanpa Pemilik aktif tidak ada email dan tidak ada galat tambahan, hanya catatan di log', function () {
    Log::spy();
    User::query()->update(['is_active' => false]);
    $this->dumper->failDump = BackupFailed::dumpFailed('gagal');

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class, 'gagal');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'tidak ada Pemilik aktif'));

    expect(backupJobMails())->toBe([]);
});

it('email yang gagal terkirim tidak menutupi galat cadangan dan tidak menghentikan Pemilik lain', function () {
    Log::spy();
    User::factory()->pemilik()->create(['email' => 'pemilik2@autowrap.test']);
    $this->dumper->failDump = BackupFailed::dumpFailed('akar masalah cadangan');

    $attempts = [];
    Mail::shouldReceive('raw')->twice()->andReturnUsing(function (string $body, Closure $callback) use (&$attempts) {
        $attempts[] = $body;

        if (count($attempts) === 1) {
            throw new RuntimeException('SMTP tidak terjangkau');
        }
    });

    expect(fn () => BackupJob::dispatchSync())->toThrow(BackupFailed::class, 'akar masalah cadangan');

    Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_contains($message, 'gagal dikirim ke') && str_contains($message, 'SMTP tidak terjangkau'));

    expect($attempts)->toHaveCount(2);
});
