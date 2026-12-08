<?php

use App\Enums\Stage;
use App\Enums\StockMovementType;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Material;
use App\Models\Service;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-401 / T-402: InventoryService (stok idempoten, stok masuk, peringatan)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    $this->inventory = app(InventoryService::class);
    $this->kasir = Scenario::kasir();
    $this->pemilik = Scenario::pemilik();
});

/**
 * Layanan dengan takaran Wax 30 gram dan Sabun 100 ml per pesanan.
 *
 * @return array{wax: Material, sabun: Material, service: Service}
 */
function stockSetup(int|string $wax = 1000, int|string $sabun = 5000): array
{
    $waxMaterial = Material::factory()->create(['name' => 'Wax', 'unit' => 'gram', 'stock_qty' => $wax, 'min_stock' => 200]);
    $sabunMaterial = Material::factory()->create(['name' => 'Sabun', 'unit' => 'ml', 'stock_qty' => $sabun, 'min_stock' => 1000]);
    $service = Scenario::service();
    $service->materials()->attach([
        $waxMaterial->id => ['qty_per_service' => 30],
        $sabunMaterial->id => ['qty_per_service' => 100],
    ]);

    return ['wax' => $waxMaterial, 'sabun' => $sabunMaterial, 'service' => $service];
}

function stockBooking(Service $service, Stage $stage = Stage::Selesai): Booking
{
    return Scenario::rawBooking(['service_id' => $service->id], $stage);
}

function stockOf(Material $material): string
{
    return (string) Material::query()->whereKey($material->id)->value('stock_qty');
}

function activeOutCount(Booking $booking, ?Material $material = null): int
{
    return StockMovement::query()
        ->where('booking_id', $booking->id)
        ->where('type', StockMovementType::Keluar->value)
        ->whereNull('reversed_at')
        ->when($material !== null, fn ($query) => $query->where('material_id', $material->id))
        ->count();
}

/**
 * Kunci galat dari ValidationException yang dilempar $callback ([] bila tidak ada galat).
 *
 * @return list<string>
 */
function stockErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

// deductStock ------------------------------------------------------------------------------------

it('deductStock mengurangi saldo sesuai takaran layanan dan mencatat baris keluar', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);

    $created = $this->inventory->deductStock($booking, $this->kasir);

    expect($created)->toHaveCount(2)
        ->and(stockOf($setup['wax']))->toBe('970.00')
        ->and(stockOf($setup['sabun']))->toBe('4900.00');

    $wax = $created->firstWhere('material_id', $setup['wax']->id);
    expect($wax->type)->toBe(StockMovementType::Keluar)
        ->and($wax->qty)->toBe('30.00')
        ->and($wax->booking_id)->toBe($booking->id)
        ->and($wax->created_by)->toBe($this->kasir->id)
        ->and($wax->reversed_at)->toBeNull()
        ->and($wax->note)->toBe('Pemakaian pesanan '.$booking->booking_code)
        ->and($wax->material->stock_qty)->toBe('970.00');
});

it('deductStock idempoten: pemanggilan kedua tidak mengubah saldo dan tidak menambah baris', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);

    $this->inventory->deductStock($booking, $this->kasir);
    $again = $this->inventory->deductStock($booking, $this->kasir);

    expect($again)->toHaveCount(0)
        ->and(stockOf($setup['wax']))->toBe('970.00')
        ->and(stockOf($setup['sabun']))->toBe('4900.00')
        ->and(StockMovement::query()->where('booking_id', $booking->id)->count())->toBe(2)
        ->and(activeOutCount($booking, $setup['wax']))->toBe(1);
});

it('deductStock tanpa pelaku (proses sistem) mencatat created_by kosong', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);

    $created = $this->inventory->deductStock($booking);

    expect($created->pluck('created_by')->unique()->all())->toBe([null]);
});

