<?php

use App\Support\IndonesianDate;
use Carbon\CarbonImmutable;

it('memformat tanggal gaya Indonesia dalam zona Asia/Jakarta', function () {
    $date = jakarta('2026-12-07 10:05');

    expect(IndonesianDate::date($date))->toBe('7 Des 2026')
        ->and(IndonesianDate::dateWithWeekday($date))->toBe('Senin, 7 Des 2026')
        ->and(IndonesianDate::monthYear($date))->toBe('Desember 2026')
        ->and(IndonesianDate::weekdayShort($date))->toBe('Sen')
        ->and(IndonesianDate::time($date))->toBe('10.05')
        ->and(IndonesianDate::timeRange($date, jakarta('2026-12-07 11:35')))->toBe('10.05-11.35')
        ->and(IndonesianDate::slotLabel($date, jakarta('2026-12-07 11:00')))->toBe('Senin, 7 Des 2026 10.05-11.00');
});

it('waktu dari zona lain dibaca sebagai Asia/Jakarta (tengah malam UTC sudah pagi di Jakarta)', function () {
    $utc = CarbonImmutable::parse('2026-12-31 18:00:00', 'UTC');   // 01.00 WIB, 1 Jan 2027

    expect(IndonesianDate::date($utc))->toBe('1 Jan 2027')
        ->and(IndonesianDate::monthYear($utc))->toBe('Januari 2027')
        ->and(IndonesianDate::time($utc))->toBe('01.00');
});

it('nama hari dari nomor gaya Carbon (0 = Minggu)', function () {
    expect(IndonesianDate::weekdayName(0))->toBe('Minggu')
        ->and(IndonesianDate::weekdayName(6))->toBe('Sabtu')
        ->and(IndonesianDate::weekdayName(9))->toBe('');
});

it('seluruh singkatan bulan dan nama bulan lengkap tersedia', function () {
    $short = [];
    $long = [];

    foreach (range(1, 12) as $month) {
        $date = CarbonImmutable::create(2026, $month, 15, 12, 0, 0, 'Asia/Jakarta');
        $short[] = IndonesianDate::date($date);
        $long[] = IndonesianDate::monthYear($date);
    }

    expect($short)->toBe([
        '15 Jan 2026', '15 Feb 2026', '15 Mar 2026', '15 Apr 2026', '15 Mei 2026', '15 Jun 2026',
        '15 Jul 2026', '15 Agu 2026', '15 Sep 2026', '15 Okt 2026', '15 Nov 2026', '15 Des 2026',
    ])->and($long)->toBe([
        'Januari 2026', 'Februari 2026', 'Maret 2026', 'April 2026', 'Mei 2026', 'Juni 2026',
        'Juli 2026', 'Agustus 2026', 'September 2026', 'Oktober 2026', 'November 2026', 'Desember 2026',
    ]);
});
