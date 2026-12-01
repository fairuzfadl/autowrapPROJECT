<?php

use App\Enums\StockMovementType;
use App\Models\Booking;
use App\Models\Material;
use App\Models\StockMovement;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function makeMovement(Booking $booking, Material $material, StockMovementType $type, ?string $reversedAt = null): StockMovement
{
    return StockMovement::create([
        'material_id' => $material->id,
        'type' => $type,
        'qty' => 10,
        'booking_id' => $booking->id,
        'reversed_at' => $reversedAt,
    ]);
}

it('menolak baris keluar aktif kedua untuk pesanan + bahan yang sama', function () {
    $booking = Booking::factory()->create();
    $material = Material::factory()->create();

    makeMovement($booking, $material, StockMovementType::Keluar);

    expect(fn () => makeMovement($booking, $material, StockMovementType::Keluar))
        ->toThrow(QueryException::class);

    expect(StockMovement::where('booking_id', $booking->id)->count())->toBe(1);
});

it('mengisi active_out_key dengan "booking_id-material_id" untuk keluar aktif', function () {
    $booking = Booking::factory()->create();
    $material = Material::factory()->create();

    $out = makeMovement($booking, $material, StockMovementType::Keluar)->refresh();

    expect($out->active_out_key)->toBe("{$booking->id}-{$material->id}");
});

it('mengizinkan keluar baru setelah baris lama diberi reversed_at', function () {
    $booking = Booking::factory()->create();
    $material = Material::factory()->create();

    $first = makeMovement($booking, $material, StockMovementType::Keluar);

    // restoreStock: tandai baris keluar lama sebagai dibatalkan lalu catat 'kembali'.
    $first->update(['reversed_at' => now()]);
    makeMovement($booking, $material, StockMovementType::Kembali);

    // Selesai lagi: keluar aktif baru diperbolehkan.
    $second = makeMovement($booking, $material, StockMovementType::Keluar);

    expect($second->exists)->toBeTrue()
        ->and(DB::table('stock_movements')->where('id', $first->id)->value('active_out_key'))->toBeNull();

    // ...dan keluar aktif ketiga ditolak lagi.
    expect(fn () => makeMovement($booking, $material, StockMovementType::Keluar))
        ->toThrow(QueryException::class);
});

it('mendukung siklus Selesai -> mundur -> Selesai -> mundur berulang kali (TC-06)', function () {
    $booking = Booking::factory()->create();
    $material = Material::factory()->create();

    foreach (range(1, 4) as $cycle) {
        $out = makeMovement($booking, $material, StockMovementType::Keluar);
        $out->update(['reversed_at' => now()]);
        makeMovement($booking, $material, StockMovementType::Kembali);
    }

    expect(StockMovement::where('type', 'keluar')->count())->toBe(4)
        ->and(StockMovement::where('type', 'kembali')->count())->toBe(4)
        ->and(StockMovement::whereNull('reversed_at')->where('type', 'keluar')->count())->toBe(0);
});

it('mengizinkan banyak baris kembali dan masuk (bukan bagian kunci)', function () {
    $booking = Booking::factory()->create();
    $material = Material::factory()->create();

    makeMovement($booking, $material, StockMovementType::Kembali);
    makeMovement($booking, $material, StockMovementType::Kembali);

    StockMovement::create(['material_id' => $material->id, 'type' => StockMovementType::Masuk, 'qty' => 500]);
    StockMovement::create(['material_id' => $material->id, 'type' => StockMovementType::Masuk, 'qty' => 500]);

    expect(StockMovement::count())->toBe(4);
});

it('mengizinkan keluar untuk bahan berbeda atau pesanan berbeda', function () {
    $bookingA = Booking::factory()->create();
    $bookingB = Booking::factory()->create();
    [$wax, $polish] = Material::factory()->count(2)->create();

    makeMovement($bookingA, $wax, StockMovementType::Keluar);
    makeMovement($bookingA, $polish, StockMovementType::Keluar);
    makeMovement($bookingB, $wax, StockMovementType::Keluar);

    expect(StockMovement::where('type', 'keluar')->count())->toBe(3);
});

it('active_out_key NULL untuk baris keluar tanpa booking_id (mis. koreksi stok)', function () {
    $material = Material::factory()->create();

    StockMovement::create(['material_id' => $material->id, 'type' => StockMovementType::Keluar, 'qty' => 5]);
    StockMovement::create(['material_id' => $material->id, 'type' => StockMovementType::Keluar, 'qty' => 5]);

    expect(StockMovement::count())->toBe(2)
        ->and(DB::table('stock_movements')->whereNotNull('active_out_key')->count())->toBe(0);
});