it('deductStock tidak berbuat apa-apa untuk layanan tanpa takaran', function () {
    $service = Scenario::service();
    $booking = stockBooking($service);
    Material::factory()->create(['stock_qty' => 500]);

    expect($this->inventory->deductStock($booking, $this->kasir))->toHaveCount(0)
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(Material::query()->sole()->stock_qty)->toBe('500.00');
});

it('deductStock melewati baris takaran bernilai 0', function () {
    $setup = stockSetup();
    $setup['service']->materials()->updateExistingPivot($setup['sabun']->id, ['qty_per_service' => 0]);
    $booking = stockBooking($setup['service']);

    $created = $this->inventory->deductStock($booking, $this->kasir);

    expect($created)->toHaveCount(1)
        ->and($created->sole()->material_id)->toBe($setup['wax']->id)
        ->and(stockOf($setup['sabun']))->toBe('5000.00');
});

it('deductStock menghitung takaran pecahan dengan tepat (tanpa galat float)', function () {
    $material = Material::factory()->create(['stock_qty' => '10.00']);
    $service = Scenario::service();
    $service->materials()->attach($material->id, ['qty_per_service' => '0.10']);

    foreach (range(1, 3) as $ignored) {
        $this->inventory->deductStock(stockBooking($service), $this->kasir);
    }

    expect(stockOf($material))->toBe('9.70');
});

it('deductStock menolak pesanan yang belum Selesai dan tidak mengubah apa pun', function (Stage $stage) {
    $setup = stockSetup();
    $booking = stockBooking($setup['service'], $stage);

    expect(fn () => $this->inventory->deductStock($booking, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'Stok hanya dikurangi untuk pesanan yang sudah Selesai.');

    expect(StockMovement::query()->count())->toBe(0)
        ->and(stockOf($setup['wax']))->toBe('1000.00');
})->with([Stage::Menunggu, Stage::Dikerjakan, Stage::Qc, Stage::Batal]);

it('deductStock menerima pesanan yang sudah Diambil (pemulihan data)', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service'], Stage::Diambil);

    expect($this->inventory->deductStock($booking, $this->kasir))->toHaveCount(2)
        ->and(stockOf($setup['wax']))->toBe('970.00');
});

it('deductStock menyegarkan pesanan dari basis data: tahap basi di tangan pemanggil tidak dipercaya', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service'], Stage::Qc);
    $stale = Booking::query()->findOrFail($booking->id);
    $booking->update(['stage' => Stage::Selesai]);

    // $stale masih berisi tahap QC; kunci baris memuat ulang kondisi terkini (Selesai).
    expect($this->inventory->deductStock($stale, $this->kasir))->toHaveCount(2);
});

it('deductStock hanya mengurangi bahan baru bila takaran bertambah setelah pengurangan pertama', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    $poles = Material::factory()->create(['stock_qty' => 100]);
    $setup['service']->materials()->attach($poles->id, ['qty_per_service' => 15]);

    $created = $this->inventory->deductStock($booking, $this->kasir);

    expect($created)->toHaveCount(1)
        ->and($created->sole()->material_id)->toBe($poles->id)
        ->and(stockOf($poles))->toBe('85.00')
        ->and(stockOf($setup['wax']))->toBe('970.00');
});

it('deductStock dua pesanan berbeda mengurangi bahan yang sama masing-masing sekali', function () {
    $setup = stockSetup();

    $this->inventory->deductStock(stockBooking($setup['service']), $this->kasir);
    $this->inventory->deductStock(stockBooking($setup['service']), $this->kasir);

    expect(stockOf($setup['wax']))->toBe('940.00')
        ->and(StockMovement::query()->where('type', 'keluar')->count())->toBe(4);
});

// Stok tidak cukup: keputusan "tidak memblokir Selesai" --------------------------------------------

