<?php

use App\Contracts\WhatsAppGateway;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\Vehicle;
use App\Services\NotificationService;
use App\Services\WhatsApp\ManualWhatsApp;
use App\Services\WhatsApp\WhatsAppDelivery;
use App\Services\WhatsApp\WhatsAppMessage;
use App\Support\BusinessSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    app(BusinessSettings::class)->set('business_name', '317 Autowrap');

    $this->kasir = Scenario::kasir();
    $this->customer = Customer::factory()->create(['name' => 'Budi Santoso', 'whatsapp' => '6281234567890']);
    $this->vehicle = Vehicle::factory()->create(['customer_id' => $this->customer->id, 'plate_number' => 'D 1234 ABC']);
    $this->notifications = fn () => app(NotificationService::class);

    // Pesanan Selesai milik pelanggan di atas.
    $this->selesai = fn (array $attributes = []) => Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: 'Coating Ceramic'), Stage::Selesai, [
        'customer_id' => $this->customer->id,
        'vehicle_id' => $this->vehicle->id,
        ...$attributes,
    ]);
});

// Tautan wa.me dan templat -----------------------------------------------------------------------

it('buildWaLink menyusun tautan wa.me dari nomor pelanggan dan templat "selesai" (T-305, FR-09.1)', function () {
    $link = ($this->notifications)()->buildWaLink($this->customer, 'selesai', [
        'plate' => 'D 1234 ABC',
        'link' => 'https://contoh.test/status/AbC_123',
    ]);

    $text = 'Halo Budi, mobil D 1234 ABC sudah selesai dan siap diambil. Lihat foto hasil: https://contoh.test/status/AbC_123 - 317 Autowrap';

    expect($link)->toBe('https://wa.me/6281234567890?text='.rawurlencode($text))
        ->and($link)->not->toContain('+')
        ->and($link)->toContain('Halo%20Budi');
});

it('buildWaLink menyusun templat "pengingat" dan "nota"', function () {
    $notifications = ($this->notifications)();

    $reminder = $notifications->buildWaLink($this->customer, MessageType::Pengingat, [
        'plate' => 'D 1234 ABC',
        'service' => 'Coating Ceramic',
        'interval' => '3 bulan',
        'link' => 'https://contoh.test/booking',
    ]);
    $invoice = $notifications->buildWaLink($this->customer, 'nota', [
        'plate' => 'D 1234 ABC',
        'number' => 'INV-261207-7K3P',
        'link' => 'https://contoh.test/nota/xyz',
    ]);

    expect(urldecode(parse_url($reminder, PHP_URL_QUERY)))->toBe('text=Halo Budi, sudah 3 bulan sejak Coating Ceramic terakhir untuk D 1234 ABC. Pesan jadwal perawatan: https://contoh.test/booking - 317 Autowrap')
        ->and(urldecode(parse_url($invoice, PHP_URL_QUERY)))->toBe('text=Halo Budi, berikut nota INV-261207-7K3P untuk D 1234 ABC: https://contoh.test/nota/xyz - 317 Autowrap');
});

it('sapaan memakai nama depan; nama kosong menjadi "Pelanggan"', function () {
    $notifications = ($this->notifications)();
    $vars = ['plate' => 'D 1', 'link' => 'https://contoh.test'];

    $this->customer->update(['name' => 'Siti Nurhaliza Putri']);
    $named = $notifications->compose($this->customer, 'selesai', $vars)->text;
    $this->customer->update(['name' => '   ']);
    $blank = $notifications->compose($this->customer, 'selesai', $vars)->text;

    expect($named)->toStartWith('Halo Siti, ')
        ->and($blank)->toStartWith('Halo Pelanggan, ');
});

it('nama usaha dalam pesan mengikuti pengaturan usaha', function () {
    app(BusinessSettings::class)->set('business_name', 'Bengkel Contoh');

    $text = ($this->notifications)()->compose($this->customer, 'selesai', ['plate' => 'D 1', 'link' => 'https://x.test'])->text;

    expect($text)->toEndWith('- Bengkel Contoh');
});

it('teks pesan tetap berbahasa Indonesia walau bahasa aplikasi diganti', function () {
    app()->setLocale('en');

    $text = ($this->notifications)()->compose($this->customer, 'selesai', ['plate' => 'D 1', 'link' => 'https://x.test'])->text;

    expect($text)->toContain('sudah selesai dan siap diambil');
});

