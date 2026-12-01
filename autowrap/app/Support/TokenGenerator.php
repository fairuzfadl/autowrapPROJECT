<?php

namespace App\Support;

/**
 * Token acak untuk tautan khusus pelanggan (`bookings.tracking_token`, `invoices.public_token`).
 */
final class TokenGenerator
{
    /**
     * 32 karakter URL-safe (huruf, angka, '-' dan '_') dari 24 byte CSPRNG (192 bit).
     * 24 byte tepat menjadi 32 karakter base64 tanpa padding.
     */
    public static function make32(): string
    {
        return strtr(base64_encode(random_bytes(24)), '+/', '-_');
    }
}