it('stok tidak cukup TIDAK memblokir: saldo menjadi minus, tercatat di log, dan bahan masuk daftar peringatan', function () {
    Log::spy();
    $setup = stockSetup(wax: 10, sabun: 5000);
    $booking = stockBooking($setup['service']);

    $created = $this->inventory->deductStock($booking, $this->kasir);

    expect($created)->toHaveCount(2)
        ->and(stockOf($setup['wax']))->toBe('-20.00')
        ->and($setup['wax']->fresh()->isOverdrawn())->toBeTrue()
        ->and($setup['sabun']->fresh()->isOverdrawn())->toBeFalse()
        ->and($this->inventory->lowStockList()->pluck('name')->all())->toBe(['Wax']);

    Log::shouldHaveReceived('warning')->once()->with('inventory.stock_negative', Mockery::on(
        fn (array $context) => $context['booking_id'] === $booking->id
            && $context['material_id'] === $setup['wax']->id
            && $context['stock_qty'] === '-20.00',
    ));
});

it('pengembalian setelah saldo minus memulihkan saldo ke angka semula', function () {
    $setup = stockSetup(wax: 10);
    $booking = stockBooking($setup['service']);

    $this->inventory->deductStock($booking, $this->kasir);
    $this->inventory->restoreStock($booking, $this->kasir);

    expect(stockOf($setup['wax']))->toBe('10.00');
});

// restoreStock -----------------------------------------------------------------------------------

it('restoreStock menambah saldo, memberi reversed_at pada baris keluar, dan mencatat baris kembali', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    $this->travelTo(jakarta('2026-12-07 11:15:00'));
    $back = $this->inventory->restoreStock($booking, $this->kasir, 'Ada goresan, perlu dipoles ulang');

    expect($back)->toHaveCount(2)
        ->and(stockOf($setup['wax']))->toBe('1000.00')
        ->and(stockOf($setup['sabun']))->toBe('5000.00')
        ->and(activeOutCount($booking))->toBe(0);

    $kembali = $back->firstWhere('material_id', $setup['wax']->id);
    expect($kembali->type)->toBe(StockMovementType::Kembali)
        ->and($kembali->qty)->toBe('30.00')
        ->and($kembali->booking_id)->toBe($booking->id)
        ->and($kembali->created_by)->toBe($this->kasir->id)
        ->and($kembali->note)->toBe('Pesanan '.$booking->booking_code.' dimundurkan dari Selesai: Ada goresan, perlu dipoles ulang')
        ->and($kembali->material->stock_qty)->toBe('1000.00');

    $keluar = StockMovement::query()->where('booking_id', $booking->id)->where('type', 'keluar')->get();
    expect($keluar)->toHaveCount(2)
        ->and($keluar->every(fn (StockMovement $row) => $row->reversed_at?->format('Y-m-d H:i:s') === '2026-12-07 11:15:00'))->toBeTrue()
        ->and(DB::table('stock_movements')->where('booking_id', $booking->id)->where('type', 'keluar')->whereNotNull('active_out_key')->count())->toBe(0);
});

it('restoreStock idempoten: pemanggilan kedua tidak menambah saldo lagi', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    $this->inventory->restoreStock($booking, $this->kasir);
    $again = $this->inventory->restoreStock($booking, $this->kasir);

    expect($again)->toHaveCount(0)
        ->and(stockOf($setup['wax']))->toBe('1000.00')
        ->and(StockMovement::query()->where('type', 'kembali')->count())->toBe(2);
});

it('restoreStock tanpa pengurangan sebelumnya tidak melakukan apa pun', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);

    expect($this->inventory->restoreStock($booking, $this->kasir))->toHaveCount(0)
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(stockOf($setup['wax']))->toBe('1000.00');
});

it('restoreStock mengembalikan jumlah yang benar-benar dikurangi walau takaran layanan sudah diubah', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    $setup['service']->materials()->updateExistingPivot($setup['wax']->id, ['qty_per_service' => 45]);
    $setup['service']->materials()->detach($setup['sabun']->id);

    $this->inventory->restoreStock($booking, $this->kasir);

    expect(stockOf($setup['wax']))->toBe('1000.00')
        ->and(stockOf($setup['sabun']))->toBe('5000.00');
});

