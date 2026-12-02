<?php

declare(strict_types=1);

/**
 * Uji Konkurensi T-105 (FR-03.1, NFR-05, TC-01).
 * Menjalankan N permintaan paralel sungguhan (proses PHP terpisah) ke jam dan 1 area kerja yang sama
 * pada basis data `autowrap317_test`, lalu memastikan TEPAT 1 berhasil dan N-1 mendapat SlotTakenException.
 *
 * Cara jalankan:
 *   php scripts/test-booking-concurrency.php [jumlah_proses=8]
 */

use App\Enums\CarSize;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

putenv('APP_ENV=testing');
putenv('DB_CONNECTION=mysql');
putenv('DB_DATABASE=autowrap317_test');
$_ENV['APP_ENV'] = 'testing';
$_ENV['DB_CONNECTION'] = 'mysql';
$_ENV['DB_DATABASE'] = 'autowrap317_test';

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
    fwrite(STDERR, "DITOLAK: DB_DATABASE harus berakhiran _test.\n");
    exit(1);
}

$workers = max(2, min(20, (int) ($argv[1] ?? 8)));
echo "=== Uji Konkurensi Booking T-105 ({$workers} proses paralel, 1 area kerja) ===\n";

Artisan::call('migrate:fresh', ['--force' => true]);

$settings = $app->make(BusinessSettings::class);
$settings->set('open_time', '08:00');
$settings->set('close_time', '21:00');
$settings->set('max_advance_days', '30');
$settings->set('closed_weekdays', '');

WorkArea::query()->create(['name' => 'A1', 'is_active' => true]);
$service = Service::query()->create([
    'name' => 'Poles Body',
    'duration_minutes' => 120,
    'warranty_days' => 30,
    'reminder_interval_days' => 90,
    'is_active' => true,
]);
foreach (CarSize::cases() as $size) {
    ServicePrice::query()->create([
        'service_id' => $service->id,
        'car_size' => $size,
        'price' => '450000.00',
    ]);
}

$targetDate = now('Asia/Jakarta')->addDay()->toDateString();
$targetTime = '10:00';
$workerScript = __DIR__.'/concurrency-worker.php';

$procs = [];
$pipesList = [];

$startedAt = microtime(true);
for ($i = 1; $i <= $workers; $i++) {
    $cmd = [PHP_BINARY, $workerScript, (string) $i, (string) $service->id, $targetDate, $targetTime];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes);
    if (! is_resource($proc)) {
        fwrite(STDERR, "Gagal memulai worker #{$i}\n");
        exit(1);
    }
    fclose($pipes[0]);
    $procs[$i] = $proc;
    $pipesList[$i] = $pipes;
}

$results = [];
foreach ($procs as $i => $proc) {
    $stdout = stream_get_contents($pipesList[$i][1]);
    $stderr = stream_get_contents($pipesList[$i][2]);
    fclose($pipesList[$i][1]);
    fclose($pipesList[$i][2]);
    $exitCode = proc_close($proc);

    $decoded = json_decode(trim((string) $stdout), true);
    $results[$i] = $decoded ?? ['worker' => $i, 'status' => 'ERROR', 'error' => trim($stdout.' '.$stderr), 'exit' => $exitCode];
}
$elapsedMs = round((microtime(true) - $startedAt) * 1000, 1);

$successCount = count(array_filter($results, static fn ($r) => ($r['status'] ?? '') === 'SUCCESS'));
$slotTakenCount = count(array_filter($results, static fn ($r) => ($r['status'] ?? '') === 'SLOT_TAKEN'));
$errorCount = count(array_filter($results, static fn ($r) => ($r['status'] ?? '') === 'ERROR'));
$bookingCount = Booking::query()->count();
$slotCount = BookingSlot::query()->count();

foreach ($results as $r) {
    echo '  Worker #'.$r['worker'].': '.$r['status']
        .(isset($r['booking_code']) ? ' ('.$r['booking_code'].')' : '')
        .(isset($r['nearest_count']) ? ' (saran='.$r['nearest_count'].')' : '')
        .(isset($r['error']) ? ' — '.$r['error'] : '')
        ."\n";
}

echo "\nRingkasan ({$elapsedMs} ms):\n";
echo "  Berhasil   : {$successCount} (harapan: 1)\n";
echo "  SlotTaken  : {$slotTakenCount} (harapan: ".($workers - 1).")\n";
echo "  Error lain : {$errorCount} (harapan: 0)\n";
echo "  DB bookings: {$bookingCount} | DB booking_slots: {$slotCount} (harapan: 1 & 4)\n";

$passed = $successCount === 1
    && $slotTakenCount === ($workers - 1)
    && $errorCount === 0
    && $bookingCount === 1
    && $slotCount === 4;

echo $passed ? "\nHASIL: LULUS (0 jadwal bentrok)\n" : "\nHASIL: GAGAL\n";
exit($passed ? 0 : 1);
