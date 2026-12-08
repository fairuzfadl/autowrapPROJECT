<?php

use App\Enums\CarSize;
use App\Enums\Stage;
use App\Models\Material;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Services\QueueService;
use App\Services\ServiceCatalogService;
use App\Services\WarrantyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-404 / S17: ServiceCatalogService (layanan, harga, garansi, pengingat, takaran)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 08:30:00')); // Senin
    Scenario::businessHours();
    $this->catalog = app(ServiceCatalogService::class);
    $this->pemilik = Scenario::pemilik();
});

/**
 * @return array<string, mixed>
 */
function serviceInput(array $overrides = []): array
{
    return array_replace([
        'name' => 'Poles Body',
        'duration_minutes' => 180,
        'prices' => ['kecil' => 450000, 'sedang' => 550000, 'besar' => 700000],
        'warranty_days' => 30,
        'reminder_interval_days' => 90,
    ], $overrides);
}

/**
 * @return array<string, string> galat pertama per kunci dari ValidationException yang dilempar $callback
 */
function serviceErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_map(fn (array $messages): string => $messages[0], $e->errors());
    }

    return [];
}

// create -----------------------------------------------------------------------------------------

it('create membuat layanan lengkap: durasi, tiga harga, garansi, pengingat, dan takaran', function () {
    $wax = Material::factory()->create(['name' => 'Wax']);
    $sabun = Material::factory()->create(['name' => 'Sabun']);

    $service = $this->catalog->create(serviceInput([
        'materials' => [
            ['material_id' => $wax->id, 'qty' => '30'],
            ['material_id' => (string) $sabun->id, 'qty' => '100,5'],
        ],
    ]), $this->pemilik);

    expect($service->name)->toBe('Poles Body')
        ->and($service->duration_minutes)->toBe(180)
        ->and($service->warranty_days)->toBe(30)
        ->and($service->reminder_interval_days)->toBe(90)
        ->and($service->is_active)->toBeTrue()
        ->and($service->priceMap())->toBe(['kecil' => 450000, 'sedang' => 550000, 'besar' => 700000])
        ->and($service->materials->mapWithKeys(fn (Material $m) => [$m->name => $m->pivot->qty_per_service])->all())
        ->toEqual(['Wax' => '30.00', 'Sabun' => '100.50']);
});

it('create dengan isian minimum memakai bawaan: tanpa garansi, tanpa pengingat, aktif, tanpa takaran', function () {
    $service = $this->catalog->create(serviceInput(['warranty_days' => null, 'reminder_interval_days' => '']), $this->pemilik);

    expect($service->warranty_days)->toBe(0)
        ->and($service->reminder_interval_days)->toBeNull()
        ->and($service->is_active)->toBeTrue()
        ->and($service->materials)->toHaveCount(0);
});

it('create menerima angka sebagai teks (isian formulir) dan interval pengingat 0 sebagai tanpa pengingat', function () {
    $service = $this->catalog->create(serviceInput([
        'duration_minutes' => '60',
        'prices' => ['kecil' => '85000', 'sedang' => '100000.00', 'besar' => '120000'],
        'warranty_days' => '7',
        'reminder_interval_days' => '0',
        'is_active' => '0',
    ]), $this->pemilik);

    expect($service->duration_minutes)->toBe(60)
        ->and($service->priceMap())->toBe(['kecil' => 85000, 'sedang' => 100000, 'besar' => 120000])
        ->and($service->warranty_days)->toBe(7)
        ->and($service->reminder_interval_days)->toBeNull()
        ->and($service->is_active)->toBeFalse();
});

it('create mengumpulkan semua galat isian sekaligus dengan kunci bertitik', function () {
    $errors = serviceErrors(fn () => $this->catalog->create([
        'name' => ' ',
        'duration_minutes' => 20,
        'prices' => ['kecil' => 0, 'sedang' => '1.500,50', 'besar' => null],
        'warranty_days' => -1,
        'reminder_interval_days' => 99999,
        'materials' => [['material_id' => 999999, 'qty' => '5']],
    ], $this->pemilik));

    expect(array_keys($errors))->toBe([
        'name', 'duration_minutes', 'warranty_days', 'reminder_interval_days',
        'prices.kecil', 'prices.sedang', 'prices.besar', 'materials.0.material_id',
    ])->and(Service::query()->count())->toBe(0);
});

it('create tanpa prices atau dengan prices bukan larik adalah galat prices', function (mixed $prices) {
    expect(array_keys(serviceErrors(fn () => $this->catalog->create(serviceInput(['prices' => $prices]), $this->pemilik))))->toBe(['prices']);
})->with([[null], ['murah']]);

