<?php

use App\Support\Quantity;

// normalize / parse ------------------------------------------------------------------------------

it('mengubah isian jumlah yang sah ke bentuk baku dua desimal', function (int|float|string $input, string $expected) {
    expect(Quantity::normalize($input))->toBe($expected);
})->with([
    'bulat' => ['12', '12.00'],
    'satu desimal titik' => ['12.5', '12.50'],
    'satu desimal koma' => ['12,5', '12.50'],
    'dua desimal' => ['12.05', '12.05'],
    'nol' => ['0', '0.00'],
    'spasi di tepi' => [' 7 ', '7.00'],
    'int' => [5, '5.00'],
    'float dua desimal' => [2.5, '2.50'],
    'float yang tidak persis di biner' => [1.15, '1.15'],
    'batas kapasitas DECIMAL(12,2)' => ['9999999999.99', '9999999999.99'],
]);

it('menolak isian jumlah yang tidak sah dengan null', function (int|float|string|null $input) {
    expect(Quantity::normalize($input))->toBeNull();
})->with([
    'null' => [null],
    'kosong' => [''],
    'huruf' => ['abc'],
    'negatif' => ['-1'],
    'int negatif' => [-1],
    'float negatif' => [-2.5],
    'tiga desimal (bukan ribuan)' => ['1.250'],
    'tiga desimal koma' => ['1,250'],
    'notasi ilmiah' => ['1e3'],
    'titik menggantung' => ['12.'],
    'tanpa angka bulat' => ['.5'],
    'spasi di tengah' => ['1 000'],
    'melebihi kapasitas' => ['10000000000'],
    'int melebihi kapasitas' => [10_000_000_000],
    'float lebih dari dua desimal' => [0.001],
    'float tak hingga' => [INF],
    'float bukan angka' => [NAN],
]);

it('parse() mengembalikan satuan-per-seratus', function () {
    expect(Quantity::parse('12.5'))->toBe(1250)
        ->and(Quantity::parse('0.05'))->toBe(5)
        ->and(Quantity::parse('9999999999.99'))->toBe(Quantity::MAX_UNITS)
        ->and(Quantity::parse('x'))->toBeNull();
});

// units / fromUnits ------------------------------------------------------------------------------

it('units() membaca kolom DECIMAL apa adanya, termasuk saldo minus', function (int|float|string|null $value, int $expected) {
    expect(Quantity::units($value))->toBe($expected);
})->with([
    'desimal' => ['12.50', 1250],
    'bulat teks' => ['5', 500],
    'satu desimal' => ['0.5', 50],
    'minus' => ['-3.05', -305],
    'int' => [7, 700],
    'null' => [null, 0],
    'kosong' => ['', 0],
    'sampah' => ['abc', 0],
]);

it('fromUnits() kebalikan dari units()', function (int $units, string $expected) {
    expect(Quantity::fromUnits($units))->toBe($expected);
})->with([
    [1250, '12.50'],
    [5, '0.05'],
    [0, '0.00'],
    [-305, '-3.05'],
    [Quantity::MAX_UNITS, '9999999999.99'],
]);

// display ----------------------------------------------------------------------------------------

it('menampilkan jumlah gaya Indonesia tanpa nol berlebih', function (int|float|string|null $value, string $expected) {
    expect(Quantity::display($value))->toBe($expected);
})->with([
    'bulat' => ['1250.00', '1.250'],
    'satu desimal' => ['1250.50', '1.250,5'],
    'dua desimal' => ['0.05', '0,05'],
    'jutaan' => ['1234567.89', '1.234.567,89'],
    'minus' => ['-3.05', '-3,05'],
    'nol' => ['0.00', '0'],
    'null' => [null, '0'],
    'int' => [30, '30'],
]);

it('withUnit() menempelkan satuan', function () {
    expect(Quantity::withUnit('1250.5', 'ml'))->toBe('1.250,5 ml')
        ->and(Quantity::withUnit('30.00', 'gram'))->toBe('30 gram')
        ->and(Quantity::withUnit('30.00', ''))->toBe('30');
});
