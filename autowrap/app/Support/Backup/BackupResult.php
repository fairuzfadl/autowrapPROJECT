<?php

namespace App\Support\Backup;

use Carbon\CarbonImmutable;

/**
 * Hasil satu kali BackupService::run() yang BERHASIL membuat dan memverifikasi cadangan di disk utama (T-411).
 * Kegagalan total dilempar sebagai BackupFailed, bukan dikembalikan di sini. Masalah yang tidak membatalkan
 * cadangan (salinan offsite gagal, pembersihan gagal) ada di $warnings dan membuat hasil tidak "lengkap".
 */
final readonly class BackupResult
{
    /**
     * @param  list<string>  $pruned  nama berkas lama yang dibuang, berformat "disk:nama"
     * @param  list<string>  $warnings  pesan Indonesia siap tampil dan siap dikirim ke Pemilik
     */
    public function __construct(
        public BackupFile $file,
        public ?BackupFile $offsite,
        public BackupVerification $verification,
        public int $sqlBytes,
        public int $durationMs,
        public array $pruned,
        public array $warnings,
        public CarbonImmutable $startedAt,
    ) {}

    public function hasWarnings(): bool
    {
        return $this->warnings !== [];
    }

    /**
     * Cadangan utama ada dan salinan offsite ada, tanpa peringatan.
     */
    public function isComplete(): bool
    {
        return $this->offsite !== null && ! $this->hasWarnings();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'file' => $this->file->toArray(),
            'offsite' => $this->offsite?->toArray(),
            'tables' => $this->verification->tables,
            'sql_bytes' => $this->sqlBytes,
            'duration_ms' => $this->durationMs,
            'pruned' => $this->pruned,
            'warnings' => $this->warnings,
            'started_at' => $this->startedAt->format('Y-m-d H:i:s'),
            'complete' => $this->isComplete(),
        ];
    }
}
