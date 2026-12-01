<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Tahap pengerjaan (SDD 3.4). Alur berurutan:
 * menunggu -> dikerjakan -> qc -> selesai -> diambil. Batal berada di luar alur.
 */
enum Stage: string
{
    use HasValues;

    case Menunggu = 'menunggu';
    case Dikerjakan = 'dikerjakan';
    case Qc = 'qc';
    case Selesai = 'selesai';
    case Diambil = 'diambil';
    case Batal = 'batal';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Dikerjakan => 'Dikerjakan',
            self::Qc => 'Pemeriksaan akhir (QC)',
            self::Selesai => 'Selesai',
            self::Diambil => 'Diambil',
            self::Batal => 'Batal',
        };
    }

    /**
     * Urutan alur normal (tanpa Batal).
     *
     * @return list<Stage>
     */
    public static function flow(): array
    {
        return [self::Menunggu, self::Dikerjakan, self::Qc, self::Selesai, self::Diambil];
    }

    /**
     * Tahap berikutnya di alur; null untuk Diambil dan Batal.
     */
    public function next(): ?self
    {
        $flow = self::flow();
        $index = array_search($this, $flow, true);

        if ($index === false) {
            return null;
        }

        return $flow[$index + 1] ?? null;
    }

    /**
     * Tahap sebelumnya di alur; null untuk Menunggu dan Batal.
     */
    public function previous(): ?self
    {
        $flow = self::flow();
        $index = array_search($this, $flow, true);

        if ($index === false || $index === 0) {
            return null;
        }

        return $flow[$index - 1];
    }

    /**
     * Pesanan masih berjalan (Menunggu, Dikerjakan, QC). Dasar status "Terlambat".
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Menunggu, self::Dikerjakan, self::Qc], true);
    }
}
