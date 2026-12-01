<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Pembantu waktu M0 Core. Semua hasil dalam zona Asia/Jakarta.
 *
 * Slot = 30 menit (SDD 1.4, SLOT_MIN). Konstanta ini sengaja tetap: slot yang sudah
 * tersimpan di `booking_slots` bergantung padanya.
 */
final class TimeHelper
{
    public const TIMEZONE = 'Asia/Jakarta';

    public const SLOT_MINUTES = 30;

    /**
     * Bulatkan ke atas ke awal slot 30 menit berikutnya. Waktu yang sudah tepat di batas
     * slot dikembalikan apa adanya. Contoh: 10:05 -> 10:30, 10:30 -> 10:30, 10:31 -> 11:00.
     */
    public static function roundUpToSlot(CarbonInterface $t): CarbonImmutable
    {
        $local = self::toLocal($t);
        $floor = self::floorToSlot($local);

        return $floor->equalTo($local) ? $floor : $floor->addMinutes(self::SLOT_MINUTES);
    }

    /**
     * Awal slot yang memuat waktu $t (pembulatan ke bawah).
     */
    public static function floorToSlot(CarbonInterface $t): CarbonImmutable
    {
        $local = self::toLocal($t);
        $minute = intdiv((int) $local->format('i'), self::SLOT_MINUTES) * self::SLOT_MINUTES;

        return $local->setTime((int) $local->format('G'), $minute, 0, 0);
    }

    /**
     * Daftar awal slot 30 menit yang disentuh interval [$start, $end). Awal interval
     * dibulatkan ke bawah ke batas slot; $end bersifat eksklusif.
     * Contoh: 10:00-11:30 -> [10:00, 10:30, 11:00]. Mengembalikan [] bila $end <= $start.
     *
     * @return list<CarbonImmutable>
     */
    public static function slotsBetween(CarbonInterface $start, CarbonInterface $end): array
    {
        $startLocal = self::toLocal($start);
        $endLocal = self::toLocal($end);

        if ($endLocal->lessThanOrEqualTo($startLocal)) {
            return [];
        }

        $slots = [];
        $cursor = self::floorToSlot($startLocal);

        while ($cursor->lessThan($endLocal)) {
            $slots[] = $cursor;
            $cursor = $cursor->addMinutes(self::SLOT_MINUTES);
        }

        return $slots;
    }

    /**
     * Jumlah slot yang dibutuhkan layanan berdurasi $durationMinutes: ceil(d / 30).
     * Contoh: 60 -> 2, 90 -> 3, 91 -> 4.
     */
    public static function slotsNeeded(int $durationMinutes): int
    {
        if ($durationMinutes < 1) {
            throw new InvalidArgumentException('Durasi layanan harus minimal 1 menit.');
        }

        return (int) ceil($durationMinutes / self::SLOT_MINUTES);
    }

    private static function toLocal(CarbonInterface $t): CarbonImmutable
    {
        return CarbonImmutable::instance($t)->setTimezone(self::TIMEZONE);
    }
}
