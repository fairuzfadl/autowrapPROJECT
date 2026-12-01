<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum StockMovementType: string
{
    use HasValues;

    case Masuk = 'masuk';
    case Keluar = 'keluar';
    case Kembali = 'kembali';

    public function label(): string
    {
        return match ($this) {
            self::Masuk => 'Masuk',
            self::Keluar => 'Keluar',
            self::Kembali => 'Dikembalikan',
        };
    }
}
