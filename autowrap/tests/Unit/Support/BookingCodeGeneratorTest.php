<?php

use App\Models\Booking;
use App\Support\BookingCodeGenerator;
use Carbon\CarbonImmutable;

afterEach(function () {
    BookingCodeGenerator::useRandomizer(null);
});

const CODE_PATTERN = '/^BK-\d{6}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}$/';

it('menghasilkan format BK-yymmdd-XXXX sepanjang 14 karakter', function () {
    $code = BookingCodeGenerator::next(jakarta('2026-12-01 10:00'));

    expect($code)->toMatch(CODE_PATTERN)
        ->and(strlen($code))->toBe(14)
        ->and($code)->toStartWith('BK-261201-');
});

it('alfabet tidak memuat 0, O, 1, I', function () {
    expect(BookingCodeGenerator::ALPHABET)->not->toMatch('/[0O1I]/')
        ->and(strlen(BookingCodeGenerator::ALPHABET))->toBe(32);
});

it('4 karakter acak tidak pernah memuat 0, O, 1, atau I', function () {
    for ($i = 0; $i < 500; $i++) {
        $suffix = substr(BookingCodeGenerator::next(jakarta('2026-12-01 10:00')), -4);

        expect($suffix)->toMatch('/^[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{4}$/')
            ->and($suffix)->not->toMatch('/[0O1I]/');
    }
});

it('memakai tanggal hari ini zona Asia/Jakarta bila tanpa argumen', function () {
    // 16:30 UTC tanggal 1 Des = 23:30 WIB tanggal 1 Des; 17:30 UTC = 00:30 WIB tanggal 2 Des.
    $this->travelTo(CarbonImmutable::parse('2026-12-01 16:30', 'UTC'));
    expect(BookingCodeGenerator::next())->toStartWith('BK-261201-');

    $this->travelTo(CarbonImmutable::parse('2026-12-01 17:30', 'UTC'));
    expect(BookingCodeGenerator::next())->toStartWith('BK-261202-');
});

it('mengulang bila kode sudah ada di bookings.booking_code', function () {
    // Pesanan yang sudah memakai BK-261201-AAAA.
    Booking::factory()->create(['booking_code' => 'BK-261201-AAAA']);

    // Randomizer terkontrol: empat panggilan pertama -> indeks 0 ('A') = AAAA (bentrok),
    // panggilan berikutnya -> indeks 1 ('B') = BBBB (bebas).
    $calls = 0;
    BookingCodeGenerator::useRandomizer(function (int $min, int $max) use (&$calls): int {
        return $calls++ < 4 ? 0 : 1;
    });

    $code = BookingCodeGenerator::next(jakarta('2026-12-01 10:00'));

    expect($code)->toBe('BK-261201-BBBB')
        ->and($calls)->toBe(8);
});

it('melempar RuntimeException bila terus bentrok sampai batas percobaan', function () {
    Booking::factory()->create(['booking_code' => 'BK-261201-AAAA']);

    BookingCodeGenerator::useRandomizer(fn (int $min, int $max): int => 0);

    expect(fn () => BookingCodeGenerator::next(jakarta('2026-12-01 10:00')))
        ->toThrow(RuntimeException::class);
});

it('useRandomizer(null) memulihkan sumber acak bawaan', function () {
    BookingCodeGenerator::useRandomizer(fn (int $min, int $max): int => 0);
    expect(BookingCodeGenerator::next(jakarta('2026-12-01 10:00')))->toBe('BK-261201-AAAA');

    BookingCodeGenerator::useRandomizer(null);

    $codes = [];
    for ($i = 0; $i < 20; $i++) {
        $codes[] = BookingCodeGenerator::next(jakarta('2026-12-01 10:00'));
    }

    // Dengan sumber acak asli, 20 kode tidak mungkin semuanya AAAA.
    expect(array_unique($codes))->not->toBe(['BK-261201-AAAA']);
});

it('kode yang dibuat cocok dengan kolom CHAR(14) bookings.booking_code', function () {
    $code = BookingCodeGenerator::next(jakarta('2026-12-01 10:00'));

    $booking = Booking::factory()->create(['booking_code' => $code]);

    expect($booking->fresh()->booking_code)->toBe($code);
});