it('create menolak nama yang sudah dipakai layanan lain (tanpa membedakan huruf) dan nama terlalu panjang', function () {
    Service::factory()->create(['name' => 'Poles Body']);

    expect(serviceErrors(fn () => $this->catalog->create(serviceInput(['name' => 'poles body']), $this->pemilik)))
        ->toBe(['name' => 'Nama layanan sudah dipakai layanan lain.'])
        ->and(serviceErrors(fn () => $this->catalog->create(serviceInput(['name' => str_repeat('n', 101)]), $this->pemilik)))
        ->toHaveKey('name');
});

it('create menolak durasi di luar 30 sampai 720 menit atau bukan bilangan bulat', function (mixed $minutes) {
    expect(array_keys(serviceErrors(fn () => $this->catalog->create(serviceInput(['duration_minutes' => $minutes]), $this->pemilik))))
        ->toBe(['duration_minutes']);
})->with([[29], [721], [0], [-60], ['sejam'], ['90.5'], [null]]);

it('create menerima batas durasi 30 dan 720 menit', function (int $minutes) {
    expect($this->catalog->create(serviceInput(['duration_minutes' => $minutes, 'name' => "L{$minutes}"]), $this->pemilik)->duration_minutes)
        ->toBe($minutes);
})->with([30, 720]);

it('create menolak harga yang bukan rupiah bulat positif', function (mixed $price) {
    $errors = serviceErrors(fn () => $this->catalog->create(
        serviceInput(['prices' => ['kecil' => $price, 'sedang' => 100000, 'besar' => 120000]]),
        $this->pemilik,
    ));

    expect(array_keys($errors))->toBe(['prices.kecil'])
        ->and($errors['prices.kecil'])->toContain('Harga ukuran Kecil');
})->with([[0], [-5000], ['85.000'], ['85000.50'], ['Rp85000'], [''], [1_000_000_000]]);

it('create menolak takaran bahan yang tidak sah: bahan ganda, jumlah nol, jumlah bukan angka, bahan tidak ada', function () {
    $wax = Material::factory()->create();

    $errors = serviceErrors(fn () => $this->catalog->create(serviceInput(['materials' => [
        ['material_id' => $wax->id, 'qty' => '10'],
        ['material_id' => $wax->id, 'qty' => '20'],
        ['material_id' => 'x', 'qty' => '5'],
    ]]), $this->pemilik));

    expect($errors)->toBe([
        'materials.1.material_id' => 'Bahan ini sudah ada di daftar takaran.',
        'materials.2.material_id' => 'Pilih bahan yang tersedia.',
    ]);

    foreach (['0', '0.00', '-1', 'abc', '1.234', ''] as $qty) {
        expect(array_keys(serviceErrors(fn () => $this->catalog->create(
            serviceInput(['name' => "T{$qty}", 'materials' => [['material_id' => $wax->id, 'qty' => $qty]]]),
            $this->pemilik,
        ))))->toBe(['materials.0.qty']);
    }

    expect(Service::query()->count())->toBe(0);
});

// update -----------------------------------------------------------------------------------------

it('update sebagian hanya mengubah kunci yang dikirim', function () {
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    $this->catalog->update($service, ['name' => 'Poles Premium', 'warranty_days' => 60], $this->pemilik);

    $fresh = $service->fresh()->load('prices');
    expect($fresh->name)->toBe('Poles Premium')
        ->and($fresh->warranty_days)->toBe(60)
        ->and($fresh->duration_minutes)->toBe(180)
        ->and($fresh->reminder_interval_days)->toBe(90)
        ->and($fresh->priceMap())->toBe(['kecil' => 450000, 'sedang' => 550000, 'besar' => 700000]);
});

it('update harga mengganti tiga harga tanpa menggandakan baris', function () {
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    $this->catalog->update($service, ['prices' => ['kecil' => 460000, 'sedang' => 560000, 'besar' => 710000]], $this->pemilik);

    expect($service->fresh()->load('prices')->priceMap())->toBe(['kecil' => 460000, 'sedang' => 560000, 'besar' => 710000])
        ->and(ServicePrice::query()->where('service_id', $service->id)->count())->toBe(3);
});

