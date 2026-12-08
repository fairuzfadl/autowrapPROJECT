<?php

use App\Enums\Stage;
use App\Events\BookingFinished;
use App\Events\BookingMarkedSelesai;
use App\Events\BookingRevertedFromSelesai;
use App\Listeners\CreateWarrantyOnSelesai;
use App\Listeners\DeductStockOnSelesai;
use App\Listeners\PrepareFinishedMessage;
use App\Listeners\RemoveWarrantyOnRevert;
use App\Listeners\RestoreStockOnRevert;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\Warranty;
use App\Services\NotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->kasir = Scenario::kasir();
    $this->selesai = fn () => Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90), Stage::Selesai);
});

/**
 * Pendengar tiap event menurut `php artisan event:list --json`, mis. ["App\Listeners\X@handle"].
 *
 * @return list<string>
 */
function listenersOf(string $event): array
{
    Artisan::call('event:list', ['--json' => true]);

    $events = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    foreach ($events as $row) {
        if ($row['event'] === $event) {
            return $row['listeners'];
        }
    }

    return [];
}

it('setiap pendengar terdaftar TEPAT SATU kali (ditemukan otomatis, tanpa Event::listen ganda)', function () {
    // Urutan antarpendengar tidak dijamin; yang dijamin: masing-masing tepat satu kali (duplikat ikut dihitung).
    expect(listenersOf(BookingMarkedSelesai::class))->toEqualCanonicalizing([
        CreateWarrantyOnSelesai::class.'@handle',
        DeductStockOnSelesai::class.'@handle',
    ])
        ->and(listenersOf(BookingRevertedFromSelesai::class))->toEqualCanonicalizing([
            RemoveWarrantyOnRevert::class.'@handle',
            RestoreStockOnRevert::class.'@handle',
        ])
        ->and(listenersOf(BookingFinished::class))->toBe([PrepareFinishedMessage::class.'@handle']);
});

it('pendengar garansi dan stok sinkron di dalam transaksi: bukan ShouldQueue dan bukan setelah commit', function (string $listener) {
    $instance = app($listener);

    expect($instance)->not->toBeInstanceOf(ShouldQueue::class)
        ->and($instance)->not->toBeInstanceOf(ShouldHandleEventsAfterCommit::class);
})->with([
    CreateWarrantyOnSelesai::class,
    RemoveWarrantyOnRevert::class,
    DeductStockOnSelesai::class,
    RestoreStockOnRevert::class,
]);

it('event BookingMarkedSelesai membuat garansi dan pengingat lewat pendengar', function () {
    $booking = ($this->selesai)();

    BookingMarkedSelesai::dispatch($booking, $this->kasir);

    expect(Warranty::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(Reminder::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('event yang terkirim dua kali tetap menghasilkan satu garansi (idempoten)', function () {
    $booking = ($this->selesai)();

    BookingMarkedSelesai::dispatch($booking, $this->kasir);
    BookingMarkedSelesai::dispatch($booking, $this->kasir);

    expect(Warranty::query()->count())->toBe(1)
        ->and(Reminder::query()->count())->toBe(1);
});

it('event BookingRevertedFromSelesai mencabut garansi dan pengingat lewat pendengar', function () {
    $booking = ($this->selesai)();
    BookingMarkedSelesai::dispatch($booking, $this->kasir);

    BookingRevertedFromSelesai::dispatch($booking, $this->kasir, 'Ada goresan, perlu dipoles ulang');

    expect(Warranty::query()->count())->toBe(0)
        ->and(Reminder::query()->count())->toBe(0);
});

it('event BookingFinished menyiapkan draf pesan "selesai" lewat pendengar', function () {
    $booking = ($this->selesai)();

    BookingFinished::dispatch($booking, $this->kasir);

    expect(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('kegagalan menyiapkan pesan tidak menggagalkan penanda Selesai: galat dicatat di log', function () {
    Log::spy();
    $booking = ($this->selesai)();

    $this->mock(NotificationService::class)
        ->shouldReceive('notifyFinished')
        ->once()
        ->andThrow(new RuntimeException('WhatsApp rusak'));

    app(PrepareFinishedMessage::class)->handle(new BookingFinished($booking, $this->kasir));

    Log::shouldHaveReceived('error')->once()->with('notification.finished_failed', Mockery::on(
        fn (array $context) => $context['booking_id'] === $booking->id && $context['exception'] === RuntimeException::class,
    ));
});
