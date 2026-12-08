<?php

use App\Support\WhatsAppLink;

it('menerima nomor internasional 8-15 digit tanpa awalan 0 atau +', function (string $number, bool $valid) {
    expect(WhatsAppLink::isValidNumber($number))->toBe($valid);
})->with([
    'nomor Indonesia' => ['6281234567890', true],
    'batas bawah 8 digit' => ['62812345', true],
    'batas atas 15 digit' => ['628123456789012', true],
    'terlalu pendek' => ['6281234', false],
    'terlalu panjang' => ['6281234567890123', false],
    'diawali nol' => ['081234567890', false],
    'diawali plus' => ['+6281234567890', false],
    'nomor hasil anonimisasi' => ['x12', false],
    'kosong' => ['', false],
    'ada spasi' => ['62 812 3456', false],
]);

it('menyusun tautan wa.me dengan teks ter-encode (spasi %20, bukan +)', function () {
    $link = WhatsAppLink::make('6281234567890', 'Halo Budi, mobil D 1234 AB siap & rapi');

    expect($link)->toBe('https://wa.me/6281234567890?text=Halo%20Budi%2C%20mobil%20D%201234%20AB%20siap%20%26%20rapi');
});

it('meng-encode baris baru dan huruf non-ASCII', function () {
    $link = WhatsAppLink::make('6281234567890', "Baris 1\nBaris 2 é");

    expect($link)->toBe('https://wa.me/6281234567890?text=Baris%201%0ABaris%202%20%C3%A9');
});

it('mengembalikan teks asli bila tautan di-decode', function () {
    $text = "Halo, 100% siap?\nTautan: https://contoh.test/status/abc_-123";

    parse_str((string) parse_url(WhatsAppLink::make('6281234567890', $text), PHP_URL_QUERY), $query);

    expect($query['text'])->toBe($text);
});

it('menolak nomor yang tidak valid dengan InvalidArgumentException', function () {
    expect(fn () => WhatsAppLink::make('081234567890', 'Halo'))
        ->toThrow(InvalidArgumentException::class, 'Nomor WhatsApp tidak valid');
});
