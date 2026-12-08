<?php

namespace App\Support\Backup;

/**
 * Hasil memeriksa satu cadangan (T-411): dekripsi (kunci benar, tidak rusak, tidak terpotong), dekompresi gzip
 * sampai akhir, dan dump SQL utuh (ada baris penutup mysqldump dan minimal satu tabel).
 */
final readonly class BackupVerification
{
    public function __construct(
        public bool $ok,
        public ?string $problem,
        public int $tables,
        public int $sqlBytes,
        public int $fileBytes,
    ) {}

    public static function passed(int $tables, int $sqlBytes, int $fileBytes): self
    {
        return new self(true, null, $tables, $sqlBytes, $fileBytes);
    }

    public static function failed(string $problem, int $fileBytes = 0, int $tables = 0, int $sqlBytes = 0): self
    {
        return new self(false, $problem, $tables, $sqlBytes, $fileBytes);
    }

    /**
     * @return array{ok: bool, problem: ?string, tables: int, sql_bytes: int, file_bytes: int}
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'problem' => $this->problem,
            'tables' => $this->tables,
            'sql_bytes' => $this->sqlBytes,
            'file_bytes' => $this->fileBytes,
        ];
    }
}
