<?php

use App\Enums\Role;
use App\Enums\Stage;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WorkArea;
use App\Services\InventoryService;
use App\Services\QueueService;
use App\Services\ReportService;
use App\Support\Quantity;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MaterialSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Data demo (DatabaseSeeder) dipakai sungguhan: stok awal berjejak, takaran tiap layanan demo, dan seeder idempoten
|--------------------------------------------------------------------------
|
| Dunia di sini dibuat seeder (dev dan demo kepada mitra), bukan Service, jadi tes ini menjaga agar data demo yang
| dipakai orang pertama kali membuka aplikasi benar-benar konsisten: saldo bahan sama dengan jejaknya sejak awal
| (S16 "Jejak stok"), dan setiap layanan demo dapat dipesan lalu diselesaikan dengan takaran yang tertulis di seeder.
|
*/

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(jakarta('2026-12-07 07:30:00')); // Senin
    $this->seed(DatabaseSeeder::class);

    $this->kasir = User::query()->where('email', 'kasir@autowrap.test')->firstOrFail();
    $this->pemilik = User::query()->where('email', 'pemilik@autowrap.test')->firstOrFail();
});

/**
 * Saldo bahan dalam satuan-per-seratus, menurut nama bahan.
 *
 * @return array<string, int>
 */
function demoStock(): array
{
    return Material::query()->orderBy('name')->get()
        ->mapWithKeys(fn (Material $material): array => [$material->name => Quantity::units($material->stock_qty)])
        ->all();
}

/**
 * Saldo bahan menurut JEJAKNYA (masuk dan kembali menambah, keluar mengurangi), dihitung langsung dari tabel.
 *
 * @return array<string, int>
 */
function demoTrail(): array
{
    return DB::table('materials')
        ->leftJoin('stock_movements', 'stock_movements.material_id', '=', 'materials.id')
        ->groupBy('materials.id', 'materials.name')
        ->orderBy('materials.name')
        ->selectRaw("materials.name as name, COALESCE(SUM(CASE WHEN stock_movements.type = 'keluar' THEN -stock_movements.qty ELSE stock_movements.qty END), 0) as net")
        ->get()
        ->mapWithKeys(fn (object $row): array => [$row->name => Quantity::units((string) $row->net)])
        ->all();
}

it('data demo: stok awal tiap bahan tercatat sebagai satu jejak berlabel data demo atas nama Pemilik, dan saldo sama dengan jejaknya', function () {
    expect(Material::query()->count())->toBe(4)
        ->and(demoStock())->toBe(demoTrail());

    foreach (Material::query()->get() as $material) {
        $movement = StockMovement::query()->where('material_id', $material->id)->sole();

        expect($movement->type->value)->toBe('masuk')
            ->and($movement->note)->toBe('Stok awal (data demo)')
            ->and($movement->created_by)->toBe($this->pemilik->id)
            ->and(Quantity::units($movement->qty))->toBe(Quantity::units($material->stock_qty))
            ->and($movement->booking_id)->toBeNull();
    }

    // Tidak ada bahan yang menipis di awal; Pemilik dapat membuka laporan hari ini tanpa galat dan melihat hari kosong.
    $report = app(ReportService::class)->daily('2026-12-07', $this->pemilik);
    expect(app(InventoryService::class)->lowStockCount())->toBe(0)
        ->and($report->lowStock)->toBe([])
        ->and($report->isEmpty())->toBeTrue();
});

it('data demo: kelima layanan demo dapat dipesan online dan diselesaikan; stok berkurang persis sesuai takaran seeder', function () {
    $queue = app(QueueService::class);
    $before = demoStock();

    expect(Service::query()->count())->toBe(5)
        ->and(WorkArea::query()->count())->toBe(6);

    // Lima layanan di jam yang sama (08.00 esok hari) menempati lima dari enam area.
    $bookings = Service::query()->orderBy('id')->get()
        ->map(fn (Service $service) => Scenario::booking($service, '2026-12-08 08:00'));

    expect($bookings->pluck('work_area_id')->unique())->toHaveCount(5);

    foreach ($bookings as $booking) {
        while ($booking->stage !== Stage::Selesai) {
            $queue->advanceStage($booking, $this->kasir);
        }
    }

    // Cuci + Wax (Wax 30, Sabun 100), Poles Body (Polish 80, Sabun 100), Coating Ceramic (Coating 50, Sabun 100),
    // Interior Detailing (Sabun 50), Cuci Mesin (Sabun 50): sabun 400 ml dalam satuan-per-seratus = 40000.
    $used = ['Wax' => 30, 'Polish compound' => 80, 'Coating ceramic' => 50, 'Sabun shampoo' => 400];
    $after = demoStock();

    foreach ($used as $name => $quantity) {
        expect($before[$name] - $after[$name])->toBe($quantity * 100);
    }

    expect($after)->toBe(demoTrail())
        ->and(StockMovement::query()->where('type', 'keluar')->whereNull('reversed_at')->count())->toBe(8);  // 2 + 2 + 2 + 1 + 1 baris takaran

    // Hanya Poles Body (30 hari) dan Coating Ceramic (365 hari) bergaransi dan berpengingat.
    expect(Warranty::query()->count())->toBe(2)
        ->and(Reminder::query()->count())->toBe(2);
});

it('menjalankan seeder demo lagi tidak menggandakan jejak, tidak mereset saldo, dan tidak menambah baris induk', function () {
    $queue = app(QueueService::class);
    $booking = Scenario::booking(Service::query()->where('name', 'Poles Body')->firstOrFail(), '2026-12-08 08:00');

    while ($booking->stage !== Stage::Selesai) {
        $queue->advanceStage($booking, $this->kasir);
    }

    $stock = demoStock();
    $counts = [
        'movements' => StockMovement::query()->count(),
        'materials' => Material::query()->count(),
        'services' => Service::query()->count(),
        'areas' => WorkArea::query()->count(),
        'users' => User::query()->count(),
        'customers' => Customer::query()->count(),
    ];

    $this->seed(MaterialSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(demoStock())->toBe($stock)
        ->and([
            'movements' => StockMovement::query()->count(),
            'materials' => Material::query()->count(),
            'services' => Service::query()->count(),
            'areas' => WorkArea::query()->count(),
            'users' => User::query()->count(),
            'customers' => Customer::query()->count(),
        ])->toBe($counts)
        ->and(demoStock())->toBe(demoTrail())
        ->and(User::query()->where('role', Role::Pemilik->value)->count())->toBe(1);
});
