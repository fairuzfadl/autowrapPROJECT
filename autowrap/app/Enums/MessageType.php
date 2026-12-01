<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum MessageType: string
{
    use HasValues;

    case Selesai = 'selesai';
    case Pengingat = 'pengingat';

    public function label(): string
    {
        return match ($this) {
            self::Selesai => 'Pesanan selesai',
            self::Pengingat => 'Pengingat',
        };
    }
}
