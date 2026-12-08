<?php

use App\Enums\StockMovementType;
use App\Exceptions\MasterDataRuleViolation;
use App\Models\Material;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\MaterialService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-405 / S16: MaterialService (master bahan: nama, satuan, batas minimum)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    $this->materials = app(MaterialService::class);
    $this->pemilik = Scenario::pemilik();
});

/**
 * @return array<string, string> galat per isian dari ValidationException yang dilempar $callback
 */
function materialErrors(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_map(fn (array $messages): string => $messages[0], $e->errors());
    }

    return [];
}

// create -----------------------------------------------------------------------------------------

it('create membuat bahan dengan satuan dan batas minimum, saldo awal nol tanpa jejak', function () {
    $material = $this->materials->create(['name' => '  Wax Premium ', 'unit' => ' gram ', 'min_stock' => '500'], $this->pemilik);

    expect($material->name)->toBe('Wax Premium')
        ->and($material->unit)->toBe('gram')
        ->and($material->stock_qty)->toBe('0.00')
        ->and($material->min_stock)->toBe('500.00')
        ->and(StockMovement::query()->count())->toBe(0);
});

it('create dengan stok awal mencatat satu baris masuk "Stok awal" atas nama pelaku', function () {
    $material = $this->materials->create(['name' => 'Polish', 'unit' => 'ml', 'min_stock' => 1000, 'initial_stock' => '2500,5'], $this->pemilik);

    $movement = StockMovement::query()->sole();
    expect($material->stock_qty)->toBe('2500.50')
        ->and($movement->type)->toBe(StockMovementType::Masuk)
        ->and($movement->material_id)->toBe($material->id)
        ->and($movement->qty)->toBe('2500.50')
        ->and($movement->note)->toBe('Stok awal')
        ->and($movement->created_by)->toBe($this->pemilik->id);
});

it('create tanpa batas minimum memakai nol; stok awal nol tidak mencatat baris', function () {
    $material = $this->materials->create(['name' => 'Lap', 'unit' => 'pcs', 'initial_stock' => '0'], $this->pemilik);

    expect($material->min_stock)->toBe('0.00')
        ->and(StockMovement::query()->count())->toBe(0);
});

it('create mengumpulkan semua galat isian', function () {
    expect(materialErrors(fn () => $this->materials->create([
        'name' => '', 'unit' => str_repeat('u', 21), 'min_stock' => '-5', 'initial_stock' => 'banyak',
    ], $this->pemilik)))->toHaveKeys(['name', 'unit', 'min_stock', 'initial_stock'])
        ->and(Material::query()->count())->toBe(0);
});

it('create menolak nama yang sudah dipakai (tanpa membedakan huruf) dan nama terlalu panjang', function () {
    Material::factory()->create(['name' => 'Wax']);

    expect(materialErrors(fn () => $this->materials->create(['name' => 'WAX', 'unit' => 'gram'], $this->pemilik)))
        ->toBe(['name' => 'Nama bahan sudah dipakai bahan lain.'])
        ->and(materialErrors(fn () => $this->materials->create(['name' => str_repeat('n', 101), 'unit' => 'gram'], $this->pemilik)))
        ->toHaveKey('name');
});

it('create tanpa name dan unit adalah galat isian', function () {
    expect(array_keys(materialErrors(fn () => $this->materials->create([], $this->pemilik))))->toBe(['name', 'unit']);
});

// update -----------------------------------------------------------------------------------------

it('update mengubah nama, satuan, dan batas minimum tanpa menyentuh saldo', function () {
    $material = Material::factory()->create(['name' => 'Wax', 'unit' => 'gram', 'stock_qty' => 750, 'min_stock' => 200]);

    $this->materials->update($material, ['name' => 'Wax Cair', 'unit' => 'ml', 'min_stock' => '300', 'stock_qty' => 99999], $this->pemilik);

    $fresh = $material->fresh();
    expect($fresh->name)->toBe('Wax Cair')
        ->and($fresh->unit)->toBe('ml')
        ->and($fresh->min_stock)->toBe('300.00')
        ->and($fresh->stock_qty)->toBe('750.00');
});

it('update sebagian hanya mengubah kunci yang dikirim; nama milik sendiri bukan duplikat', function () {
    $material = Material::factory()->create(['name' => 'Wax', 'unit' => 'gram', 'min_stock' => 200]);

    $this->materials->update($material, ['name' => 'Wax', 'min_stock' => 250], $this->pemilik);

    expect($material->fresh()->unit)->toBe('gram')->and($material->fresh()->min_stock)->toBe('250.00');
});

it('update menolak nama bahan lain dan batas minimum tidak sah', function () {
    Material::factory()->create(['name' => 'Sabun']);
    $material = Material::factory()->create(['name' => 'Wax']);

    expect(materialErrors(fn () => $this->materials->update($material, ['name' => 'sabun', 'min_stock' => '1,234'], $this->pemilik)))
        ->toHaveKeys(['name', 'min_stock'])
        ->and($material->fresh()->name)->toBe('Wax');
});