it('compose mengembalikan pesan lengkap untuk gateway: tujuan, templat, isian, dan teks', function () {
    $message = ($this->notifications)()->compose($this->customer, MessageType::Selesai, ['plate' => 'D 1234 ABC', 'link' => 'https://x.test']);

    expect($message)->toBeInstanceOf(WhatsAppMessage::class)
        ->and($message->to)->toBe('6281234567890')
        ->and($message->template)->toBe('selesai')
        ->and($message->vars)->toMatchArray(['plate' => 'D 1234 ABC', 'link' => 'https://x.test', 'name' => 'Budi', 'business' => '317 Autowrap']);
});

it('menolak templat yang tidak dikenal dan isian wajib yang kurang dengan InvalidArgumentException', function () {
    $notifications = ($this->notifications)();

    expect(fn () => $notifications->buildWaLink($this->customer, 'promo', []))
        ->toThrow(InvalidArgumentException::class, 'Templat WhatsApp tidak dikenal')
        ->and(fn () => $notifications->buildWaLink($this->customer, 'selesai', ['plate' => 'D 1']))
        ->toThrow(InvalidArgumentException::class, 'link');
});

it('menolak pelanggan yang sudah dianonimkan atau bernomor tidak valid dengan BookingRuleViolation', function (string $whatsapp, ?string $deletedAt) {
    $this->customer->forceFill(['whatsapp' => $whatsapp, 'deleted_at' => $deletedAt])->save();

    expect(fn () => ($this->notifications)()->buildWaLink($this->customer, 'selesai', ['plate' => 'D 1', 'link' => 'https://x.test']))
        ->toThrow(BookingRuleViolation::class);
})->with([
    'dianonimkan' => ['x1', '2026-12-01 10:00:00'],
    'dianonimkan walau nomor tampak valid' => ['6281234567890', '2026-12-01 10:00:00'],
    'nomor tidak valid' => ['08123', null],
    'nomor berawalan 0' => ['081234567890', null],
]);

it('tautan pesanan selesai memuat plat dan tautan status pelanggan', function () {
    $booking = ($this->selesai)();
    $notifications = ($this->notifications)();

    $text = urldecode(parse_url($notifications->finishedWaLink($booking), PHP_URL_QUERY));

    expect($notifications->trackingUrl($booking))->toBe(url('/status/'.$booking->tracking_token))
        ->and($text)->toContain('D 1234 ABC')
        ->and($text)->toContain($notifications->trackingUrl($booking))
        ->and($notifications->finishedWaLink($booking))->toStartWith('https://wa.me/6281234567890?text=');
});

it('tautan nota memuat nomor nota dan tautan publik /nota/{token}', function () {
    $invoice = Scenario::invoice(($this->selesai)(), $this->kasir);
    $notifications = ($this->notifications)();

    $text = urldecode(parse_url($notifications->invoiceWaLink($invoice), PHP_URL_QUERY));

    expect($notifications->invoiceUrl($invoice))->toBe(url('/nota/'.$invoice->public_token))
        ->and($text)->toContain($invoice->invoice_number)
        ->and($text)->toContain($notifications->invoiceUrl($invoice))
        ->and($text)->toContain('D 1234 ABC');
});

it('tautan pengingat memuat plat, nama layanan, lama sejak layanan, dan halaman pemesanan', function (?int $interval, string $label) {
    $service = Scenario::warrantyService(30, $interval, name: 'Coating Ceramic');
    $booking = Scenario::pricedBooking(350000, $service, Stage::Diambil, ['customer_id' => $this->customer->id, 'vehicle_id' => $this->vehicle->id]);
    $reminder = Reminder::query()->create(['booking_id' => $booking->id, 'due_date' => '2027-03-07']);

    $text = urldecode(parse_url(($this->notifications)()->reminderWaLink($reminder), PHP_URL_QUERY));

    expect($text)->toContain("sudah {$label} sejak {$service->name} terakhir untuk D 1234 ABC")
        ->and($text)->toContain(url('/booking'));
})->with([
    '1 tahun' => [365, '1 tahun'],
    '2 tahun' => [730, '2 tahun'],
    '6 bulan' => [180, '6 bulan'],
    '3 bulan' => [90, '3 bulan'],
    '1 bulan' => [30, '1 bulan'],
    '2 minggu' => [14, '2 minggu'],
    '1 minggu' => [7, '1 minggu'],
    '45 hari' => [45, '45 hari'],
    '10 hari' => [10, '10 hari'],
]);

