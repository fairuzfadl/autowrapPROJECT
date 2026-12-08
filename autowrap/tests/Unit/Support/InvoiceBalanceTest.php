<?php

use App\Enums\InvoiceStatus;
use App\Support\InvoiceBalance;

it('belum ada pembayaran: sisa sama dengan total dan status Belum dibayar', function () {
    $balance = new InvoiceBalance(total: 350000, paid: 0, downPayment: 0);

    expect($balance->remaining)->toBe(350000)
        ->and($balance->status)->toBe(InvoiceStatus::BelumBayar)
        ->and($balance->isPaid())->toBeFalse();
});

it('baru dibayar sebagian (DP): sisa berkurang dan status Sebagian', function () {
    $balance = new InvoiceBalance(total: 350000, paid: 100000, downPayment: 100000);

    expect($balance->remaining)->toBe(250000)
        ->and($balance->downPayment)->toBe(100000)
        ->and($balance->status)->toBe(InvoiceStatus::Sebagian)
        ->and($balance->isPaid())->toBeFalse();
});

it('terbayar penuh: sisa nol dan status Lunas', function () {
    $balance = new InvoiceBalance(total: 350000, paid: 350000, downPayment: 100000);

    expect($balance->remaining)->toBe(0)
        ->and($balance->status)->toBe(InvoiceStatus::Lunas)
        ->and($balance->isPaid())->toBeTrue();
});

it('sisa tidak pernah negatif walau data tercatat melebihi total', function () {
    $balance = new InvoiceBalance(total: 100000, paid: 120000, downPayment: 0);

    expect($balance->remaining)->toBe(0)
        ->and($balance->status)->toBe(InvoiceStatus::Lunas);
});

it('toArray() memuat angka, status, label, dan bendera lunas', function () {
    $array = (new InvoiceBalance(total: 350000, paid: 100000, downPayment: 100000))->toArray();

    expect($array)->toBe([
        'total' => 350000,
        'paid' => 100000,
        'down_payment' => 100000,
        'remaining' => 250000,
        'status' => 'sebagian',
        'status_label' => 'Dibayar sebagian',
        'is_paid' => false,
    ]);
});
