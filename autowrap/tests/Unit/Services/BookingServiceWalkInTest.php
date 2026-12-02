<?php

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\SlotTakenException;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Customer;
use App\Models\Holiday;
use App\Models\Service;
use App\Services\BookingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:10:00')); // Senin
    Scenario::businessHours();
    $this->bookings = app(BookingService::class);
    $this->kasir = Scenario::kasir();
});

function walkInPayload(Service $service, array $overrides = []): array
{
    return [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'plate_number' => 'd 1234 abc',
        'whatsapp' => '081234567890',
        ...$overrides,
    ];
}

it('mencatat walk-in di slot 30 menit berikutnya, sumber walkin, dicatat Kasir, tanpa persetujuan data (T-205, FR-04.1)', function () {
    $area = Scenario::area('A1');
    $service = Scenario::service(60, '250000.00');

    $booking = $this->bookings->createWalkIn(walkInPayload($service), $this->kasir);

    expect($booking->start_at->format('Y-m-d H:i'))->toBe('2026-12-07 09:30')
        ->and($booking->end_at->format('Y-m-d H:i'))->toBe('2026-12-07 10:30')
        ->and($booking->source)->toBe(BookingSource::Walkin)
        ->and($booking->created_by)->toBe($this->kasir->id)
        ->and($booking->stage)->toBe(Stage::Menunggu)
        ->and($booking->technician_id)->toBeNull()
        ->and($booking->work_area_id)->toBe($area->id)
        ->and($booking->price)->toBe('250000.00')
        ->and($booking->booking_code)->toMatch('/^BK-261207-[A-HJ-NP-Z2-9]{4}$/')
        ->and($booking->slots)->toHaveCount(2)
        ->and($booking->vehicle->plate_number)->toBe('D 1234 ABC')
        ->and($booking->customer->whatsapp)->toBe('6281234567890')
        ->and($booking->customer->name)->toBe('Pelanggan')
        ->and($booking->customer->consent_data)->toBeFalse();

    expect(Scenario::logs($booking))->toBe([[null, 'menunggu', $this->kasir->id, null]]);
});

it('jam walk-in dibulatkan ke atas ke slot berikutnya dan tepat di batas slot tidak digeser', function () {
    Scenario::area('A1');
    $service = Scenario::service(30);

    $this->travelTo(jakarta('2026-12-07 09:30:00'));
    $onBoundary = $this->bookings->createWalkIn(walkInPayload($service), $this->kasir);

    $this->travelTo(jakarta('2026-12-07 09:30:01'));
    $justAfter = $this->bookings->createWalkIn(
        walkInPayload($service, ['plate_number' => 'D 9999 ZZ', 'whatsapp' => '081200000009']),
        $this->kasir,
    );

    expect($onBoundary->start_at->format('H:i'))->toBe('09:30')
        ->and($justAfter->start_at->format('H:i'))->toBe('10:00');
});

it('pelanggan yang datang sebelum buka dicatat pada jam buka', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);

    $this->travelTo(jakarta('2026-12-07 06:50:00'));
    $booking = $this->bookings->createWalkIn(walkInPayload($service), $this->kasir);

    expect($booking->start_at->format('H:i'))->toBe('08:00');
});

it('nama opsional: pelanggan baru memakai nama bila diisi, pelanggan lama (nomor WhatsApp sama) mempertahankan nama dan persetujuannya', function () {
    Scenario::area('A1');
    Scenario::area('A2');
    $service = Scenario::service(30);

    $named = $this->bookings->createWalkIn(
        walkInPayload($service, ['name' => '  Siti Rahma  ', 'plate_number' => 'B 1 AA', 'whatsapp' => '081211110000']),
        $this->kasir,
    );

    $existing = Customer::factory()->create(['name' => 'Budi', 'whatsapp' => '6281234567890', 'consent_data' => true]);
    $repeat = $this->bookings->createWalkIn(walkInPayload($service, ['name' => 'Nama Lain']), $this->kasir);

    expect($named->customer->name)->toBe('Siti Rahma')
        ->and($repeat->customer_id)->toBe($existing->id)
        ->and($repeat->customer->fresh()->name)->toBe('Budi')
        ->and($repeat->customer->fresh()->consent_data)->toBeTrue();
});

it('persetujuan data hanya diteruskan bila dikirim Kasir', function () {
    Scenario::area('A1');
    $service = Scenario::service(30);

    $booking = $this->bookings->createWalkIn(
        walkInPayload($service, ['consent_data' => true, 'consent_reminder' => true]),
        $this->kasir,
    );

    expect($booking->customer->consent_data)->toBeTrue()
        ->and($booking->customer->consent_reminder)->toBeTrue();
});

it('TC-15: walk-in saat slot berikutnya penuh melempar SlotTakenException dengan 3 jam kosong terdekat hari ini', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    Scenario::booking($service, '2026-12-07 09:30'); // menempati 09:30-10:30

    try {
        $this->bookings->createWalkIn(
            walkInPayload($service, ['plate_number' => 'D 5555 XX', 'whatsapp' => '081255550000']),
            $this->kasir,
        );
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->requestedTime)->toBe('09:30')
            ->and(array_column($e->nearestSlots, 'time'))->toBe(['10:30', '11:00', '11:30'])
            ->and($e->getMessage())->toContain('penuh pada jam 09.30')
            ->and($e->getMessage())->toContain('jam kosong terdekat');
    }

    expect(Booking::query()->count())->toBe(1)
        ->and(BookingSlot::query()->count())->toBe(2);
});

