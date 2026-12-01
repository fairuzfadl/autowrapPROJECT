<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum ReminderStatus: string
{
    use HasValues;

    case Menunggu = 'menunggu';
    case Terkirim = 'terkirim';
    case Dilewati = 'dilewati';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Terkirim => 'Terkirim',
            self::Dilewati => 'Dilewati',
        };
    }
}
