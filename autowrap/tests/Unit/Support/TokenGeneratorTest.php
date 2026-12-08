<?php

use App\Models\Booking;
use App\Support\TokenGenerator;

it('make32 menghasilkan tepat 32 karakter URL-safe', function () {
    $token = TokenGenerator::make32();

    expect(strlen($token))->toBe(32)
        ->and($token)->toMatch('/^[A-Za-z0-9_-]{32}$/');
});

it('make32 tidak memuat karakter yang perlu di-escape di URL', function () {
    for ($i = 0; $i < 200; $i++) {
        expect(TokenGenerator::make32())->not->toMatch('/[+\/=]/');
    }
});

it('make32 menghasilkan token unik', function () {
    $tokens = [];
    for ($i = 0; $i < 500; $i++) {
        $tokens[] = TokenGenerator::make32();
    }

    expect(array_unique($tokens))->toHaveCount(500);
});

it('make32 cocok dengan kolom CHAR(32) tracking_token dan public_token', function () {
    $booking = Booking::factory()->create(['tracking_token' => TokenGenerator::make32()]);

    expect(strlen($booking->fresh()->tracking_token))->toBe(32);
});