it('restoreStock tanpa alasan memakai catatan standar', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    $back = $this->inventory->restoreStock($booking, $this->kasir);

    expect($back->first()->note)->toBe('Pesanan '.$booking->booking_code.' dimundurkan dari Selesai');
});

it('catatan pengembalian dipotong agar muat di kolom 255 karakter', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    $back = $this->inventory->restoreStock($booking, $this->kasir, str_repeat('a', 255));

    expect(mb_strlen($back->first()->note))->toBeLessThanOrEqual(255);
});

it('restoreStock hanya menyentuh pesanan yang dimundurkan, bukan pesanan lain yang memakai bahan sama', function () {
    $setup = stockSetup();
    $first = stockBooking($setup['service']);
    $second = stockBooking($setup['service']);
    $this->inventory->deductStock($first, $this->kasir);
    $this->inventory->deductStock($second, $this->kasir);

    $this->inventory->restoreStock($first, $this->kasir);

    expect(stockOf($setup['wax']))->toBe('970.00')
        ->and(activeOutCount($first))->toBe(0)
        ->and(activeOutCount($second))->toBe(2);
});

// Siklus TC-06 -----------------------------------------------------------------------------------

it('TC-06: Selesai, mundur, Selesai, mundur: saldo bersih tidak berubah dan paling banyak satu baris keluar aktif', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);

    $this->inventory->deductStock($booking, $this->kasir);                  // Selesai
    expect(stockOf($setup['wax']))->toBe('970.00')
        ->and(activeOutCount($booking, $setup['wax']))->toBe(1);

    $this->inventory->restoreStock($booking, $this->kasir, 'mundur 1');     // mundur
    expect(stockOf($setup['wax']))->toBe('1000.00')
        ->and(activeOutCount($booking, $setup['wax']))->toBe(0);

    $this->inventory->deductStock($booking, $this->kasir);                  // Selesai lagi
    expect(stockOf($setup['wax']))->toBe('970.00')
        ->and(activeOutCount($booking, $setup['wax']))->toBe(1);

    $this->inventory->restoreStock($booking, $this->kasir, 'mundur 2');     // mundur lagi
    expect(stockOf($setup['wax']))->toBe('1000.00')
        ->and(stockOf($setup['sabun']))->toBe('5000.00')
        ->and(activeOutCount($booking, $setup['wax']))->toBe(0);

    // Jejak lengkap: 2 keluar + 2 kembali per bahan, semua keluar sudah di-reverse.
    $rows = StockMovement::query()->where('booking_id', $booking->id)->where('material_id', $setup['wax']->id)->orderBy('id')->get();
    expect($rows->map(fn (StockMovement $row) => $row->type->value)->all())->toBe(['keluar', 'kembali', 'keluar', 'kembali'])
        ->and($rows->where('type', StockMovementType::Keluar)->every(fn (StockMovement $row) => $row->reversed_at !== null))->toBeTrue()
        ->and($rows->where('type', StockMovementType::Kembali)->pluck('qty')->values()->all())->toBe(['30.00', '30.00']);
});

