<?php

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Enums\Stage;
use App\Jobs\SendFinishedWhatsAppJob;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkArea;
use App\Services\QueueService;
use App\Services\ReminderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-09 10:00:00'));

    config([
        'whatsapp.mode' => 'api',
        'whatsapp.cloud_api.base_url' => 'https://graph.facebook.com/v21.0',
        'whatsapp.cloud_api.phone_number_id' => '998877',
        'whatsapp.cloud_api.access_token' => 'test-token',
    ]);
});

function makeQcBooking(): array
{
    $kasir = User::factory()->create(['role' => Role::Kasir, 'is_active' => true]);
    $area = WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create(['name' => 'Poles Body', 'duration_minutes' => 120, 'warranty_days' => 30, 'reminder_interval_days' => 90]);
    $customer = Customer::factory()->create(['name' => 'Budi Santoso', 'whatsapp' => '6281234567890', 'consent_reminder' => true]);
    $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate_number' => 'D 1234 ABC']);
    $booking = Booking::factory()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'service_id' => $service->id,
        'work_area_id' => $area->id,
        'stage' => Stage::Qc,
        'start_at' => jakarta('2026-12-09 09:00'),
        'end_at' => jakarta('2026-12-09 11:00'),
    ]);

    return compact('kasir', 'booking', 'customer');
}

it('memasukkan SendFinishedWhatsAppJob ke antrean saat tahap menjadi Selesai pada WA_MODE=api (T-504)', function () {
    Queue::fake();
    ['kasir' => $kasir, 'booking' => $booking] = makeQcBooking();

    app(QueueService::class)->advanceStage($booking, $kasir);

    Queue::assertPushed(SendFinishedWhatsAppJob::class, fn (SendFinishedWhatsAppJob $job): bool => $job->bookingId === $booking->id);
});

it('mengirim WhatsApp otomatis tanpa pesan ganda dan mengganti tombol manual di S6 dengan status otomatis (FR-09.2, T-504)', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/998877/messages' => Http::response([
            'messages' => [['id' => 'wamid.AUTO1']],
        ], 200),
    ]);

    ['kasir' => $kasir, 'booking' => $booking] = makeQcBooking();

    // Queue driver di phpunit.xml = sync, jadi job langsung berjalan saat Selesai.
    app(QueueService::class)->advanceStage($booking, $kasir);

    expect(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(1);
    $log = MessageLog::query()->where('booking_id', $booking->id)->firstOrFail();
    expect($log->channel)->toBe(MessageChannel::Api)
        ->and($log->status)->toBe(MessageStatus::Terkirim)
        ->and($log->type)->toBe(MessageType::Selesai);

    // Jalankan job lagi (simulasi retry/event ganda): TIDAK boleh mengirim pesan kedua.
    SendFinishedWhatsAppJob::dispatchSync($booking->id);
    expect(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(1);
    Http::assertSentCount(1);

    // S6 menampilkan "WhatsApp terkirim otomatis 10.00" dan TIDAK menampilkan tombol "Kirim WhatsApp" manual.
    $this->actingAs($kasir)
        ->get(route('kasir.antrean'))
        ->assertOk()
        ->assertSee('WhatsApp terkirim otomatis 10.00')
        ->assertDontSee('Kirim WhatsApp');
});

it('menampilkan status Gagal kirim dan tombol Coba lagi di S6 bila Cloud API gagal, lalu berhasil saat dicoba ulang (T-504)', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/998877/messages' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limited']], 429)
            ->push(['messages' => [['id' => 'wamid.RETRY1']]], 200),
    ]);

    ['kasir' => $kasir, 'booking' => $booking] = makeQcBooking();

    app(QueueService::class)->advanceStage($booking, $kasir);

    $this->actingAs($kasir)
        ->get(route('kasir.antrean'))
        ->assertOk()
        ->assertSee('Gagal kirim')
        ->assertSee('Coba lagi');

    // Kasir menekan "Coba lagi" -> mengirim ulang lewat API, tidak membuka wa.me
    $this->actingAs($kasir)
        ->post(route('bookings.whatsapp', $booking))
        ->assertRedirect(route('kasir.antrean').'#baris-'.$booking->id)
        ->assertSessionHas('ok');

    $latest = MessageLog::query()->where('booking_id', $booking->id)->orderByDesc('id')->firstOrFail();
    expect($latest->status)->toBe(MessageStatus::Terkirim)
        ->and($latest->channel)->toBe(MessageChannel::Api);
});

it('menandai pengingat otomatis Terkirim saat ReminderService berjalan pada WA_MODE=api (T-504)', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/998877/messages' => Http::response([
            'messages' => [['id' => 'wamid.REM1']],
        ], 200),
    ]);

    ['booking' => $booking] = makeQcBooking();
    $reminder = Reminder::query()->create([
        'booking_id' => $booking->id,
        'due_date' => '2026-12-09',
        'status' => ReminderStatus::Menunggu,
    ]);

    $count = app(ReminderService::class)->prepareDueReminders(jakarta('2026-12-09 09:00'));

    expect($count)->toBe(1)
        ->and($reminder->fresh()->status)->toBe(ReminderStatus::Terkirim)
        ->and($reminder->fresh()->sent_at)->not->toBeNull();
});
