<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Format unduhan laporan S8 (FR-21, keputusan S0 #5: Excel dan CSV; PDF hanya untuk nota).
 */
enum ReportFormat: string
{
    use HasValues;

    case Xlsx = 'xlsx';
    case Csv = 'csv';

    public function label(): string
    {
        return match ($this) {
            self::Xlsx => 'Excel (.xlsx)',
            self::Csv => 'CSV (.csv)',
        };
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Csv => 'text/csv; charset=UTF-8',
        };
    }
}
