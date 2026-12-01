<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum MessageChannel: string
{
    use HasValues;

    /** Tautan wa.me yang diklik Kasir (R1-R2). */
    case Tautan = 'tautan';

    /** WhatsApp Cloud API (R3). */
    case Api = 'api';

    public function label(): string
    {
        return match ($this) {
            self::Tautan => 'Tautan WhatsApp',
            self::Api => 'WhatsApp otomatis',
        };
    }
}