it('update harga yang tidak lengkap tiga ukuran ditolak seluruhnya', function () {
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    expect(array_keys(serviceErrors(fn () => $this->catalog->update($service, ['prices' => ['kecil' => 1000]], $this->pemilik))))
        ->toBe(['prices.sedang', 'prices.besar'])
        ->and($service->fresh()->load('prices')->priceMap()['kecil'])->toBe(450000);
});

it('update kunci materials mengganti seluruh takaran; [] mengosongkan; tanpa kunci membiarkan', function () {
    $wax = Material::factory()->create();
    $sabun = Material::factory()->create();
    $service = $this->catalog->create(serviceInput(['materials' => [['material_id' => $wax->id, 'qty' => 30]]]), $this->pemilik);

    $this->catalog->update($service, ['name' => 'Poles Body 2'], $this->pemilik);
    expect($service->fresh()->materials->pluck('id')->all())->toBe([$wax->id]);

    $this->catalog->update($service, ['materials' => [['material_id' => $sabun->id, 'qty' => '12.5']]], $this->pemilik);
    $materials = $service->fresh()->materials;
    expect($materials->pluck('id')->all())->toBe([$sabun->id])
        ->and($materials->first()->pivot->qty_per_service)->toBe('12.50');

    $this->catalog->update($service, ['materials' => []], $this->pemilik);
    expect($service->fresh()->materials)->toHaveCount(0)
        ->and(DB::table('service_materials')->count())->toBe(0);
});

it('update boleh memakai nama sendiri tetapi menolak nama layanan lain', function () {
    Service::factory()->create(['name' => 'Cuci']);
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    $this->catalog->update($service, ['name' => 'Poles Body', 'duration_minutes' => 240], $this->pemilik);
    expect($service->fresh()->duration_minutes)->toBe(240);

    expect(array_keys(serviceErrors(fn () => $this->catalog->update($service, ['name' => 'cuci'], $this->pemilik))))->toBe(['name']);
});

it('update interval pengingat null atau kosong menghapus pengingat; garansi kosong menjadi 0', function () {
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    $this->catalog->update($service, ['reminder_interval_days' => null, 'warranty_days' => ''], $this->pemilik);

    expect($service->fresh()->reminder_interval_days)->toBeNull()->and($service->fresh()->warranty_days)->toBe(0);
});

it('satu galat membatalkan seluruh update, termasuk harga dan takaran yang valid', function () {
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    expect(array_keys(serviceErrors(fn () => $this->catalog->update($service, [
        'name' => 'Nama baru',
        'prices' => ['kecil' => 1, 'sedang' => 2, 'besar' => 3],
        'duration_minutes' => 5,
    ], $this->pemilik))))->toBe(['duration_minutes'])
        ->and($service->fresh()->name)->toBe('Poles Body')
        ->and($service->fresh()->load('prices')->priceMap()['kecil'])->toBe(450000);
});

// setActive dan list -----------------------------------------------------------------------------

it('setActive menonaktifkan layanan: hilang dari pemesanan baru, pesanan lama tidak terganggu', function () {
    Scenario::area('A1');
    $service = Scenario::service(60, '250000.00');
    $existing = Scenario::booking($service, '2026-12-08 10:00');

    $this->catalog->setActive($service, false, $this->pemilik);

    expect($service->fresh()->is_active)->toBeFalse()
        ->and($existing->fresh()->stage)->toBe(Stage::Menunggu)
        ->and(fn () => Scenario::booking($service, '2026-12-08 13:00'))->toThrow(ValidationException::class, 'Layanan yang dipilih tidak tersedia.');

    $this->catalog->setActive($service, true, $this->pemilik);
    expect(Scenario::booking($service, '2026-12-08 13:00')->service_id)->toBe($service->id);
});

it('list: menurut nama dengan harga dan takaran, dapat disaring aktif saja, tanpa N+1', function () {
    $wax = Material::factory()->create();
    foreach (['Cuci', 'Poles', 'Coating'] as $name) {
        $this->catalog->create(serviceInput(['name' => $name, 'materials' => [['material_id' => $wax->id, 'qty' => 10]]]), $this->pemilik);
    }
    $this->catalog->setActive(Service::query()->where('name', 'Poles')->firstOrFail(), false, $this->pemilik);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $all = $this->catalog->list();
    $names = $all->map(fn (Service $s) => [$s->name, count($s->priceMap()), $s->materials->count()])->all();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($names)->toBe([['Coating', 3, 1], ['Cuci', 3, 1], ['Poles', 3, 1]])
        ->and($queries)->toHaveCount(3)
        ->and($this->catalog->list(activeOnly: true)->pluck('name')->all())->toBe(['Coating', 'Cuci']);
});

