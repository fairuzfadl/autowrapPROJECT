<?php

use App\Exceptions\BookingRuleViolation;
use App\Exceptions\SlotTakenException;
use App\Exceptions\StageTransitionNotAllowed;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Hierarki ---------------------------------------------------------------------------------------

it('StageTransitionNotAllowed adalah AuthorizationException dan membawa pesan serta penyebabnya', function () {
    $previous = new RuntimeException('asal');
    $exception = new StageTransitionNotAllowed('Pemilik tidak dapat mengubah tahap pesanan.', 0, $previous);

    expect($exception)->toBeInstanceOf(AuthorizationException::class)
        ->and($exception->getMessage())->toBe('Pemilik tidak dapat mengubah tahap pesanan.')
        ->and($exception->getPrevious())->toBe($previous);
});

it('BookingRuleViolation adalah HttpException 409 dan membawa pesan serta penyebabnya', function () {
    $previous = new RuntimeException('asal');
    $exception = new BookingRuleViolation('Hanya pesanan berstatus Menunggu yang dapat dibatalkan.', $previous);

    expect($exception)->toBeInstanceOf(HttpException::class)
        ->and($exception->getStatusCode())->toBe(409)
        ->and($exception->getMessage())->toBe('Hanya pesanan berstatus Menunggu yang dapat dibatalkan.')
        ->and($exception->getPrevious())->toBe($previous);
});

it('ketiga jenis galat domain tidak saling menggantikan', function () {
    expect(new BookingRuleViolation('x'))->not->toBeInstanceOf(AuthorizationException::class)
        ->and(new StageTransitionNotAllowed('x'))->not->toBeInstanceOf(HttpException::class)
        ->and(new SlotTakenException)->not->toBeInstanceOf(BookingRuleViolation::class)
        ->and(new SlotTakenException)->not->toBeInstanceOf(AuthorizationException::class);
});

// Pemetaan HTTP bila tidak ditangkap controller --------------------------------------------------

it('StageTransitionNotAllowed yang lolos menjadi 403 (TC-04, TC-05), bukan 500', function () {
    Route::get('/__uji/tahap-ditolak', fn () => throw new StageTransitionNotAllowed(
        'Teknisi hanya dapat memajukan sampai tahap QC. Tahap Selesai ditandai Kasir.',
    ));

    $this->getJson('/__uji/tahap-ditolak')
        ->assertForbidden()
        ->assertJsonPath('message', 'Teknisi hanya dapat memajukan sampai tahap QC. Tahap Selesai ditandai Kasir.');

    $this->get('/__uji/tahap-ditolak')->assertForbidden();
});

it('BookingRuleViolation yang lolos menjadi 409 (TC-07), bukan 500', function () {
    Route::get('/__uji/aturan-pesanan', fn () => throw new BookingRuleViolation(
        'Hanya pesanan berstatus Menunggu yang dapat dibatalkan.',
    ));

    $this->getJson('/__uji/aturan-pesanan')
        ->assertStatus(409)
        ->assertJsonPath('message', 'Hanya pesanan berstatus Menunggu yang dapat dibatalkan.');

    $this->get('/__uji/aturan-pesanan')->assertStatus(409);
});
