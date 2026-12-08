<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Periode laporan S8: tab Harian atau Bulanan (FR-20.1).
 */
enum ReportPeriod: string
{
    use HasValues;

    case Harian = 'harian';
    case Bulanan = 'bulanan';

    public function label(): string
    {
        return match ($this) {
            self::Harian => 'Harian',
            self::Bulanan => 'Bulanan',
        };
    }
}
