<?php

use App\Enums\InvoiceStatus;
use App\Enums\MessageStatus;

it('InvoiceStatus punya nilai dan label sesuai tampilan nota', function () {
    expect(InvoiceStatus::values())->toBe(['belum_bayar', 'sebagian', 'lunas'])
        ->and(InvoiceStatus::BelumBayar->label())->toBe('Belum dibayar')
        ->and(InvoiceStatus::Sebagian->label())->toBe('Dibayar sebagian')
        ->and(InvoiceStatus::Lunas->label())->toBe('Lunas')
        ->and(array_keys(InvoiceStatus::options()))->toBe(InvoiceStatus::values());
});

it('MessageStatus punya nilai dan label sesuai catatan pesan', function () {
    expect(MessageStatus::values())->toBe(['siap', 'terkirim', 'gagal'])
        ->and(MessageStatus::Siap->label())->toBe('Siap dikirim')
        ->and(MessageStatus::Terkirim->label())->toBe('Terkirim')
        ->and(MessageStatus::Gagal->label())->toBe('Gagal kirim')
        ->and(array_keys(MessageStatus::options()))->toBe(MessageStatus::values());
});
