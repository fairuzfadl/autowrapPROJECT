<?php

use App\Enums\Stage;
use App\Enums\StockMovementType;
use App\Events\BookingMarkedSelesai;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\StageTransitionNotAllowed;
use App\Models\Booking;
use App\Models\Material;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Services\QueueService;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-401 / TC-06: stok mengikuti tahap pesanan lewat listener, di alur QueueService sungguhan
|--------------------------------------------------------------------------
|
| Selesai mengurangi stok (DeductStockOnSelesai), mundur dari Selesai mengembalikannya (RestoreStockOnRevert),
| keduanya sinkron di dalam transaksi tahap. Janji dialog mundur "Stok bahan untuk pesanan ini akan dikembalikan."
| dibuktikan di sini.
|
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 08:30:00')); // Senin
    Scenario::businessHours();
    Scenario::area('A1');
    $this->queue = app(QueueService::class);
    $this->kasir = Scenario::kasir();

    $this->wax = Material::factory()->create(['name' => 'Wax', 'unit' => 'gram', 'stock_qty' => 1000, 'min_stock' => 200]);
    $this->sabun = Material::factory()->create(['name' => 'Sabun', 'unit' => 'ml', 'stock_qty' => 5000, 'min_stock' => 1000]);
    $this->service = Scenario::service(60);
    $this->service->materials()->attach([
        $this->wax->id => ['qty_per_service' => 30],
        $this->sabun->id => ['qty_per_service' => 100],
    ]);

    $this->waxStock = fn (): string => (string) Material::query()->whereKey($this->wax->id)->value('stock_qty');
    $this->sabunStock = fn (): string => (string) Material::query()->whereKey($this->sabun->id)->value('stock_qty');
    $this->activeOut = fn (Booking $booking): int => StockMovement::query()
        ->where('booking_id', $booking->id)->where('type', 'keluar')->whereNull('reversed_at')->count();

    /** Majukan pesanan lewat Kasir sampai tahap $target. */
    $this->moveTo = function (Booking $booking, Stage $target): void {
        while ($booking->stage !== $target) {
            $this->queue->advanceStage($booking, $this->kasir);
        }
    };
});

it('TC-06: Selesai, mundur, Selesai, mundur lewat QueueService: saldo bersih tidak berubah, paling banyak satu baris keluar aktif', function () {
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');
    ($this->moveTo)($booking, Stage::Qc);
    expect(($this->waxStock)())->toBe('1000.00');   // belum Selesai: stok utuh

    $this->queue->advanceStage($booking, $this->kasir);                                  // 1. Selesai
    expect($booking->stage)->toBe(Stage::Selesai)
        ->and(($this->waxStock)())->toBe('970.00')
        ->and(($this->sabunStock)())->toBe('4900.00')
        ->and(($this->activeOut)($booking))->toBe(2);

    $this->queue->rollbackStage($booking, 'Ada goresan di pintu', $this->kasir);         // 2. mundur
    expect($booking->stage)->toBe(Stage::Qc)
        ->and(($this->waxStock)())->toBe('1000.00')
        ->and(($this->sabunStock)())->toBe('5000.00')
        ->and(($this->activeOut)($booking))->toBe(0);

    $this->queue->advanceStage($booking, $this->kasir);                                  // 3. Selesai lagi
    expect(($this->waxStock)())->toBe('970.00')
        ->and(($this->activeOut)($booking))->toBe(2);

    $this->queue->rollbackStage($booking, 'Poles ulang kap mesin', $this->kasir);        // 4. mundur lagi
    expect(($this->waxStock)())->toBe('1000.00')
        ->and(($this->sabunStock)())->toBe('5000.00')
        ->and(($this->activeOut)($booking))->toBe(0);

    $rows = StockMovement::query()->where('booking_id', $booking->id)->where('material_id', $this->wax->id)->orderBy('id')->get();
    expect($rows->map(fn (StockMovement $row) => $row->type->value)->all())->toBe(['keluar', 'kembali', 'keluar', 'kembali'])
        ->and($rows->filter(fn (StockMovement $row) => $row->type === StockMovementType::Kembali)->pluck('note')->values()->all())->toBe([
            'Pesanan '.$booking->booking_code.' dimundurkan dari Selesai: Ada goresan di pintu',
            'Pesanan '.$booking->booking_code.' dimundurkan dari Selesai: Poles ulang kap mesin',
        ])
        ->and($rows->pluck('created_by')->unique()->values()->all())->toBe([$this->kasir->id]);
});

