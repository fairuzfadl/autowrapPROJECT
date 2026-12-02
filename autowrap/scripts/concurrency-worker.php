<?php

declare(strict_types=1);

/**
 * Worker untuk uji konkurensi T-105 (dipanggil paralel oleh scripts/test-booking-concurrency.php).
 * Menjalankan BookingService::createBooking terhadap basis data `autowrap317_test`.
 */

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Exceptions\SlotTakenException;
use App\Services\BookingService;
use Illuminate\Contracts\Console\Kernel;

// Paksa basis data tes agar tidak pernah menyentuh basis data dev.
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=mysql');
putenv('DB_DATABASE=autowrap317_test');
$_ENV['APP_ENV'] = 'testing';
$_ENV['DB_CONNECTION'] = 'mysql';
$_ENV['DB_DATABASE'] = 'autowrap317_test';

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$workerId = (int) ($argv[1] ?? 1);
$serviceId = (int) ($argv[2] ?? 1);
$date = (string) ($argv[3] ?? now('Asia/Jakarta')->addDay()->toDateString());
$time = (string) ($argv[4] ?? '10:00');

try {
    $booking = $app->make(BookingService::class)->createBooking([
        'service_id' => $serviceId,
        'car_size' => CarSize::Sedang->value,
        'date' => $date,
        'time' => $time,
        'name' => 'Pelanggan Paralel '.$workerId,
        'whatsapp' => sprintf('08120000%04d', $workerId),
        'plate_number' => sprintf('D %04d XX', $workerId),
        'consent_data' => true,
        'consent_reminder' => false,
    ], BookingSource::Online);

    echo json_encode([
        'worker' => $workerId,
        'status' => 'SUCCESS',
        'booking_code' => $booking->booking_code,
        'work_area_id' => $booking->work_area_id,
    ]).PHP_EOL;
} catch (SlotTakenException $e) {
    echo json_encode([
        'worker' => $workerId,
        'status' => 'SLOT_TAKEN',
        'nearest_count' => count($e->nearestSlots),
    ]).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode([
        'worker' => $workerId,
        'status' => 'ERROR',
        'error' => get_class($e).': '.$e->getMessage(),
    ]).PHP_EOL;
    exit(1);
}