it('mengubah batas minimum langsung memengaruhi daftar peringatan', function () {
    $material = Material::factory()->create(['stock_qty' => 300, 'min_stock' => 200]);
    $inventory = app(InventoryService::class);
    expect($inventory->lowStockCount())->toBe(0);

    $this->materials->update($material, ['min_stock' => 400], $this->pemilik);

    expect($inventory->lowStockCount())->toBe(1);
});

// delete -----------------------------------------------------------------------------------------

it('delete menghapus bahan yang belum pernah dipakai', function () {
    $material = Material::factory()->create();

    $this->materials->delete($material, $this->pemilik);

    expect(Material::query()->count())->toBe(0);
});

it('delete menolak bahan yang punya riwayat stok', function () {
    $material = $this->materials->create(['name' => 'Wax', 'unit' => 'gram', 'initial_stock' => 100], $this->pemilik);

    expect(fn () => $this->materials->delete($material, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Bahan "Wax" sudah punya riwayat stok');

    expect(Material::query()->count())->toBe(1);
});

it('delete menolak bahan yang dipakai di takaran layanan dan menyebut nama layanannya', function () {
    $material = Material::factory()->create(['name' => 'Sabun']);
    $poles = Scenario::service(60, name: 'Poles');
    $cuci = Scenario::service(60, name: 'Cuci');
    foreach ([$poles, $cuci] as $service) {
        $service->materials()->attach($material->id, ['qty_per_service' => 10]);
    }

    try {
        $this->materials->delete($material, $this->pemilik);
        $this->fail('MasterDataRuleViolation tidak dilempar');
    } catch (MasterDataRuleViolation $e) {
        expect($e->getMessage())->toBe('Bahan "Sabun" dipakai pada takaran layanan '.$cuci->name.', '.$poles->name.'. Lepaskan dari takaran itu lebih dulu.');
    }

    $cuci->materials()->detach($material->id);
    $poles->materials()->detach($material->id);
    $this->materials->delete($material, $this->pemilik);

    expect(Material::query()->count())->toBe(0);
});

it('deletionBlock murni: alasan sama dengan pesan penolakan dan null untuk bahan bebas', function () {
    $free = Material::factory()->create();
    $used = Material::factory()->create(['name' => 'Wax']);
    StockMovement::query()->create(['material_id' => $used->id, 'type' => StockMovementType::Masuk, 'qty' => 5]);

    expect($this->materials->deletionBlock($free))->toBeNull()
        ->and($this->materials->deletionBlock($used))->toContain('sudah punya riwayat stok')
        ->and(Material::query()->count())->toBe(2);
});

it('delete bahan yang sudah terhapus tidak melempar', function () {
    $material = Material::factory()->create();
    Material::query()->whereKey($material->id)->delete();

    $this->materials->delete($material, $this->pemilik);

    expect(Material::query()->count())->toBe(0);
});

// otorisasi --------------------------------------------------------------------------------------

/** Jalankan operasi bernama $operation sebagai $actor (dataset Pest tidak membawa Closure dengan andal). */
function materialOperation(string $operation, MaterialService $materials, Material $material, User $actor): mixed
{
    return match ($operation) {
        'create' => $materials->create(['name' => 'Baru', 'unit' => 'ml'], $actor),
        'update' => $materials->update($material, ['name' => 'Baru'], $actor),
        'delete' => $materials->delete($material, $actor),
    };
}

it('semua penulisan hanya untuk Pemilik', function (string $operation) {
    $material = Material::factory()->create(['name' => 'Wax']);

    foreach ([Scenario::kasir(), Scenario::teknisi()] as $actor) {
        expect(fn () => materialOperation($operation, $this->materials, $material, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat mengelola bahan.');
    }

    expect($material->fresh()->name)->toBe('Wax')->and(Material::query()->count())->toBe(1);
})->with(['create', 'update', 'delete']);

// overview ---------------------------------------------------------------------------------------

it('overview: menurut nama, dengan jumlah layanan pemakai dan status menipis, dalam satu kueri', function () {
    $wax = Material::factory()->create(['name' => 'Wax', 'stock_qty' => 100, 'min_stock' => 200]);
    $sabun = Material::factory()->create(['name' => 'Sabun', 'stock_qty' => 5000, 'min_stock' => 1000]);
    Material::factory()->create(['name' => 'Aksesori', 'stock_qty' => '-3', 'min_stock' => 0]);
    foreach ([Scenario::service(), Scenario::service()] as $service) {
        $service->materials()->attach($sabun->id, ['qty_per_service' => 10]);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();
    $overview = $this->materials->overview();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1)
        ->and($overview->pluck('name')->all())->toBe(['Aksesori', 'Sabun', 'Wax'])
        ->and($overview->pluck('services_count')->all())->toBe([0, 2, 0])
        ->and($overview->map(fn (Material $m) => $m->isLowStock())->all())->toBe([true, false, true])
        ->and($overview->map(fn (Material $m) => $m->isOverdrawn())->all())->toBe([true, false, false])
        ->and($wax->fresh()->isLowStock())->toBeTrue();
});