/** Jalankan operasi bernama $operation sebagai $actor (dataset Pest tidak membawa Closure dengan andal). */
function catalogOperation(string $operation, ServiceCatalogService $catalog, Service $service, User $actor): mixed
{
    return match ($operation) {
        'create' => $catalog->create(serviceInput(['name' => 'Baru']), $actor),
        'update' => $catalog->update($service, ['name' => 'Baru'], $actor),
        'setActive' => $catalog->setActive($service, false, $actor),
    };
}

it('semua penulisan hanya untuk Pemilik', function (string $operation) {
    $service = $this->catalog->create(serviceInput(), $this->pemilik);

    foreach ([Scenario::kasir(), Scenario::teknisi()] as $actor) {
        expect(fn () => catalogOperation($operation, $this->catalog, $service, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat mengelola layanan dan harga.');
    }

    expect($service->fresh()->name)->toBe('Poles Body')->and(Service::query()->count())->toBe(1);
})->with(['create', 'update', 'setActive']);

// "Perubahan hanya berlaku untuk pesanan baru" -----------------------------------------------------

it('mengubah harga dan durasi tidak mengubah pesanan yang sudah ada, hanya pesanan baru', function () {
    Scenario::area('A1');
    $service = Scenario::service(60, '250000.00');
    $old = Scenario::booking($service, '2026-12-08 10:00', CarSize::Sedang);

    $this->catalog->update($service, [
        'duration_minutes' => 120,
        'prices' => ['kecil' => 300000, 'sedang' => 320000, 'besar' => 350000],
    ], $this->pemilik);

    $new = Scenario::booking($service, '2026-12-08 13:00', CarSize::Sedang);
    $oldFresh = $old->fresh();

    expect((int) $oldFresh->price)->toBe(250000)
        ->and($oldFresh->end_at->format('H:i'))->toBe('11:00')
        ->and($oldFresh->slots()->count())->toBe(2)
        ->and((int) $new->price)->toBe(320000)
        ->and($new->end_at->format('H:i'))->toBe('15:00')
        ->and($new->slots()->count())->toBe(4);
});

it('mengubah takaran setelah Selesai: pengembalian memakai jumlah yang sudah dikurangi; pesanan baru memakai takaran baru', function () {
    Scenario::area('A1');
    $wax = Material::factory()->create(['stock_qty' => 1000]);
    $service = $this->catalog->create(serviceInput([
        'name' => 'Cuci + Wax', 'duration_minutes' => 60, 'warranty_days' => 0, 'reminder_interval_days' => null,
        'materials' => [['material_id' => $wax->id, 'qty' => 30]],
    ]), $this->pemilik);
    $kasir = Scenario::kasir();
    $queue = app(QueueService::class);

    $first = Scenario::booking($service, '2026-12-08 10:00');
    foreach ([Stage::Dikerjakan, Stage::Qc, Stage::Selesai] as $ignored) {
        $queue->advanceStage($first, $kasir);
    }
    expect((string) $wax->fresh()->stock_qty)->toBe('970.00');

    $this->catalog->update($service, ['materials' => [['material_id' => $wax->id, 'qty' => 50]]], $this->pemilik);

    $queue->rollbackStage($first, 'cek ulang', $kasir);
    expect((string) $wax->fresh()->stock_qty)->toBe('1000.00');

    $second = Scenario::booking($service, '2026-12-08 13:00');
    foreach ([Stage::Dikerjakan, Stage::Qc, Stage::Selesai] as $ignored) {
        $queue->advanceStage($second, $kasir);
    }
    expect((string) $wax->fresh()->stock_qty)->toBe('950.00');
});

it('lama garansi yang diubah berlaku untuk Selesai berikutnya, bukan garansi yang sudah terbit', function () {
    $service = $this->catalog->create(serviceInput(['name' => 'Coating', 'warranty_days' => 30, 'reminder_interval_days' => 90]), $this->pemilik);
    $warranties = app(WarrantyService::class);

    $first = Scenario::pricedBooking(350000, $service, Stage::Selesai);
    $firstWarranty = $warranties->createForBooking($first);

    $this->catalog->update($service, ['warranty_days' => 365], $this->pemilik);

    $second = Scenario::pricedBooking(350000, $service, Stage::Selesai);
    $secondWarranty = $warranties->createForBooking($second);

    expect($firstWarranty->fresh()->end_date->toDateString())->toBe('2027-01-06')
        ->and($secondWarranty->end_date->toDateString())->toBe('2027-12-07');
});
