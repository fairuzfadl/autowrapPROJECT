<?php

use App\Support\TimeHelper;
use Carbon\CarbonImmutable;

describe('roundUpToSlot', function () {
    it('membulatkan 10:05 ke 10:30', function () {
        expect(TimeHelper::roundUpToSlot(jakarta('2026-12-01 10:05'))->format('H:i'))->toBe('10:30');
    });

    it('membiarkan 10:30 tetap 10:30', function () {
        expect(TimeHelper::roundUpToSlot(jakarta('2026-12-01 10:30'))->format('H:i'))->toBe('10:30');
    });

    it('membiarkan batas jam penuh tetap sama', function () {
        expect(TimeHelper::roundUpToSlot(jakarta('2026-12-01 10:00'))->format('H:i'))->toBe('10:00');
    });

    it('membulatkan 10:31 ke 11:00', function () {
        expect(TimeHelper::roundUpToSlot(jakarta('2026-12-01 10:31'))->format('H:i'))->toBe('11:00');
    });

    it('membulatkan ke atas bila ada sisa detik di batas slot', function () {
        expect(TimeHelper::roundUpToSlot(jakarta('2026-12-01 10:30:15'))->format('H:i'))->toBe('11:00');
    });

    it('melewati tengah malam ke hari berikutnya', function () {
        $rounded = TimeHelper::roundUpToSlot(jakarta('2026-12-01 23:45'));

        expect($rounded->format('Y-m-d H:i'))->toBe('2026-12-02 00:00');
    });

    it('menghasilkan zona Asia/Jakarta untuk masukan zona lain', function () {
        // 03:05 UTC = 10:05 WIB
        $rounded = TimeHelper::roundUpToSlot(CarbonImmutable::parse('2026-12-01 03:05', 'UTC'));

        expect($rounded->format('H:i'))->toBe('10:30')
            ->and($rounded->getTimezone()->getName())->toBe('Asia/Jakarta');
    });

    it('tidak mengubah objek masukan', function () {
        $input = jakarta('2026-12-01 10:05');

        TimeHelper::roundUpToSlot($input);

        expect($input->format('H:i'))->toBe('10:05');
    });
});

describe('floorToSlot', function () {
    it('membulatkan ke bawah ke awal slot', function (string $input, string $expected) {
        expect(TimeHelper::floorToSlot(jakarta("2026-12-01 {$input}"))->format('H:i'))->toBe($expected);
    })->with([
        ['10:00', '10:00'],
        ['10:29', '10:00'],
        ['10:30', '10:30'],
        ['10:59', '10:30'],
    ]);
});

describe('slotsBetween', function () {
    it('mengembalikan awal slot 30 menit, ujung akhir eksklusif', function () {
        $slots = TimeHelper::slotsBetween(jakarta('2026-12-01 10:00'), jakarta('2026-12-01 11:30'));

        expect(array_map(fn ($s) => $s->format('H:i'), $slots))->toBe(['10:00', '10:30', '11:00']);
    });

    it('mengembalikan satu slot untuk interval 30 menit', function () {
        $slots = TimeHelper::slotsBetween(jakarta('2026-12-01 10:00'), jakarta('2026-12-01 10:30'));

        expect($slots)->toHaveCount(1)
            ->and($slots[0]->format('H:i'))->toBe('10:00');
    });

    it('menyertakan slot yang tersentuh sebagian', function () {
        $slots = TimeHelper::slotsBetween(jakarta('2026-12-01 10:15'), jakarta('2026-12-01 10:45'));

        expect(array_map(fn ($s) => $s->format('H:i'), $slots))->toBe(['10:00', '10:30']);
    });

    it('mengembalikan larik kosong bila akhir tidak setelah awal', function () {
        expect(TimeHelper::slotsBetween(jakarta('2026-12-01 10:00'), jakarta('2026-12-01 10:00')))->toBe([])
            ->and(TimeHelper::slotsBetween(jakarta('2026-12-01 11:00'), jakarta('2026-12-01 10:00')))->toBe([]);
    });

    it('menghasilkan 12 slot untuk layanan 360 menit', function () {
        $start = jakarta('2026-12-01 09:00');
        $slots = TimeHelper::slotsBetween($start, $start->addMinutes(360));

        expect($slots)->toHaveCount(12)
            ->and(end($slots)->format('H:i'))->toBe('14:30');
    });

    it('seluruh hasil berada di zona Asia/Jakarta', function () {
        $slots = TimeHelper::slotsBetween(
            CarbonImmutable::parse('2026-12-01 03:00', 'UTC'),
            CarbonImmutable::parse('2026-12-01 04:00', 'UTC'),
        );

        expect(array_map(fn ($s) => $s->format('H:i'), $slots))->toBe(['10:00', '10:30'])
            ->and($slots[0]->getTimezone()->getName())->toBe('Asia/Jakarta');
    });
});

describe('slotsNeeded', function () {
    it('menghitung ceil(durasi / 30)', function (int $minutes, int $expected) {
        expect(TimeHelper::slotsNeeded($minutes))->toBe($expected);
    })->with([
        [1, 1],
        [30, 1],
        [31, 2],
        [60, 2],
        [90, 3],
        [91, 4],
        [120, 4],
        [180, 6],
        [360, 12],
    ]);

    it('menolak durasi nol atau negatif', function (int $minutes) {
        expect(fn () => TimeHelper::slotsNeeded($minutes))->toThrow(InvalidArgumentException::class);
    })->with([0, -30]);
});
