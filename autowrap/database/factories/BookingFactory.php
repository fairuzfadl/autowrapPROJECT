<?php

namespace Database\Factories;

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\Stage;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Vehicle;
use App\Models\WorkArea;
use App\Support\BookingCodeGenerator;
use App\Support\TokenGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pabrik pesanan MENTAH: hanya mengisi baris `bookings`. Tidak membuat `booking_slots`;
 * kapasitas dikelola BookingService (T-104). Untuk tes slot, buat BookingSlot secara eksplisit.
 *
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Booking>
 */
class BookingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = CarbonImmutable::instance(now())->addDay()->setTime(10, 0);

        return [
            'booking_code' => fn () => BookingCodeGenerator::next($start),
            'tracking_token' => fn () => TokenGenerator::make32(),
            'customer_id' => Customer::factory(),
            // Kendaraan milik pelanggan yang sama dengan pesanan.
            'vehicle_id' => fn (array $attributes) => Vehicle::factory()
                ->create(['customer_id' => $attributes['customer_id']])
                ->id,
            'service_id' => Service::factory(),
            'work_area_id' => WorkArea::factory(),
            'technician_id' => null,
            'car_size' => CarSize::Sedang,
            'source' => BookingSource::Online,
            'price' => 100000,
            'start_at' => $start,
            'end_at' => fn (array $attributes) => CarbonImmutable::instance($attributes['start_at'])->addMinutes(60),
            'stage' => Stage::Menunggu,
            'cancel_reason' => null,
            'created_by' => null,
        ];
    }

    public function stage(Stage $stage): static
    {
        return $this->state(fn (array $attributes) => ['stage' => $stage]);
    }

    public function walkIn(): static
    {
        return $this->state(fn (array $attributes) => ['source' => BookingSource::Walkin]);
    }

    public function startingAt(CarbonImmutable $start, int $durationMinutes = 60): static
    {
        return $this->state(fn (array $attributes) => [
            'start_at' => $start,
            'end_at' => $start->addMinutes($durationMinutes),
        ]);
    }
}
