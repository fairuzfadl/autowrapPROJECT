<?php

use App\Support\Rupiah;

// fromDecimal ------------------------------------------------------------------------------------

it('mengubah nilai DECIMAL, teks, dan int ke rupiah bulat', function (int|string|float|null $value, int $expected) {
    expect(Rupiah::fromDecimal($value))->toBe($expected);
})->with([
    'teks DECIMAL' => ['350000.00', 350000],
    'teks bulat' => ['250000', 250000],
    'int apa adanya' => [125000, 125000],
    'float bulat' => [99000.0, 99000],
    'null menjadi nol' => [null, 0],
    'teks kosong menjadi nol' => ['', 0],
    'teks bukan angka menjadi nol' => ['abc', 0],
    'pecahan dibulatkan ke atas pada separuh' => ['100.50', 101],
    'pecahan dibulatkan ke bawah' => ['100.49', 100],
    'negatif' => ['-5000.00', -5000],
]);

// parseWhole -------------------------------------------------------------------------------------

it('menerima isian nominal yang berupa rupiah bulat', function (int|string $input, int $expected) {
    expect(Rupiah::parseWhole($input))->toBe($expected);
})->with([
    'int' => [150000, 150000],
    'teks' => ['150000', 150000],
    'pecahan nol' => ['150000.00', 150000],
    'spasi di tepi' => ['  150000 ', 150000],
    'nol' => ['0', 0],
    'negatif' => ['-5000', -5000],
]);

it('menolak isian nominal yang bukan rupiah bulat dengan null', function (string $input) {
    expect(Rupiah::parseWhole($input))->toBeNull();
})->with([
    'pecahan bukan nol' => ['150000.50'],
    'kosong' => [''],
    'hanya spasi' => ['   '],
    'huruf' => ['seratus'],
    'notasi ilmiah' => ['1e5'],
    'pemisah ribuan' => ['1.500.000'],
    'awalan Rp' => ['Rp150000'],
    'terlalu panjang' => ['1234567890123456'],
]);

// format -----------------------------------------------------------------------------------------

it('memformat rupiah dengan titik pemisah ribuan tanpa desimal', function (int $amount, string $expected) {
    expect(Rupiah::format($amount))->toBe($expected);
})->with([
    [350000, 'Rp350.000'],
    [0, 'Rp0'],
    [999, 'Rp999'],
    [1500000, 'Rp1.500.000'],
    [-5000, '-Rp5.000'],
]);