it('tautan pengingat tanpa interval pada layanan memperkirakan dari jarak tanggal jatuh tempo', function () {
    $service = Scenario::warrantyService(30, null, name: 'Coating Ceramic');
    $booking = Scenario::pricedBooking(350000, $service, Stage::Diambil, [
        'customer_id' => $this->customer->id,
        'vehicle_id' => $this->vehicle->id,
        'start_at' => jakarta('2026-12-07 10:00'),
        'end_at' => jakarta('2026-12-07 11:00'),
    ]);
    $reminder = Reminder::query()->create(['booking_id' => $booking->id, 'due_date' => '2027-03-07']);

    $text = urldecode(parse_url(($this->notifications)()->reminderWaLink($reminder), PHP_URL_QUERY));

    expect($text)->toContain('sudah 3 bulan sejak');
});

// Catatan pesan: notifyFinished ------------------------------------------------------------------

it('notifyFinished menyiapkan catatan Siap pada saluran tautan untuk pelanggan dan pesanan (T-305)', function () {
    $booking = ($this->selesai)();

    $log = ($this->notifications)()->notifyFinished($booking);

    expect($log)->toBeInstanceOf(MessageLog::class)
        ->and($log->customer_id)->toBe($this->customer->id)
        ->and($log->booking_id)->toBe($booking->id)
        ->and($log->type)->toBe(MessageType::Selesai)
        ->and($log->channel)->toBe(MessageChannel::Tautan)
        ->and($log->status)->toBe(MessageStatus::Siap)
        ->and($log->sent_at)->toBeNull();
});

