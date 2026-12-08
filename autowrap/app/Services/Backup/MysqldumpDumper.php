<?php

namespace App\Services\Backup;

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupFailed;
use App\Support\Backup\BackupWorkspace;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * DatabaseDumper sungguhan: memanggil mysqldump dan mysql (T-411, SDD 3.10.11 "mysqldump --single-transaction").
 *
 *  - Kata sandi TIDAK dilewatkan di baris perintah (terlihat di daftar proses), melainkan lewat berkas
 *    --defaults-extra-file sementara berizin 0600 di folder kerja yang dibuang sesudahnya.
 *  - Perintah berupa larik (tanpa shell), sehingga nama berkas/basis data tidak dapat menyisipkan perintah.
 *  - mysqldump menulis lewat --result-file: di Windows keluaran standar mengubah "\n" menjadi "\r\n" dan merusak dump.
 *  - Galat ditampilkan tanpa kata sandi.
 */
final class MysqldumpDumper implements DatabaseDumper
{
    /**
     * @param  array<string, mixed>  $connection  isi config('database.connections.<koneksi mysql>')
     * @param  list<string>  $options  opsi mysqldump tambahan (bentuk --opsi=nilai)
     */
    public function __construct(
        private readonly array $connection,
        private readonly string $mysqldump,
        private readonly string $mysql,
        private readonly array $options,
        private readonly int $timeout,
        private readonly string $tempDirectory,
    ) {}

    /**
     * Dari konfigurasi aplikasi: koneksi bawaan (harus MySQL) dan kunci `backup.*`.
     *
     * @throws BackupFailed koneksi bawaan bukan MySQL
     */
    public static function fromConfig(): self
    {
        $name = (string) config('database.default');
        $connection = config("database.connections.{$name}");

        if (! is_array($connection) || ($connection['driver'] ?? null) !== 'mysql') {
            throw BackupFailed::unsupportedConnection(is_array($connection) ? (string) ($connection['driver'] ?? $name) : $name);
        }

        return new self(
            $connection,
            (string) config('backup.mysqldump_path'),
            (string) config('backup.mysql_path'),
            self::parseOptions((string) config('backup.mysqldump_options')),
            max(30, (int) config('backup.timeout')),
            (string) config('backup.temp_directory'),
        );
    }

    /**
     * Pecah isian BACKUP_MYSQLDUMP_OPTIONS (dipisah spasi) menjadi larik argumen. Hanya yang berawalan "-" yang
     * diterima; sisanya dibuang agar tidak dibaca mysqldump sebagai nama basis data atau tabel.
     *
     * @return list<string>
     */
    public static function parseOptions(string $raw): array
    {
        $tokens = preg_split('/\s+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($tokens, fn (string $token): bool => str_starts_with($token, '-')));
    }

    /**
     * Nama basis data yang aman disisipkan ke perintah SQL: huruf, angka, "_" dan "$", paling banyak 64 karakter.
     */
    public static function isValidDatabaseName(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_$]{1,64}$/', $name) === 1;
    }

    public function database(): string
    {
        return (string) ($this->connection['database'] ?? '');
    }

    public function dump(string $file): void
    {
        $database = $this->database();

        if ($database === '') {
            throw BackupFailed::dumpFailed('nama basis data (DB_DATABASE) kosong.');
        }

        $workspace = BackupWorkspace::create($this->tempDirectory);

        try {
            $command = [
                $this->mysqldump,
                '--defaults-extra-file='.$this->writeDefaultsFile($workspace),
                ...$this->options,
                '--result-file='.$file,
                $database,
            ];

            $this->execute($command, null, 'mysqldump', BackupFailed::dumpFailed(...));
        } finally {
            $workspace->dispose();
        }

        if (! is_file($file) || filesize($file) === 0) {
            throw BackupFailed::dumpFailed('hasil dump kosong.');
        }
    }

