<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum PhotoType: string
{
    use HasValues;

    case Sebelum = 'sebelum';
    case Sesudah = 'sesudah';

    public function label(): string
    {
        return match ($this) {
            self::Sebelum => 'Sebelum',
            self::Sesudah => 'Sesudah',
        };
    }
}