it('Selesai lalu Diambil tidak mengurangi dua kali; mundur dari Diambil ke Selesai tidak mengembalikan stok', function () {
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');
    ($this->moveTo)($booking, Stage::Selesai);

    $this->queue->advanceStage($booking, $this->kasir);                                  // Diambil
    expect($booking->stage)->toBe(Stage::Diambil)
        ->and(($this->waxStock)())->toBe('970.00');

    $this->queue->rollbackStage($booking, 'Salah tekan Diambil', $this->kasir);          // Diambil -> Selesai
    expect($booking->stage)->toBe(Stage::Selesai)
        ->and(($this->waxStock)())->toBe('970.00')
        ->and(($this->activeOut)($booking))->toBe(2);
});

it('mundur dari QC atau Dikerjakan (bukan dari Selesai) tidak menyentuh stok', function () {
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');
    ($this->moveTo)($booking, Stage::Qc);

    $this->queue->rollbackStage($booking, 'Kembali ke pengerjaan', $this->kasir);

    expect($booking->stage)->toBe(Stage::Dikerjakan)
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(($this->waxStock)())->toBe('1000.00');
});

it('pesanan layanan tanpa takaran menyelesaikan dan memundurkan tanpa baris stok', function () {
    $plain = Scenario::service(60);
    $booking = Scenario::booking($plain, '2026-12-07 10:00');
    ($this->moveTo)($booking, Stage::Selesai);
    $this->queue->rollbackStage($booking, 'Cek ulang', $this->kasir);

    expect(StockMovement::query()->count())->toBe(0);
});

it('klik ganda "Selesai" (tahap sudah berubah) ditolak dan stok hanya dikurangi sekali', function () {
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');
    ($this->moveTo)($booking, Stage::Qc);

    $this->queue->advanceStage($booking, $this->kasir, Stage::Qc);
    $stale = Booking::query()->findOrFail($booking->id);

    expect(fn () => $this->queue->advanceStage($stale, $this->kasir, Stage::Qc))->toThrow(BookingRuleViolation::class)
        ->and(($this->waxStock)())->toBe('970.00')
        ->and(($this->activeOut)($booking))->toBe(2);
});

it('Teknisi tidak dapat menandai Selesai, jadi stok tidak berubah (TC-05)', function () {
    $teknisi = Scenario::teknisi();
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');
    $this->queue->assignTechnician($booking, $teknisi->id, $this->kasir);
    $this->queue->advanceStage($booking, $teknisi);
    $this->queue->advanceStage($booking, $teknisi);

    expect(fn () => $this->queue->advanceStage($booking, $teknisi))->toThrow(StageTransitionNotAllowed::class)
        ->and(($this->waxStock)())->toBe('1000.00')
        ->and(StockMovement::query()->count())->toBe(0);
});

it('listener lain yang gagal membatalkan seluruh Selesai: tahap tetap QC dan stok tidak berkurang', function () {
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');
    ($this->moveTo)($booking, Stage::Qc);

    // Didaftarkan SETELAH listener otomatis, jadi berjalan sesudah pengurangan stok di transaksi yang sama.
    Event::listen(BookingMarkedSelesai::class, function (): void {
        throw new RuntimeException('listener rusak');
    });

    expect(fn () => $this->queue->advanceStage($booking, $this->kasir))->toThrow(RuntimeException::class, 'listener rusak');

    expect(Booking::query()->findOrFail($booking->id)->stage)->toBe(Stage::Qc)
        ->and(($this->waxStock)())->toBe('1000.00')
        ->and(($this->sabunStock)())->toBe('5000.00')
        ->and(StockMovement::query()->count())->toBe(0);
});

it('stok tidak cukup tidak menghalangi Selesai; bahan muncul di peringatan dan pulih setelah mundur', function () {
    $this->wax->update(['stock_qty' => 10]);
    $booking = Scenario::booking($this->service, '2026-12-07 10:00');

    ($this->moveTo)($booking, Stage::Selesai);

    $inventory = app(InventoryService::class);
    expect($booking->stage)->toBe(Stage::Selesai)
        ->and(($this->waxStock)())->toBe('-20.00')
        ->and($inventory->lowStockList()->pluck('name')->all())->toBe(['Wax']);

    $this->queue->rollbackStage($booking, 'Salah tandai', $this->kasir);

    expect(($this->waxStock)())->toBe('10.00');
});

it('dua pesanan dengan bahan sama: mundur satu pesanan tidak memengaruhi pesanan lain', function () {
    $first = Scenario::booking($this->service, '2026-12-07 10:00');
    $second = Scenario::booking($this->service, '2026-12-07 13:00');
    ($this->moveTo)($first, Stage::Selesai);
    ($this->moveTo)($second, Stage::Selesai);
    expect(($this->waxStock)())->toBe('940.00');

    $this->queue->rollbackStage($first, 'Cek ulang', $this->kasir);

    expect(($this->waxStock)())->toBe('970.00')
        ->and(($this->activeOut)($first))->toBe(0)
        ->and(($this->activeOut)($second))->toBe(2);
});