    public function restore(string $file, string $database, bool $create = false): void
    {
        if (! self::isValidDatabaseName($database)) {
            throw BackupFailed::invalidDatabaseName($database);
        }

        if (! is_file($file)) {
            throw BackupFailed::restoreFailed('berkas dump tidak ditemukan.');
        }

        $workspace = BackupWorkspace::create($this->tempDirectory);

        try {
            $defaults = '--defaults-extra-file='.$this->writeDefaultsFile($workspace);

            if ($create) {
                $this->execute(
                    [$this->mysql, $defaults, '--execute=CREATE DATABASE IF NOT EXISTS `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'],
                    null,
                    'mysql',
                    BackupFailed::restoreFailed(...),
                );
            }

            $this->execute(
                [$this->mysql, $defaults, '--default-character-set=utf8mb4', $database],
                $file,
                'mysql',
                BackupFailed::restoreFailed(...),
            );
        } finally {
            $workspace->dispose();
        }
    }

    /**
     * @param  list<string>  $command
     * @param  callable(string, ?Throwable=): BackupFailed  $failure
     */
    private function execute(array $command, ?string $inputFile, string $tool, callable $failure): void
    {
        $binary = $command[0];

        if ((str_contains($binary, '/') || str_contains($binary, '\\')) && ! is_file($binary)) {
            $key = $tool === 'mysqldump' ? 'BACKUP_MYSQLDUMP_PATH' : 'BACKUP_MYSQL_PATH';

            throw $failure("{$tool} tidak ditemukan di {$binary}. Periksa {$key} di .env.");
        }

        $process = new Process($command, null, null, null, (float) $this->timeout);
        $handle = null;

        try {
            if ($inputFile !== null) {
                $handle = fopen($inputFile, 'rb');

                if ($handle === false) {
                    throw $failure('berkas dump tidak dapat dibaca.');
                }

                $process->setInput($handle);
            }

            $process->run();
        } catch (ProcessTimedOutException $e) {
            throw $failure("{$tool} melebihi batas waktu {$this->timeout} detik. Naikkan BACKUP_TIMEOUT bila basis data besar.", $e);
        } catch (BackupFailed $e) {
            throw $e;
        } catch (Throwable $e) {
            throw $failure("{$tool} tidak dapat dijalankan (".$this->scrub($e->getMessage()).').', $e);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        if (! $process->isSuccessful()) {
            $detail = trim($process->getErrorOutput());
            $detail = $detail !== '' ? $detail : trim($process->getOutput());
            $detail = $detail !== '' ? $detail : 'kode keluar '.$process->getExitCode();

            throw $failure($this->scrub($detail));
        }
    }

    /**
     * Tulis berkas opsi klien MySQL (kredensial) ke folder kerja, berizin 0600.
     */
    private function writeDefaultsFile(BackupWorkspace $workspace): string
    {
        $lines = [
            '[client]',
            'user="'.$this->escape((string) ($this->connection['username'] ?? '')).'"',
            'password="'.$this->escape((string) ($this->connection['password'] ?? '')).'"',
        ];

        $socket = (string) ($this->connection['unix_socket'] ?? '');

        if ($socket !== '') {
            $lines[] = 'socket="'.$this->escape($socket).'"';
        } else {
            $lines[] = 'host="'.$this->escape((string) ($this->connection['host'] ?? '127.0.0.1')).'"';
            $lines[] = 'port='.(int) ($this->connection['port'] ?? 3306);
        }

        $path = $workspace->path('client.cnf');

        // Dibuat kosong dan dibatasi izinnya DULU, baru diisi, agar kata sandi tidak pernah ada di berkas yang terbaca orang lain.
        touch($path);
        @chmod($path, 0600);

        if (file_put_contents($path, implode("\n", $lines)."\n", LOCK_EX) === false) {
            throw BackupFailed::writeFailed('berkas kredensial sementara');
        }

        return $path;
    }

    /**
     * Isi nilai di dalam tanda kutip berkas opsi MySQL: \ dan " harus di-escape.
     */
    private function escape(string $value): string
    {
        return strtr($value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']);
    }

    /**
     * Buang kata sandi dari teks galat dan batasi panjangnya.
     */
    private function scrub(string $text): string
    {
        $password = (string) ($this->connection['password'] ?? '');

        if ($password !== '') {
            $text = str_replace($password, '***', $text);
        }

        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        return mb_strlen($text) > 400 ? mb_substr($text, 0, 400).'...' : $text;
    }
}
