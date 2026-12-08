<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Format tanggal gaya Indonesia untuk pesan galat Service, label periode laporan, dan isi berkas ekspor.
 * Selalu dalam zona Asia/Jakarta dan memakai nama hari/bulan Indonesia (tanpa bergantung pada locale PHP).
 */
final class IndonesianDate
{
    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const MONTHS_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /** Nomor hari gaya Carbon (0 = Minggu). */
    private const WEEKDAYS = [
        0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu',
    ];

    private const WEEKDAYS_SHORT = [
        0 => 'Min', 1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab',
    ];

    /** "7 Des 2026" */
    public static function date(CarbonInterface $date): string
    {
        $local = self::local($date);

        return $local->day.' '.self::MONTHS_SHORT[$local->month].' '.$local->year;
    }

    /** "Senin, 7 Des 2026" */
    public static function dateWithWeekday(CarbonInterface $date): string
    {
        $local = self::local($date);

        return self::WEEKDAYS[$local->dayOfWeek].', '.self::date($local);
    }

    /** "Desember 2026" */
    public static function monthYear(CarbonInterface $date): string
    {
        $local = self::local($date);

        return self::MONTHS[$local->month].' '.$local->year;
    }

    /** "Sen", "Min": singkatan hari untuk sumbu grafik dan tabel. */
    public static function weekdayShort(CarbonInterface $date): string
    {
        return self::WEEKDAYS_SHORT[self::local($date)->dayOfWeek];
    }

    /** Nama hari dari nomor gaya Carbon (0 = Minggu ... 6 = Sabtu). */
    public static function weekdayName(int $dayOfWeek): string
    {
        return self::WEEKDAYS[$dayOfWeek] ?? '';
    }

    /** "10.00" (gaya Indonesia memakai titik pada jam). */
    public static function time(CarbonInterface $time): string
    {
        return self::local($time)->format('H.i');
    }

    /** "10.00-11.30" */
    public static function timeRange(CarbonInterface $start, CarbonInterface $end): string
    {
        return self::time($start).'-'.self::time($end);
    }

    /** "Senin, 7 Des 2026 10.00-11.30": satu penunjuk jadwal pesanan untuk pesan galat. */
    public static function slotLabel(CarbonInterface $start, CarbonInterface $end): string
    {
        return self::dateWithWeekday($start).' '.self::timeRange($start, $end);
    }

    private static function local(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance($date)->setTimezone(TimeHelper::TIMEZONE);
    }
}
