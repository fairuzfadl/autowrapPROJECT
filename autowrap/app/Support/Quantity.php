<?php

namespace App\Support;

/**
 * Pembantu jumlah bahan (stok, takaran, batas minimum). Kolom bertipe DECIMAL(12,2), dan seperti uang,
 * jumlah dihitung sebagai bilangan bulat satuan-per-seratus ("hundredths": 12,50 = 1250) agar tidak ada
 * galat pembulatan float. Kolom di basis data tetap diperbarui lewat aritmetika desimal SQL (lihat
 * InventoryService); kelas ini hanya mengurai isian, membandingkan, menjumlah di PHP, dan memformat tampilan.
 */
final class Quantity
{
    /** Batas atas DECIMAL(12,2): 10 digit bulat + 2 desimal. */
    public const MAX_UNITS = 999_999_999_999;

    /**
     * Isian ke bentuk baku "1250.00" (dua desimal, titik), atau null bila bukan jumlah yang sah: negatif,
     * huruf, notasi ilmiah, lebih dari dua desimal, atau melebihi kapasitas kolom. Pecahan boleh memakai
     * titik atau koma ("1,5" dan "1.5" sama-sama 1.50); pemisah ribuan TIDAK diterima ("1.250" ditolak
     * karena tiga desimal, bukan dibaca 1250) supaya salah ketik tidak diam-diam mengubah jumlah.
     */
    public static function normalize(int|float|string|null $value): ?string
    {
        $units = self::parse($value);

        return $units === null ? null : self::fromUnits($units);
    }

    /**
     * Seperti normalize(), tetapi hasilnya bilangan bulat satuan-per-seratus (12,50 -> 1250), atau null.
     */
    public static function parse(int|float|string|null $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return $value >= 0 && $value <= intdiv(self::MAX_UNITS, 100) ? $value * 100 : null;
        }

        if (is_float($value)) {
            if (! is_finite($value) || $value < 0) {
                return null;
            }

            $scaled = $value * 100;

            // Hanya float yang benar-benar dua desimal (0.1 + 0.2 bukan jumlah yang sah).
            if (abs($scaled - round($scaled)) > 1e-6 || $scaled > self::MAX_UNITS) {
                return null;
            }

            return (int) round($scaled);
        }

        if (preg_match('/^(\d{1,10})(?:[.,](\d{1,2}))?$/', trim($value), $m) !== 1) {
            return null;
        }

        $units = ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');

        return $units <= self::MAX_UNITS ? $units : null;
    }

    /**
     * Bilangan bulat satuan-per-seratus ke teks desimal baku "12.50" ("-3.05" untuk negatif).
     */
    public static function fromUnits(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $abs = abs($units);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * Nilai kolom DECIMAL (string "12.50", int, atau null = 0) ke satuan-per-seratus. Tidak melempar;
     * kolom berasal dari basis data kita sendiri. Boleh negatif (stok yang terlanjur minus).
     */
    public static function units(int|float|string|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        if (is_string($value) && preg_match('/^(-?)(\d+)(?:\.(\d{1,2})\d*)?$/', trim($value), $m) === 1) {
            $units = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '', 2, '0');

            return $m[1] === '-' ? -$units : $units;
        }

        return is_numeric($value) ? (int) round(((float) $value) * 100) : 0;
    }

    /**
     * Tampilan gaya Indonesia: pemisah ribuan titik, desimal koma, nol di belakang koma dibuang.
     * "1250.00" -> "1.250", "1250.50" -> "1.250,5", "-3.05" -> "-3,05", null -> "0".
     */
    public static function display(int|float|string|null $value): string
    {
        $units = self::units($value);
        $sign = $units < 0 ? '-' : '';
        $abs = abs($units);

        $whole = number_format(intdiv($abs, 100), 0, ',', '.');
        $fraction = rtrim(sprintf('%02d', $abs % 100), '0');

        return $sign.$whole.($fraction === '' ? '' : ','.$fraction);
    }

    /**
     * Jumlah dengan satuan untuk tampilan: "1.250,5 ml".
     */
    public static function withUnit(int|float|string|null $value, string $unit): string
    {
        return trim(self::display($value).' '.$unit);
    }
}
