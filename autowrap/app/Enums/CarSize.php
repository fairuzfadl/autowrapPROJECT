<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum CarSize: string
{
    use HasValues;

    case Kecil = 'kecil';
    case Sedang = 'sedang';
    case Besar = 'besar';

    public function label(): string
    {
        return match ($this) {
            self::Kecil => 'Kecil',
            self::Sedang => 'Sedang',
            self::Besar => 'Besar (SUV)',
        };
    }
}
