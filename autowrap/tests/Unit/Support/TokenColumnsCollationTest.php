<?php

use App\Models\Booking;
use App\Models\Invoice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Services\Support\Scenario;

/*
 * Token pelacakan (bookings.tracking_token) dan token nota (invoices.public_token) adalah base64url 32 karakter
 * yang HURUF BESAR/KECILNYA bermakna: tanpa kolasi biner, "AbC..." dan "abc..." dianggap sama oleh MySQL
 * (utf8mb4_unicode_ci), sehingga entropi token turun dan dua token berbeda bisa saling bertabrakan.
 * Migrasi 2026_12_08_000001 mengubah kedua kolom menjadi utf8mb4_bin.
 */

const TOKEN_UPPER = 'AbCdEfGhIjKlMnOpQrStUvWxYz012345';
const TOKEN_LOWER = 'abcdefghijklmnopqrstuvwxyz012345';

it('kedua kolom token bertipe CHAR(32) berkolasi utf8mb4_bin dan tetap UNIQUE', function (string $table, string $column) {
    $schema = DB::selectOne(
        'SELECT COLUMN_TYPE AS type, COLLATION_NAME AS collation FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column],
    );

    $unique = DB::selectOne(
        'SELECT COUNT(*) AS total FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND NON_UNIQUE = 0 AND SEQ_IN_INDEX = 1',
        [$table, $column],
    );

    expect($schema->type)->toBe('char(32)')
        ->and($schema->collation)->toBe('utf8mb4_bin')
        ->and((int) $unique->total)->toBeGreaterThanOrEqual(1);
})->with([
    'bookings.tracking_token' => ['bookings', 'tracking_token'],
    'invoices.public_token' => ['invoices', 'public_token'],
]);

it('token pelacakan yang hanya beda huruf besar/kecil adalah token berbeda dan pencarian cocok persis', function () {
    $upper = Scenario::rawBooking(['tracking_token' => TOKEN_UPPER]);
    $lower = Scenario::rawBooking(['tracking_token' => TOKEN_LOWER]);

    expect(Booking::query()->where('tracking_token', TOKEN_UPPER)->pluck('id')->all())->toBe([$upper->id])
        ->and(Booking::query()->where('tracking_token', TOKEN_LOWER)->pluck('id')->all())->toBe([$lower->id])
        ->and(Booking::query()->where('tracking_token', strtoupper(TOKEN_LOWER))->exists())->toBeFalse();
});

it('token nota yang hanya beda huruf besar/kecil adalah token berbeda dan pencarian cocok persis', function () {
    $kasir = Scenario::kasir();
    $first = Scenario::invoice(Scenario::pricedBooking(), $kasir);
    $second = Scenario::invoice(Scenario::pricedBooking(), $kasir);
    $first->forceFill(['public_token' => TOKEN_UPPER])->save();
    $second->forceFill(['public_token' => TOKEN_LOWER])->save();

    expect(Invoice::query()->where('public_token', TOKEN_UPPER)->pluck('id')->all())->toBe([$first->id])
        ->and(Invoice::query()->where('public_token', TOKEN_LOWER)->pluck('id')->all())->toBe([$second->id])
        ->and(Invoice::query()->where('public_token', strtoupper(TOKEN_LOWER))->exists())->toBeFalse();
});

it('token yang persis sama tetap ditolak oleh UNIQUE', function () {
    Scenario::rawBooking(['tracking_token' => TOKEN_UPPER]);

    expect(fn () => Scenario::rawBooking(['tracking_token' => TOKEN_UPPER]))->toThrow(QueryException::class);
});
