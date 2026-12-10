<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\ServiceCatalogService;
use App\Services\WorkAreaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('men-cache katalog layanan publik dan membuang cache saat Pemilik mengubah layanan (T-502)', function () {
    $pemilik = User::factory()->create(['role' => Role::Pemilik, 'is_active' => true]);
    $catalog = app(ServiceCatalogService::class);
    $catalog->forgetPublicCache();

    $service = $catalog->create([
        'name' => 'Coating Kilap',
        'duration_minutes' => 120,
        'prices' => ['kecil' => 500000, 'sedang' => 650000, 'besar' => 800000],
    ], $pemilik);

    // Panggilan pertama mengisi cache
    $first = $catalog->cachedPublicCatalog();
    expect($first)->toHaveCount(1)
        ->and($first[0]['name'])->toBe('Coating Kilap')
        ->and($first[0]['starting_price'])->toBe('500000.00')
        ->and(Cache::has(ServiceCatalogService::PUBLIC_CACHE_KEY))->toBeTrue();

    // Panggilan kedua memakai cache (0 kueri DB)
    DB::enableQueryLog();
    DB::flushQueryLog();
    $second = $catalog->cachedPublicCatalog();
    expect($second)->toBe($first)
        ->and(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    // Update harga membuang cache sehingga nilai baru langsung terbaca
    $catalog->update($service, [
        'prices' => ['kecil' => 550000, 'sedang' => 700000, 'besar' => 850000],
    ], $pemilik);

    expect(Cache::has(ServiceCatalogService::PUBLIC_CACHE_KEY))->toBeFalse();
    expect($catalog->cachedPublicCatalog()[0]['starting_price'])->toBe('550000.00');

    // Menonaktifkan layanan membuang cache sehingga tidak tampil di publik
    $catalog->setActive($service, false, $pemilik);
    expect($catalog->cachedPublicCatalog())->toBe([]);
});

it('men-cache jumlah area kerja aktif dan membuangnya saat area ditambah atau dinonaktifkan (T-502)', function () {
    $pemilik = User::factory()->create(['role' => Role::Pemilik, 'is_active' => true]);
    $areas = app(WorkAreaService::class);
    $areas->forgetCache();

    $a1 = $areas->create('Bay 1', $pemilik);
    $a2 = $areas->create('Bay 2', $pemilik);

    expect($areas->cachedActiveCount())->toBe(2)
        ->and(Cache::has(WorkAreaService::ACTIVE_COUNT_CACHE_KEY))->toBeTrue();

    DB::enableQueryLog();
    DB::flushQueryLog();
    expect($areas->cachedActiveCount())->toBe(2)
        ->and(DB::getQueryLog())->toBeEmpty();
    DB::disableQueryLog();

    $areas->setActive($a2, false, $pemilik);
    expect(Cache::has(WorkAreaService::ACTIVE_COUNT_CACHE_KEY))->toBeFalse()
        ->and($areas->cachedActiveCount())->toBe(1);
});
