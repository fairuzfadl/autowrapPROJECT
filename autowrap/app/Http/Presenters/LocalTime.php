<?php

namespace App\Http\Presenters;

use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Format waktu untuk layar staf dan publik: selalu Asia/Jakarta, jam dengan titik ("10.30") sesuai 04-UIUX-FLOW.
 */
final class LocalTime
{
    public static function at(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->setTimezone(TimeHelper::TIMEZONE);
    }

    public static function now(): CarbonImmutable
    {
        return self::at(now());
    }

    /** Contoh: "10.30". */
    public static function clock(CarbonInterface $time): string
    {
        return self::at($time)->format('H.i');
    }

    /** Contoh: "10.00-12.00". */
    public static function range(CarbonInterface $start, CarbonInterface $end): string
    {
        return self::clock($start).'-'.self::clock($end);
    }

    /** Contoh: "Sen, 7 Des". */
    public static function dayShort(CarbonInterface $time): string
    {
        return self::at($time)->locale('id')->isoFormat('ddd, D MMM');
    }

    /** Contoh: "Sen, 7 Des 2026". */
    public static function dayLong(CarbonInterface $time): string
    {
        return self::at($time)->locale('id')->isoFormat('ddd, D MMM YYYY');
    }

    /** Contoh: "7 Des 2026". Untuk tanggal tanpa hari: berlaku sampai, tanggal terbit. */
    public static function date(CarbonInterface $time): string
    {
        return self::at($time)->locale('id')->isoFormat('D MMM YYYY');
    }
}
