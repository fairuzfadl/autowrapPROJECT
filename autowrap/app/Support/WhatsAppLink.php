<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Pembuat tautan wa.me (R1-R2: tombol "Kirim WhatsApp" membuka WhatsApp dengan draf terisi).
 *
 * Format: https://wa.me/{nomor 62...}?text={teks}. Nomor hanya digit tanpa "+". Teks di-encode
 * dengan rawurlencode (spasi menjadi %20, baris baru %0A) karena sebagian versi WhatsApp menampilkan
 * "+" apa adanya.
 */
final class WhatsAppLink
{
    public const BASE_URL = 'https://wa.me/';

    /**
     * Nomor internasional tanpa "+": 8-15 digit dan tidak diawali 0. Nomor anonim hasil anonimisasi
     * ("x12") dan nomor kosong ditolak.
     */
    public static function isValidNumber(string $number): bool
    {
        return preg_match('/^[1-9]\d{7,14}$/', $number) === 1;
    }

    /**
     * @throws InvalidArgumentException bila nomor bukan nomor internasional yang valid
     */
    public static function make(string $number, string $text): string
    {
        if (! self::isValidNumber($number)) {
            throw new InvalidArgumentException('Nomor WhatsApp tidak valid untuk tautan wa.me.');
        }

        return self::BASE_URL.$number.'?text='.rawurlencode($text);
    }
}
