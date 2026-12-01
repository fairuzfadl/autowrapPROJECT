<?php

use App\Enums\BookingSource;
use App\Enums\Role;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkArea;

it('semua pabrik menghasilkan baris yang valid di basis data', function (string $model) {
    $record = $model::factory()->create();

    expect($record->exists)->toBeTrue()
        ->and($model::count())->toBe(1);
})->with([
    User::class,
    Customer::class,
    Vehicle::class,
    Service::class,
    WorkArea::class,
    Booking::class,
    Material::class,
]);

it('pabrik dapat membuat banyak baris unik sekaligus', function () {
    User::factory()->count(5)->create();
    Customer::factory()->count(20)->create();
    Vehicle::factory()->count(20)->create();
    WorkArea::factory()->count(6)->create();
    Service::factory()->count(5)->create();
    Material::factory()->count(5)->create();
    Booking::factory()->count(5)->create();

    expect(User::count())->toBe(5)
        ->and(Vehicle::pluck('plate_number')->unique()->count())->toBe(25)
        ->and(Booking::pluck('booking_code')->unique()->count())->toBe(5)
        ->and(Booking::pluck('tracking_token')->unique()->count())->toBe(5);
});

it('UserFactory: state peran dan nonaktif', function () {
    expect(User::factory()->create()->role)->toBe(Role::Kasir)
        ->and(User::factory()->pemilik()->create()->role)->toBe(Role::Pemilik)
        ->and(User::factory()->teknisi()->create()->role)->toBe(Role::Teknisi)
        ->and(User::factory()->kasir()->create()->role)->toBe(Role::Kasir)
        ->and(User::factory()->inactive()->create()->is_active)->toBeFalse();
});

it('BookingFactory: kode, token, tahap awal, kendaraan milik pelanggan yang sama', function () {
    $booking = Booking::factory()->create()->fresh();

    expect($booking->booking_code)->toMatch('/^BK-\d{6}-[A-Z2-9]{4}$/')
        ->and(strlen($booking->tracking_token))->toBe(32)
        ->and($booking->stage)->toBe(Stage::Menunggu)
        ->and($booking->source)->toBe(BookingSource::Online)
        ->and($booking->vehicle->customer_id)->toBe($booking->customer_id)
        ->and($booking->start_at->addMinutes(60)->equalTo($booking->end_at))->toBeTrue();
});

it('BookingFactory: state stage, walkIn, startingAt', function () {
    $start = jakarta('2026-12-02 13:00');

    $booking = Booking::factory()->stage(Stage::Dikerjakan)->walkIn()->startingAt($start, 120)->create()->fresh();

    expect($booking->stage)->toBe(Stage::Dikerjakan)
        ->and($booking->source)->toBe(BookingSource::Walkin)
        ->and($booking->start_at->format('Y-m-d H:i'))->toBe('2026-12-02 13:00')
        ->and($booking->end_at->format('Y-m-d H:i'))->toBe('2026-12-02 15:00');
});

it('ServiceFactory dan MaterialFactory: state pembantu', function () {
    $coating = Service::factory()->durationMinutes(360)->withWarranty(365, 180)->create();
    $material = Material::factory()->lowStock()->create();

    expect($coating->duration_minutes)->toBe(360)
        ->and($coating->warranty_days)->toBe(365)
        ->and($coating->reminder_interval_days)->toBe(180)
        ->and($material->stock_qty < $material->min_stock)->toBeTrue();
});