it('saran jam dari SlotTakenException bisa langsung dipilih Kasir lewat time', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    Scenario::booking($service, '2026-12-07 09:30');

    $payload = walkInPayload($service, ['plate_number' => 'D 5555 XX', 'whatsapp' => '081255550000']);

    try {
        $this->bookings->createWalkIn($payload, $this->kasir);
    } catch (SlotTakenException $e) {
        $suggestion = $e->nearestSlots[0]['time'];
    }

    $booking = $this->bookings->createWalkIn([...$payload, 'time' => $suggestion], $this->kasir);

    expect($booking->start_at->format('H:i'))->toBe('10:30')
        ->and($booking->source)->toBe(BookingSource::Walkin);
});

it('area kerja kedua dipakai bila area pertama sudah terisi pada jam yang sama (first-fit)', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    $service = Scenario::service(60);

    $first = $this->bookings->createWalkIn(walkInPayload($service), $this->kasir);
    $second = $this->bookings->createWalkIn(
        walkInPayload($service, ['plate_number' => 'D 2 BB', 'whatsapp' => '081200000002']),
        $this->kasir,
    );

    expect($first->work_area_id)->toBe($a1->id)
        ->and($second->work_area_id)->toBe($a2->id)
        ->and($second->start_at->format('H:i'))->toBe('09:30');
});

it('jam pilihan Kasir divalidasi: format, kelipatan 30 menit, dan tidak sebelum slot berikutnya', function (string $time, string $messagePart) {
    Scenario::area('A1');
    $service = Scenario::service(60);

    try {
        $this->bookings->createWalkIn(walkInPayload($service, ['time' => $time]), $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['time'][0])->toContain($messagePart);
    }

    expect(Booking::query()->count())->toBe(0);
})->with([
    'format salah' => ['25:00', 'Format jam tidak valid'],
    'bukan jam' => ['sore', 'Format jam tidak valid'],
    'bukan kelipatan 30' => ['10:15', 'kelipatan 30 menit'],
    'sebelum slot berikutnya' => ['09:00', 'paling awal 09.30'],
]);

it('walk-in yang melewati jam tutup melempar SlotTakenException tanpa saran bila hari ini sudah tidak ada jam', function () {
    Scenario::area('A1');
    $service = Scenario::service(120);

    $this->travelTo(jakarta('2026-12-07 19:40:00')); // slot berikutnya 20:00, selesai 22:00 > 21:00

    try {
        $this->bookings->createWalkIn(walkInPayload($service), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect($e->nearestSlots)->toBe([])
            ->and($e->getMessage())->toBe('Tidak ada jam kosong lagi hari ini untuk layanan ini.');
    }

    expect(Booking::query()->count())->toBe(0);
});

it('jam pilihan yang melewati jam tutup menawarkan 3 jam kosong terdekat hari ini', function () {
    Scenario::area('A1');
    $service = Scenario::service(120);

    try {
        $this->bookings->createWalkIn(walkInPayload($service, ['time' => '20:00']), $this->kasir);
        $this->fail('Seharusnya SlotTakenException.');
    } catch (SlotTakenException $e) {
        expect(array_column($e->nearestSlots, 'time'))->toBe(['19:00', '18:30', '18:00'])
            ->and($e->requestedTime)->toBe('20:00');
    }
});

it('walk-in ditolak saat bengkel tutup hari ini', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    Holiday::query()->create(['date' => '2026-12-07', 'note' => 'Libur bengkel']);

    expect(fn () => $this->bookings->createWalkIn(walkInPayload($service), $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'tutup hari ini');
});

it('hanya Kasir yang boleh mencatat walk-in', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);

    foreach ([Scenario::teknisi(), Scenario::pemilik()] as $actor) {
        expect(fn () => $this->bookings->createWalkIn(walkInPayload($service), $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Kasir');
    }

    expect(Booking::query()->count())->toBe(0);
});

it('isian walk-in yang salah memberi ValidationException berbahasa Indonesia, bukan galat sistem', function (array $override, string $key) {
    Scenario::area('A1');
    $service = Scenario::service(60);

    try {
        $this->bookings->createWalkIn(walkInPayload($service, $override), $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($key);
    }

    expect(Booking::query()->count())->toBe(0);
})->with([
    'whatsapp kosong' => [['whatsapp' => ''], 'whatsapp'],
    'whatsapp salah awalan' => [['whatsapp' => '12345678901'], 'whatsapp'],
    'plat kosong' => [['plate_number' => '   '], 'plate_number'],
    'plat terlalu panjang' => [['plate_number' => 'D 1234 ABCDEFGHI'], 'plate_number'],
    'nama terlalu panjang' => [['name' => str_repeat('a', 101)], 'name'],
    'layanan tidak ada' => [['service_id' => 999999], 'service_id'],
    'ukuran tidak valid' => [['car_size' => 'raksasa'], 'car_size'],
]);

it('walk-in mengikuti layanan tanpa harga untuk ukuran terpilih sebagai ValidationException', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $service->prices()->where('car_size', CarSize::Besar->value)->delete();

    expect(fn () => $this->bookings->createWalkIn(walkInPayload($service, ['car_size' => 'besar']), $this->kasir))
        ->toThrow(ValidationException::class);
});
