<?php

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\ReminderJob;
use App\Models\Customer;
use App\Models\MessageLog;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->scheduled = fn () => collect(app(Schedule::class)->events())
        ->first(fn ($event) => $event instanceof CallbackEvent && $event->description === 'pengingat-harian');
});

it('ReminderJob menyiapkan draf pesan hanya untuk pelanggan yang menyetujui pengingat (T-309, TC-12)', function () {
    $consenting = Scenario::reminder('2026-12-07');
    $withoutConsent = Scenario::reminder('2026-12-07', Customer::factory()->create(['consent_reminder' => false]));

    ReminderJob::dispatchSync();

    $logs = MessageLog::query()->get();

    expect($logs)->toHaveCount(1)
        ->and($logs->first()->booking_id)->toBe($consenting->booking_id)
        ->and($logs->first()->type)->toBe(MessageType::Pengingat)
        ->and($logs->first()->status)->toBe(MessageStatus::Siap)
        ->and(MessageLog::query()->where('booking_id', $withoutConsent->booking_id)->exists())->toBeFalse();
});

it('ReminderJob tanpa pengingat jatuh tempo tidak melakukan apa pun dan dua kali jalan tidak menggandakan draf', function () {
    ReminderJob::dispatchSync();
    expect(MessageLog::query()->count())->toBe(0);

    Scenario::reminder('2026-12-07');
    ReminderJob::dispatchSync();
    ReminderJob::dispatchSync();

    expect(MessageLog::query()->count())->toBe(1);
});

it('ReminderJob berjalan langsung di penjadwal, bukan lewat antrean (produksi hanya punya cron schedule:run)', function () {
    expect(new ReminderJob)->not->toBeInstanceOf(ShouldQueue::class);
});

it('terjadwal setiap hari pukul 09.00 zona Asia/Jakarta dengan nama pengingat-harian (SDD 3.8)', function () {
    $event = ($this->scheduled)();

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 9 * * *')
        ->and($event->timezone)->toBe('Asia/Jakarta')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('penjadwal menjalankan pengingat tepat pukul 09.00 Jakarta, tidak sebelum atau sesudahnya', function (string $time, bool $due) {
    $this->travelTo(jakarta($time));

    expect(($this->scheduled)()->isDue(app()))->toBe($due);
})->with([
    'tepat 09.00' => ['2026-12-07 09:00:00', true],
    'sebelum 09.00' => ['2026-12-07 08:59:00', false],
    'sesudah 09.00' => ['2026-12-07 09:01:00', false],
    'tengah malam' => ['2026-12-07 00:00:00', false],
]);

it('menjalankan acara terjadwal menyiapkan draf pengingat', function () {
    Scenario::reminder('2026-12-07');

    ($this->scheduled)()->run(app());

    expect(MessageLog::query()->count())->toBe(1);
});
