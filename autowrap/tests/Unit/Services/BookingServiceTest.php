<?php

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\Stage;
use App\Exceptions\SlotTakenException;
use App\Models\BookingSlot;
use App\Models\BookingStageLog;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\WorkArea;
use App\Services\BookingService;
use App\Support\BusinessSettings;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));

    app(BusinessSettings::class)->set('open_time', '08:00');
    app(BusinessSettings::class)->set('close_time', '21:00');
    app(BusinessSettings::class)->set('max_advance_days', '30');
    app(BusinessSettings::class)->set('closed_weekdays', '');
});

function createPricedService(int $durationMinutes = 120, string $price = '450000.00'): Service
{
    $service = Service::factory()->create([
        'name' => 'Poles Body',
        'duration_minutes' => $durationMinutes,
        'is_active' => true,
    ]);

    foreach (CarSize::cases() as $size) {
        ServicePrice::query()->create([
            'service_id' => $service->id,
            'car_size' => $size,
            'price' => $price,
        ]);
    }

    return $service;
}

it('membuat pesanan beserta slot, stage log awal, dan salinan harga (T-104, TC-14)', function () {
    $area = WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = createPricedService(120, '450000.00');

    $booking = app(BookingService::class)->createBooking([
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Budi Santoso',
        'whatsapp' => '081234567890',
        'plate_number' => 'd 1234 abc',
        'consent_data' => true,
        'consent_reminder' => true,
    ], BookingSource::Online);

    expect($booking->booking_code)->toMatch('/^BK-261208-[A-HJ-NP-Z2-9]{4}$/')
        ->and(strlen($booking->tracking_token))->toBe(32)
        ->and($booking->work_area_id)->toBe($area->id)
        ->and($booking->stage)->toBe(Stage::Menunggu)
        ->and($booking->price)->toBe('450000.00')
        ->and($booking->slots)->toHaveCount(4); // 120 menit / 30 menit

    expect(BookingStageLog::query()->where('booking_id', $booking->id)->count())->toBe(1);

    // TC-14: Ubah harga master tidak mengubah harga pesanan lama
    ServicePrice::query()
        ->where('service_id', $service->id)
        ->where('car_size', CarSize::Sedang->value)
        ->update(['price' => '600000.00']);

    expect($booking->fresh()->price)->toBe('450000.00');
});

it('melempar SlotTakenException beserta 3 jam kosong terdekat bila seluruh area penuh (FR-03.1, FR-03.2)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = createPricedService(60, '250000.00');
    $bookingService = app(BookingService::class);

    $payload = [
        'service_id' => $service->id,
        'car_size' => CarSize::Kecil->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Pelanggan Pertama',
        'whatsapp' => '081200000001',
        'plate_number' => 'D 1111 AA',
        'consent_data' => true,
    ];

    $bookingService->createBooking($payload, BookingSource::Online);

    try {
        $bookingService->createBooking([
            ...$payload,
            'name' => 'Pelanggan Kedua',
            'whatsapp' => '081200000002',
            'plate_number' => 'D 2222 BB',
        ], BookingSource::Online);
        $this->fail('Seharusnya melempar SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->requestedTime)->toBe('10:00')
            ->and($e->nearestSlots)->toHaveCount(3)
            ->and(BookingSlot::query()->count())->toBe(2);
    }
});

it('menolak pemesanan online tanpa persetujuan data pribadi (NFR-07)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = createPricedService(60);

    expect(fn () => app(BookingService::class)->createBooking([
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Budi',
        'whatsapp' => '081234567890',
        'plate_number' => 'D 1234 ABC',
        'consent_data' => false,
    ], BookingSource::Online))->toThrow(ValidationException::class);
});

it('menolak pemesanan lebih dari 30 hari ke depan (TC-03) atau melewati jam tutup (TC-02)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = createPricedService(120);
    $bookingService = app(BookingService::class);

    $base = [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'name' => 'Budi',
        'whatsapp' => '081234567890',
        'plate_number' => 'D 1234 ABC',
        'consent_data' => true,
    ];

    // +31 hari
    expect(fn () => $bookingService->createBooking([...$base, 'date' => '2027-01-07', 'time' => '10:00']))
        ->toThrow(ValidationException::class);

    // 19:30 + 120 menit = 21:30 > 21:00
    expect(fn () => $bookingService->createBooking([...$base, 'date' => '2026-12-08', 'time' => '19:30']))
        ->toThrow(ValidationException::class);
});
