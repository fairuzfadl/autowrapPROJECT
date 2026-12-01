<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum PaymentMethod: string
{
    use HasValues;

    case Tunai = 'tunai';
    case Qris = 'qris';
    case Transfer = 'transfer';
    case Dp = 'dp';

    public function label(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::Qris => 'QRIS',
            self::Transfer => 'Transfer',
            self::Dp => 'DP (uang muka)',
        };
    }
}