it('notifyFinished idempoten: draf Siap yang sama dipakai ulang dan tidak digandakan', function () {
    $booking = ($this->selesai)();
    $notifications = ($this->notifications)();

    $first = $notifications->notifyFinished($booking);
    $second = $notifications->notifyFinished($booking);

    expect($second->id)->toBe($first->id)
        ->and(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('Selesai kedua setelah pesan Terkirim menyiapkan draf baru', function () {
    $booking = ($this->selesai)();
    $notifications = ($this->notifications)();

    $first = $notifications->notifyFinished($booking);
    $notifications->markSentManually($first, $this->kasir);
    $second = $notifications->notifyFinished($booking);

    expect($second->id)->not->toBe($first->id)
        ->and($second->status)->toBe(MessageStatus::Siap)
        ->and($first->fresh()->status)->toBe(MessageStatus::Terkirim)
        ->and(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(2);
});

it('notifyFinished mengembalikan null tanpa catatan bila pelanggan tidak dapat dihubungi', function () {
    $this->customer->forceFill(['whatsapp' => 'x7', 'deleted_at' => now()])->save();
    $booking = ($this->selesai)();

    expect(($this->notifications)()->notifyFinished($booking))->toBeNull()
        ->and(MessageLog::query()->count())->toBe(0);
});

it('notifyReminder menyiapkan catatan Siap jenis pengingat tanpa mengubah status pengingat dan idempoten', function () {
    $booking = ($this->selesai)();
    $reminder = Reminder::query()->create(['booking_id' => $booking->id, 'due_date' => '2026-12-07']);
    $notifications = ($this->notifications)();

    $first = $notifications->notifyReminder($reminder);
    $second = $notifications->notifyReminder($reminder);

    expect($first->type)->toBe(MessageType::Pengingat)
        ->and($first->status)->toBe(MessageStatus::Siap)
        ->and($second->id)->toBe($first->id)
        ->and($reminder->fresh()->status->value)->toBe('menunggu')
        ->and(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('catatan jenis selesai dan pengingat pada satu pesanan terpisah', function () {
    $booking = ($this->selesai)();
    $reminder = Reminder::query()->create(['booking_id' => $booking->id, 'due_date' => '2026-12-07']);
    $notifications = ($this->notifications)();

    $notifications->notifyFinished($booking);
    $notifications->notifyReminder($reminder);

    expect(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(2)
        ->and($notifications->latestLog($booking, MessageType::Selesai)->type)->toBe(MessageType::Selesai)
        ->and($notifications->latestLog($booking, MessageType::Pengingat)->type)->toBe(MessageType::Pengingat);
});

// markSentManually -------------------------------------------------------------------------------

it('markSentManually mengubah Siap menjadi Terkirim dengan waktu kirim sekarang', function () {
    $log = ($this->notifications)()->notifyFinished(($this->selesai)());
    $this->travelTo(jakarta('2026-12-07 10:42:00'));

    $sent = ($this->notifications)()->markSentManually($log, $this->kasir);

    expect($sent->id)->toBe($log->id)
        ->and($sent->status)->toBe(MessageStatus::Terkirim)
        ->and($sent->sent_at->equalTo(jakarta('2026-12-07 10:42:00')))->toBeTrue()
        ->and($log->status)->toBe(MessageStatus::Terkirim) // instans pemanggil ikut tersinkron
        ->and($log->fresh()->status)->toBe(MessageStatus::Terkirim);
});

it('kirim ulang: catatan yang sudah Terkirim menghasilkan baris Terkirim baru dan baris lama tetap', function () {
    $notifications = ($this->notifications)();
    $log = $notifications->notifyFinished(($this->selesai)());
    $notifications->markSentManually($log, $this->kasir);
    $this->travelTo(jakarta('2026-12-07 11:00:00'));

    $again = $notifications->markSentManually($log->fresh(), $this->kasir);

    expect($again->id)->not->toBe($log->id)
        ->and($again->status)->toBe(MessageStatus::Terkirim)
        ->and($again->sent_at->equalTo(jakarta('2026-12-07 11:00:00')))->toBeTrue()
        ->and($again->booking_id)->toBe($log->booking_id)
        ->and($again->type)->toBe($log->type)
        ->and($log->fresh()->sent_at->equalTo(jakarta('2026-12-07 09:00:00')))->toBeTrue()
        ->and(MessageLog::query()->count())->toBe(2);
});

it('catatan Gagal dapat ditandai Terkirim', function () {
    $log = ($this->notifications)()->notifyFinished(($this->selesai)());
    $log->update(['status' => MessageStatus::Gagal]);

    $sent = ($this->notifications)()->markSentManually($log->fresh(), $this->kasir);

    expect($sent->status)->toBe(MessageStatus::Terkirim);
});

it('hanya Kasir yang dapat menandai pesan terkirim', function () {
    $log = ($this->notifications)()->notifyFinished(($this->selesai)());

    foreach ([Scenario::pemilik(), Scenario::teknisi()] as $actor) {
        expect(fn () => ($this->notifications)()->markSentManually($log, $actor))->toThrow(AuthorizationException::class);
    }

    expect($log->fresh()->status)->toBe(MessageStatus::Siap);
});

it('catatan berkanal api tidak dapat ditandai terkirim secara manual', function () {
    $log = ($this->notifications)()->notifyFinished(($this->selesai)());
    $log->update(['channel' => MessageChannel::Api]);

    expect(fn () => ($this->notifications)()->markSentManually($log->fresh(), $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'otomatis');
});

it('catatan yang sudah dihapus ditolak dengan BookingRuleViolation', function () {
    $log = ($this->notifications)()->notifyFinished(($this->selesai)());
    MessageLog::query()->whereKey($log->id)->delete();

    expect(fn () => ($this->notifications)()->markSentManually($log, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'tidak ditemukan');
});

// markFinishedSent (tombol Kirim WhatsApp di S6) --------------------------------------------------

it('markFinishedSent menandai draf yang sudah disiapkan sebagai Terkirim', function () {
    $booking = ($this->selesai)();
    $draft = ($this->notifications)()->notifyFinished($booking);

    $sent = ($this->notifications)()->markFinishedSent($booking, $this->kasir);

    expect($sent->id)->toBe($draft->id)
        ->and($sent->status)->toBe(MessageStatus::Terkirim)
        ->and(MessageLog::query()->count())->toBe(1);
});

it('markFinishedSent membuat catatan sendiri bila listener belum menyiapkannya', function () {
    $booking = ($this->selesai)();

    $sent = ($this->notifications)()->markFinishedSent($booking, $this->kasir);

    expect($sent->status)->toBe(MessageStatus::Terkirim)
        ->and($sent->booking_id)->toBe($booking->id)
        ->and(MessageLog::query()->count())->toBe(1);
});

it('markFinishedSent hanya untuk pesanan yang saat ini Selesai (dibaca dari basis data, bukan instans basi)', function (Stage $stage) {
    $booking = ($this->selesai)();
    Booking::query()->whereKey($booking->id)->update(['stage' => $stage->value]);

    expect($booking->stage)->toBe(Stage::Selesai) // instans pemanggil basi
        ->and(fn () => ($this->notifications)()->markFinishedSent($booking, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'berstatus Selesai');

    expect(MessageLog::query()->count())->toBe(0);
})->with([
    'sudah mundur ke QC' => [Stage::Qc],
    'Menunggu' => [Stage::Menunggu],
    'Batal' => [Stage::Batal],
]);

it('markFinishedSent menolak bila pelanggan tidak dapat dihubungi dan hanya untuk Kasir', function () {
    $booking = ($this->selesai)();

    expect(fn () => ($this->notifications)()->markFinishedSent($booking, Scenario::pemilik()))
        ->toThrow(AuthorizationException::class);

    $this->customer->forceFill(['whatsapp' => 'x7', 'deleted_at' => now()])->save();

    expect(fn () => ($this->notifications)()->markFinishedSent($booking, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'tidak dapat dikirim');
});

// latestLog dan latestLogs -----------------------------------------------------------------------

it('latestLog memberi catatan terakhir (id terbesar) atau null', function () {
    $booking = ($this->selesai)();
    $notifications = ($this->notifications)();

    expect($notifications->latestLog($booking, MessageType::Selesai))->toBeNull();

    $first = $notifications->notifyFinished($booking);
    $notifications->markSentManually($first, $this->kasir);
    $second = $notifications->notifyFinished($booking);

    expect($notifications->latestLog($booking, MessageType::Selesai)->id)->toBe($second->id);
});

it('latestLogs memberi catatan terakhir per pesanan dalam satu query, berkunci booking_id', function () {
    $a = ($this->selesai)();
    $b = ($this->selesai)();
    $c = ($this->selesai)();
    $notifications = ($this->notifications)();

    $firstA = $notifications->notifyFinished($a);
    $notifications->markSentManually($firstA, $this->kasir);
    $secondA = $notifications->notifyFinished($a);
    $logB = $notifications->notifyFinished($b);

    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    $logs = $notifications->latestLogs([$a->id, $b->id, $c->id, $a->id], MessageType::Selesai);

    expect($queries)->toHaveCount(1)
        ->and($logs->keys()->all())->toEqualCanonicalizing([$a->id, $b->id])
        ->and($logs[$a->id]->id)->toBe($secondA->id)
        ->and($logs[$b->id]->id)->toBe($logB->id)
        ->and($notifications->latestLogs([], MessageType::Selesai))->toBeEmpty();
});

// Gateway ----------------------------------------------------------------------------------------

it('WhatsAppGateway diikat ke ManualWhatsApp (R1-R2) yang menyiapkan tautan tanpa mengirim', function () {
    $gateway = app(WhatsAppGateway::class);
    $delivery = $gateway->deliver(new WhatsAppMessage('6281234567890', 'selesai', [], 'Halo Budi'));

    expect($gateway)->toBeInstanceOf(ManualWhatsApp::class)
        ->and($gateway->channel())->toBe(MessageChannel::Tautan)
        ->and($delivery->status)->toBe(MessageStatus::Siap)
        ->and($delivery->link)->toBe('https://wa.me/6281234567890?text=Halo%20Budi')
        ->and($delivery->error)->toBeNull();
});

it('mengganti gateway menjadi pengiriman API (R3) tidak mengubah NotificationService: catatan Terkirim berkanal api', function () {
    $this->app->instance(WhatsAppGateway::class, new class implements WhatsAppGateway
    {
        public function channel(): MessageChannel
        {
            return MessageChannel::Api;
        }

        public function deliver(WhatsAppMessage $message): WhatsAppDelivery
        {
            return new WhatsAppDelivery(MessageStatus::Terkirim, reference: 'wamid.123');
        }
    });

    $booking = ($this->selesai)();
    $log = ($this->notifications)()->notifyFinished($booking);

    expect($log->channel)->toBe(MessageChannel::Api)
        ->and($log->status)->toBe(MessageStatus::Terkirim)
        ->and($log->sent_at->equalTo(jakarta('2026-12-07 09:00:00')))->toBeTrue();
});

it('pengiriman yang Gagal dicatat Gagal dan percobaan berikutnya membuat catatan baru', function () {
    $this->app->instance(WhatsAppGateway::class, new class implements WhatsAppGateway
    {
        public function channel(): MessageChannel
        {
            return MessageChannel::Api;
        }

        public function deliver(WhatsAppMessage $message): WhatsAppDelivery
        {
            return new WhatsAppDelivery(MessageStatus::Gagal, error: 'timeout');
        }
    });

    $booking = ($this->selesai)();
    $first = ($this->notifications)()->notifyFinished($booking);
    $second = ($this->notifications)()->notifyFinished($booking);

    expect($first->status)->toBe(MessageStatus::Gagal)
        ->and($first->sent_at)->toBeNull()
        ->and($second->id)->not->toBe($first->id)
        ->and(MessageLog::query()->count())->toBe(2);
});
