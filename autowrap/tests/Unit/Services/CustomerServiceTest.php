<?php

use App\Models\Customer;
use App\Models\Vehicle;
use App\Services\CustomerService;

it('menormalisasi nomor WhatsApp ke format 62...', function () {
    expect(CustomerService::normalizeWhatsapp('081234567890'))->toBe('6281234567890')
        ->and(CustomerService::normalizeWhatsapp('+62 812-3456-7890'))->toBe('6281234567890')
        ->and(CustomerService::normalizeWhatsapp('62812 3456 7890'))->toBe('6281234567890')
        ->and(CustomerService::normalizeWhatsapp('81234567890'))->toBe('6281234567890');
});

it('menormalisasi plat nomor ke huruf kapital tanpa spasi ganda', function () {
    expect(CustomerService::normalizePlate('  d  1234   abc '))->toBe('D 1234 ABC')
        ->and(CustomerService::normalizePlate('b 9876 xy'))->toBe('B 9876 XY');
});

it('tidak membuat duplikat pelanggan dan kendaraan pada pemesanan berulang (FR-14.2)', function () {
    $service = app(CustomerService::class);

    $first = $service->findOrCreate('Budi Santoso', '0812-3456-7890', 'd 1234 abc', true, false);
    $second = $service->findOrCreate('Budi Santoso', '+62 812 3456 7890', '  D   1234  ABC ', true, true);

    expect(Customer::query()->count())->toBe(1)
        ->and(Vehicle::query()->count())->toBe(1)
        ->and($second['customer']->id)->toBe($first['customer']->id)
        ->and($second['vehicle']->id)->toBe($first['vehicle']->id)
        ->and($second['customer']->fresh()->consent_reminder)->toBeTrue();
});
