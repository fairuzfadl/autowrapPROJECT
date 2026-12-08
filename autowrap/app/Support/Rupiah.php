<?php

namespace App\Support;

/**
 * Pembantu uang rupiah. Kolom uang bertipe DECIMAL(12,2) di basis data, tetapi nilainya selalu
 * rupiah bulat ("350000.00"), jadi seluruh perhitungan aplikasi memakai bilangan bulat (int)
 * agar tidak ada galat pembulatan desimal. Tanpa bcmath dan tanpa float untuk menjumlah.
 */
final class Rupiah
{
    /**
     * Nilai dari basis data atau model ke rupiah bulat. Menerima int, "350000", "350000.00", atau null (0).
     * Pecahan dibulatkan ke rupiah terdekat (separuh ke atas); tidak melempar untuk isi yang tidak numerik
     * (dianggap 0), karena pemanggil adalah kode kita sendiri yang membaca kolom DECIMAL.
     */
    public static function fromDecimal(int|string|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) round((float) $value) : 0;
    }

    /**
     * Isian pengguna ke rupiah bulat, atau null bila bukan rupiah bulat: pecahan bukan nol ("100000.50"),
     * huruf, notasi ilmiah, atau kosong. Angka dengan pecahan nol ("100000.00") diterima.
     */
    public static function parseWhole(int|string $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        $clean = trim($value);

        if (preg_match('/^(-?\d{1,15})(?:\.0+)?$/', $clean, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    /**
     * Format tampilan: "Rp350.000" (titik pemisah ribuan, tanpa desimal), "-Rp5.000" untuk negatif.
     */
    public static function format(int $amount): string
    {
        return ($amount < 0 ? '-' : '').'Rp'.number_format(abs($amount), 0, ',', '.');
    }
}