it('pengurangan ganda yang lolos dari service tetap ditolak basis data (UNIQUE active_out_key)', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->deductStock($booking, $this->kasir);

    expect(fn () => StockMovement::query()->create([
        'material_id' => $setup['wax']->id,
        'type' => StockMovementType::Keluar,
        'qty' => '30.00',
        'booking_id' => $booking->id,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('deductStock ikut batal bila transaksi pembungkusnya di-rollback (sinkron di transaksi yang sama)', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);

    try {
        DB::transaction(function () use ($booking) {
            $this->inventory->deductStock($booking, $this->kasir);

            throw new RuntimeException('gagal setelah stok dikurangi');
        });
    } catch (RuntimeException) {
        // diharapkan
    }

    expect(stockOf($setup['wax']))->toBe('1000.00')
        ->and(StockMovement::query()->count())->toBe(0);
});

// addStock ---------------------------------------------------------------------------------------

it('addStock menambah saldo dan mencatat baris masuk dengan pelaku dan catatan', function () {
    $material = Material::factory()->create(['stock_qty' => 100]);

    $movement = $this->inventory->addStock($material, 250, $this->pemilik, '  Beli di Toko Maju  ');

    expect($movement->type)->toBe(StockMovementType::Masuk)
        ->and($movement->qty)->toBe('250.00')
        ->and($movement->booking_id)->toBeNull()
        ->and($movement->created_by)->toBe($this->pemilik->id)
        ->and($movement->note)->toBe('Beli di Toko Maju')
        ->and($movement->material->stock_qty)->toBe('350.00')
        ->and(stockOf($material))->toBe('350.00')
        ->and(StockMovement::query()->count())->toBe(1);
});

it('addStock menerima id bahan, desimal koma, dan catatan kosong sebagai null', function () {
    $material = Material::factory()->create(['stock_qty' => 0]);

    $movement = $this->inventory->addStock($material->id, '2,5', $this->pemilik, '   ');

    expect($movement->qty)->toBe('2.50')
        ->and($movement->note)->toBeNull()
        ->and(stockOf($material))->toBe('2.50');
});

it('addStock beberapa kali menjumlahkan tepat', function () {
    $material = Material::factory()->create(['stock_qty' => 0]);

    foreach (['0.10', '0.20', '0.30'] as $qty) {
        $this->inventory->addStock($material, $qty, $this->pemilik);
    }

    expect(stockOf($material))->toBe('0.60');
});

it('addStock hanya untuk Pemilik', function (string $role) {
    $material = Material::factory()->create(['stock_qty' => 100]);
    $actor = $role === 'kasir' ? $this->kasir : Scenario::teknisi();

    expect(fn () => $this->inventory->addStock($material, 10, $actor))
        ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat mencatat stok masuk.');

    expect(stockOf($material))->toBe('100.00')
        ->and(StockMovement::query()->count())->toBe(0);
})->with(['kasir', 'teknisi']);

it('addStock menolak jumlah yang tidak sah dengan galat pada isian qty', function (int|float|string $qty) {
    $material = Material::factory()->create(['stock_qty' => 100]);

    expect(stockErrorKeys(fn () => $this->inventory->addStock($material, $qty, $this->pemilik)))->toBe(['qty'])
        ->and(stockOf($material))->toBe('100.00')
        ->and(StockMovement::query()->count())->toBe(0);
})->with([
    'nol' => [0],
    'nol teks' => ['0.00'],
    'negatif' => ['-5'],
    'huruf' => ['abc'],
    'kosong' => [''],
    'tiga desimal' => ['1.250'],
    'notasi ilmiah' => ['1e3'],
    'float terlalu presisi' => [0.001],
    'melebihi kapasitas kolom' => ['99999999999'],
]);

it('addStock menolak saldo yang akan melebihi kapasitas kolom DECIMAL(12,2)', function () {
    $material = Material::factory()->create(['stock_qty' => '9999999999.00']);

    expect(stockErrorKeys(fn () => $this->inventory->addStock($material, 1, $this->pemilik)))->toBe(['qty'])
        ->and(stockOf($material))->toBe('9999999999.00');
});

it('addStock menolak catatan lebih dari 255 karakter', function () {
    $material = Material::factory()->create(['stock_qty' => 100]);

    expect(stockErrorKeys(fn () => $this->inventory->addStock($material, 5, $this->pemilik, str_repeat('x', 256))))->toBe(['note'])
        ->and($this->inventory->addStock($material, 5, $this->pemilik, str_repeat('x', 255))->note)->toHaveLength(255);
});

it('addStock untuk id bahan yang tidak ada melempar ModelNotFoundException', function () {
    expect(fn () => $this->inventory->addStock(999999, 5, $this->pemilik))->toThrow(ModelNotFoundException::class);
});

// lowStockList / lowStockCount -------------------------------------------------------------------

it('lowStockList berisi bahan di bawah minimum saja, paling kekurangan dulu', function () {
    Material::factory()->create(['name' => 'Aman', 'stock_qty' => 500, 'min_stock' => 200]);
    Material::factory()->create(['name' => 'Tepat di batas', 'stock_qty' => 200, 'min_stock' => 200]);
    Material::factory()->create(['name' => 'Sedikit kurang', 'stock_qty' => '195.50', 'min_stock' => 200]);
    Material::factory()->create(['name' => 'Habis', 'stock_qty' => 0, 'min_stock' => 50]);
    Material::factory()->create(['name' => 'Sangat kurang', 'stock_qty' => 10, 'min_stock' => 400]);
    Material::factory()->create(['name' => 'Minus tanpa batas', 'stock_qty' => '-5', 'min_stock' => 0]);
    Material::factory()->create(['name' => 'Nol tanpa batas', 'stock_qty' => 0, 'min_stock' => 0]);

    expect($this->inventory->lowStockList()->pluck('name')->all())
        ->toBe(['Sangat kurang', 'Habis', 'Minus tanpa batas', 'Sedikit kurang'])
        ->and($this->inventory->lowStockCount())->toBe(4);
});

it('lowStockList dan lowStockCount kosong bila semua bahan aman', function () {
    Material::factory()->count(2)->create(['stock_qty' => 900, 'min_stock' => 100]);

    expect($this->inventory->lowStockList())->toHaveCount(0)
        ->and($this->inventory->lowStockCount())->toBe(0);
});

it('lowStockCount memakai satu kueri COUNT (murah untuk lencana navigasi)', function () {
    Material::factory()->lowStock()->count(3)->create();

    DB::enableQueryLog();
    DB::flushQueryLog();
    $count = $this->inventory->lowStockCount();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($count)->toBe(3)
        ->and($queries)->toHaveCount(1)
        ->and(strtolower($queries[0]['query']))->toContain('count(*)');
});

it('stok masuk mengeluarkan bahan dari daftar peringatan, pengurangan memasukkannya', function () {
    $material = Material::factory()->create(['stock_qty' => 100, 'min_stock' => 200]);
    expect($this->inventory->lowStockCount())->toBe(1);

    $this->inventory->addStock($material, 100, $this->pemilik);
    expect($this->inventory->lowStockCount())->toBe(0);

    $service = Scenario::service();
    $service->materials()->attach($material->id, ['qty_per_service' => 5]);
    $this->inventory->deductStock(stockBooking($service), $this->kasir);
    expect($this->inventory->lowStockCount())->toBe(1);
});

// Model Material ---------------------------------------------------------------------------------

it('Material::isLowStock mengikuti aturan stock_qty < min_stock (tepat di batas belum menipis)', function (string $stock, string $min, bool $expected) {
    $material = Material::factory()->make(['stock_qty' => $stock, 'min_stock' => $min]);

    expect($material->isLowStock())->toBe($expected);
})->with([
    ['199.99', '200.00', true],
    ['200.00', '200.00', false],
    ['200.01', '200.00', false],
    ['-1.00', '0.00', true],
    ['0.00', '0.00', false],
]);

// movements --------------------------------------------------------------------------------------

it('movements menampilkan jejak terbaru dulu dengan pelaku dan pesanan, tanpa N+1', function () {
    $setup = stockSetup();
    $booking = stockBooking($setup['service']);
    $this->inventory->addStock($setup['wax'], 100, $this->pemilik, 'Stok awal');
    $this->inventory->deductStock($booking, $this->kasir);
    $this->inventory->restoreStock($booking, $this->kasir);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $rows = $this->inventory->movements($setup['wax']);
    $names = $rows->map(fn (StockMovement $row) => [$row->type->value, $row->creator?->name, $row->booking?->booking_code])->all();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($names)->toBe([
        ['kembali', $this->kasir->name, $booking->booking_code],
        ['keluar', $this->kasir->name, $booking->booking_code],
        ['masuk', $this->pemilik->name, null],
    ])->and($queries)->toHaveCount(3);

    expect($this->inventory->movements($setup['wax']->id, 2))->toHaveCount(2);
});
