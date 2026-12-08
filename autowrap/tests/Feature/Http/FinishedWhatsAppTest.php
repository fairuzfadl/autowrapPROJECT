<?php

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\MessageLog;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S6 "Kirim WhatsApp" pada baris Selesai (T-306, FR-09.1, UC-05)
|--------------------------------------------------------------------------
|
| Tombol adalah formulir POST yang dibuka di tab baru: server mencatat pesan Terkirim lalu mengalihkan ke wa.me dengan
| draf terisi. Tanpa JS tetap jalan; polling 10 detik menampilkan "Terkirim" pada baris di papan.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
    $this->area = Scenario::area('A1');
    $this->service = Scenario::service(60);
});

/** Pesanan di papan hari ini pada tahap tertentu, dengan plat yang bisa dicari di HTML. */
function waBooking(Stage $stage = Stage::Selesai, string $plate = 'D 3333 CC', string $start = '2026-12-07 08:00'): Booking
{
    return HttpScenario::booking($start, $stage, plate: $plate, attributes: [
        'service_id' => test()->service->id,
        'work_area_id' => test()->area->id,
    ]);
}

it('menampilkan Kirim WhatsApp sebagai formulir POST ke tab baru hanya pada baris Selesai', function () {
    $selesai = waBooking(Stage::Selesai, 'D 3333 CC');
    waBooking(Stage::Menunggu, 'D 1111 AA', '2026-12-07 09:00');

    $html = $this->get('/kasir/antrean')->assertOk()->getContent();

    expect($html)
        ->toContain('action="'.route('bookings.whatsapp', $selesai).'"')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('Kirim WhatsApp')
        ->toContain('membuka WhatsApp di tab baru')
        ->and(substr_count($html, 'bookings/'.$selesai->id.'/whatsapp'))->toBe(2); // tabel (lg) dan daftar (ponsel)
});

it('mencatat pesan Terkirim lalu mengalihkan ke wa.me dengan draf yang memuat plat', function () {
    $booking = waBooking();

    $response = $this->post(route('bookings.whatsapp', $booking, false));

    $location = (string) $response->headers->get('Location');
    expect($response->getStatusCode())->toBe(302)
        ->and($location)->toStartWith('https://wa.me/'.$booking->customer->whatsapp.'?text=')
        ->and(rawurldecode($location))->toContain('D 3333 CC');

    $log = MessageLog::query()->where('booking_id', $booking->id)->sole();
    expect($log->type)->toBe(MessageType::Selesai)
        ->and($log->status)->toBe(MessageStatus::Terkirim)
        ->and($log->sent_at)->not->toBeNull();
});

it('papan menampilkan jam terkirim dan Kirim ulang; kirim ulang tercatat sebagai pengiriman baru', function () {
    $booking = waBooking();
    $this->post(route('bookings.whatsapp', $booking, false));

    $this->get('/kasir/antrean')
        ->assertSee('Terkirim 08.30')
        ->assertSee('Kirim ulang');

    $this->travelTo(jakarta('2026-12-07 09:15'));
    $again = $this->post(route('bookings.whatsapp', $booking, false));

    expect((string) $again->headers->get('Location'))->toStartWith('https://wa.me/')
        ->and(MessageLog::query()->where('booking_id', $booking->id)->where('status', MessageStatus::Terkirim->value)->count())->toBe(2);

    $this->get('/kasir/antrean')->assertSee('Terkirim 09.15');
});

it('menolak pesanan yang belum Selesai: kembali ke papan dengan pesan, tanpa catatan pesan', function () {
    $booking = waBooking(Stage::Dikerjakan);

    $this->post(route('bookings.whatsapp', $booking, false))
        ->assertRedirect(route('kasir.antrean', [], false).'#baris-'.$booking->id)
        ->assertSessionHas('error', 'Pesan selesai hanya dapat dikirim untuk pesanan berstatus Selesai.');

    expect(MessageLog::query()->count())->toBe(0);
});

it('pelanggan yang tidak dapat dihubungi tidak ditandai terkirim; barisnya menulis alasan, bukan tombol', function () {
    $booking = waBooking();
    $booking->customer->update(['whatsapp' => '12345']); // bukan nomor internasional yang valid

    $this->post(route('bookings.whatsapp', $booking, false))
        ->assertRedirect(route('kasir.antrean', [], false).'#baris-'.$booking->id)
        ->assertSessionHas('error');

    expect(MessageLog::query()->where('status', MessageStatus::Terkirim->value)->count())->toBe(0);

    $this->get('/kasir/antrean')
        ->assertSee('Tidak bisa dikirim: nomor WhatsApp tidak valid atau data pelanggan sudah dihapus.')
        ->assertDontSee(route('bookings.whatsapp', $booking), false);
});

it('pesan galat tampil di papan pada tab baru, tempat formulir dikirim', function () {
    $booking = waBooking(Stage::Menunggu);

    $this->post(route('bookings.whatsapp', $booking, false));

    $this->get('/kasir/antrean')->assertSee('Pesan selesai hanya dapat dikirim untuk pesanan berstatus Selesai.');
});

it('polling mengikutkan keadaan terkirim: hash berubah dan pecahan HTML memuat Terkirim', function () {
    $booking = waBooking();
    $before = $this->getJson('/kasir/antrean/data');

    $this->post(route('bookings.whatsapp', $booking, false));
    $after = $this->getJson('/kasir/antrean/data');

    expect($before->json('hash'))->not->toBe($after->json('hash'))
        ->and($before->json('html'))->not->toContain('Terkirim 08.30')
        ->and($after->json('html'))->toContain('Terkirim 08.30');
});

it('tombol tidak mengaktifkan loadingText supaya penanda formulir tidak menghentikan polling papan', function () {
    waBooking();

    $html = $this->get('/kasir/antrean')->getContent();

    preg_match_all('/<form[^>]*bookings\/\d+\/whatsapp[^>]*>.*?<\/form>/s', $html, $forms);

    expect($forms[0])->not->toBeEmpty();
    foreach ($forms[0] as $form) {
        expect($form)->not->toContain('data-loading-text');
    }
});

it('jumlah query papan tidak bertambah dengan banyaknya baris Selesai (satu query message_logs)', function () {
    $measure = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get('/kasir/antrean')->assertOk();
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();

        return [$queries->count(), $queries->filter(fn (array $q): bool => str_contains($q['query'], 'message_logs'))->count()];
    };

    waBooking(Stage::Selesai, 'D 1000 AA', '2026-12-07 08:00');
    $this->get('/kasir/antrean')->assertOk(); // pemanasan: pengaturan bengkel dimuat sekali per proses
    [$one, $logQueriesOne] = $measure();

    foreach (['D 2000 BB' => '09:00', 'D 3000 CC' => '10:00', 'D 4000 DD' => '11:00', 'D 5000 EE' => '12:00'] as $plate => $time) {
        $booking = waBooking(Stage::Selesai, $plate, '2026-12-07 '.$time);
        $this->post(route('bookings.whatsapp', $booking, false)); // sebagian sudah Terkirim: tetap satu query
    }
    [$five, $logQueriesFive] = $measure();

    expect($logQueriesOne)->toBe(1)
        ->and($logQueriesFive)->toBe(1)
        ->and($five)->toBe($one);
});
