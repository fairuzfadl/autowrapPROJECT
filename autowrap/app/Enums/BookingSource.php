<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum BookingSource: string
{
    use HasValues;

    case Online = 'online';
    case Walkin = 'walkin';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Online',
            self::Walkin => 'Walk-in',
        };
    }
}
