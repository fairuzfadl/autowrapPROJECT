<?php

namespace App\Support;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use RuntimeException;

/**
 * Pembuat kode booking `BK-yymmdd-XXXX` (SDD 3.8).
 *
 * XXXX = 4 karakter acak dari alfabet tanpa 0, O, 1, I (32 simbol, sekitar 1 juta kombinasi
 * per hari). Dibuat ulang bila kode sudah ada di `bookings.booking_code`. UNIQUE di basis data
 * tetap jaring pengaman terakhir untuk kasus balapan.
 */
final class BookingCodeGenerator
{
    /** Tanpa 0, O, 1, I agar tidak keliru dibaca/dieja lewat telepon. */
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const SUFFIX_LENGTH = 4;

    public const MAX_ATTEMPTS = 50;

    /** @var (Closure(int, int): int)|null */
    private static ?Closure $randomizer = null;

    /**
     * Buat kode booking baru yang belum dipakai.
     *
     * @param  CarbonInterface|null  $date  tanggal untuk bagian yymmdd; bawaan hari ini (Asia/Jakarta)
     */
    public static function next(?CarbonInterface $date = null): string
    {
        // now() (bukan CarbonImmutable::now()) agar ikut dibekukan oleh travelTo()/setTestNow() di tes.
        $day = CarbonImmutable::instance($date ?? now())->setTimezone(TimeHelper::TIMEZONE);
        $prefix = 'BK-'.$day->format('ymd').'-';

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $code = $prefix.self::randomSuffix();

            if (! Booking::query()->where('booking_code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Gagal membuat kode booking unik setelah '.self::MAX_ATTEMPTS.' percobaan.');
    }

    /**
     * Ganti sumber acak (khusus pengujian). Closure menerima (min, max) dan mengembalikan int.
     * Panggil dengan null untuk memulihkan random_int().
     *
     * @param  (Closure(int, int): int)|null  $randomizer
     */
    public static function useRandomizer(?Closure $randomizer): void
    {
        self::$randomizer = $randomizer;
    }

    private static function randomSuffix(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $suffix = '';

        for ($i = 0; $i < self::SUFFIX_LENGTH; $i++) {
            $index = self::$randomizer !== null
                ? (self::$randomizer)(0, $max)
                : random_int(0, $max);

            $suffix .= self::ALPHABET[$index];
        }

        return $suffix;
    }
}
