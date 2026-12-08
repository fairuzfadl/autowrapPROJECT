<?php

use App\Enums\ClaimStatus;
use App\Enums\InvoiceStatus;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PaymentMethod;
use App\Enums\ReminderStatus;
use App\Enums\Stage;
use App\Exceptions\PaymentRuleViolation;
use App\Jobs\ReminderJob;
use App\Models\BookingStageLog;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\CustomerService;
use App\Services\InvoiceService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\QueueService;
use App\Services\ReminderService;
use App\Services\TrackingService;
use App\Services\WarrantyService;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-214 (sisi S3): integrasi nota, pembayaran, garansi, dan pengingat (UC-10, UC-11, UC-05, TC-08, TC-12)
|--------------------------------------------------------------------------
|
| Pesanan online sungguhan (BookingService) berjalan sampai Selesai lewat QueueService dengan listener asli
| terpasang (bukan Event::fake): garansi dan pengingat dibuat SINKRON di dalam transaksi Selesai, catatan pesan
| "selesai" disiapkan SETELAH commit. Layanan "Coating" bergaransi 30 hari dengan pengingat tiap 90 hari.
|
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 08:30:00')); // Senin
    Scenario::businessHours();
    Scenario::area('A1');

    $this->queue = app(QueueService::class);
    $this->invoices = app(InvoiceService::class);
    $this->payments = app(PaymentService::class);
    $this->warranties = app(WarrantyService::class);
    $this->notifications = app(NotificationService::class);

    $this->kasir = Scenario::kasir();
    $this->teknisi = Scenario::teknisi();
    $this->service = Scenario::warrantyService(30, 90, '350000.00');

    // Pelanggan memesan online untuk 10.00 (harga disalin ke pesanan) dan menyetujui pengingat.
    $this->book = function (string $start = '2026-12-07 10:00', bool $consentReminder = true) {
        $booking = Scenario::booking($this->service, $start);
        $booking->customer->update(['consent_reminder' => $consentReminder]);

        return $booking;
    };

    // Menunggu > Dikerjakan > QC (teknisi) pada pukul $qcAt; Selesai (Kasir) pada pukul $selesaiAt.
    $this->finish = function ($booking, string $selesaiAt = '2026-12-07 11:30:00') {
        $this->queue->assignTechnician($booking, $this->teknisi->id, $this->kasir);
        $this->queue->advanceStage($booking, $this->teknisi);
        $this->queue->advanceStage($booking, $this->teknisi);
        $this->travelTo(jakarta($selesaiAt));
        $this->queue->advanceStage($booking, $this->kasir);

        return $booking;
    };
});

it('UC-10 + UC-11: nota, DP, kelebihan bayar ditolak, pelunasan, Selesai membuat garansi, lalu keluhan sampai ditangani', function () {
    $booking = ($this->book)();
    expect($booking->price)->toBe('350000.00');

    // 08.45 Kasir menerbitkan nota; klik ganda tidak membuat nota kedua.
    $this->travelTo(jakarta('2026-12-07 08:45:00'));
    $invoice = $this->invoices->issueInvoice($booking, $this->kasir);
    $again = $this->invoices->issueInvoice($booking, $this->kasir);

    expect($again->id)->toBe($invoice->id)
        ->and($invoice->total)->toBe('350000.00')
        ->and($invoice->invoice_number)->toBe('INV-'.substr($booking->booking_code, 3))
        ->and($this->payments->balance($invoice)->status)->toBe(InvoiceStatus::BelumBayar);

    // 08.50 DP Rp100.000; sisa Rp250.000. Pembayaran Rp300.000 melebihi sisa dan ditolak (TC-08).
    $this->travelTo(jakarta('2026-12-07 08:50:00'));
    $this->payments->recordPayment($invoice, PaymentMethod::Dp, 100000, $this->kasir);

    expect(fn () => $this->payments->recordPayment($invoice, PaymentMethod::Tunai, 300000, $this->kasir))
        ->toThrow(PaymentRuleViolation::class, 'Nominal melebihi sisa tagihan Rp250.000.');

    $afterDp = $this->payments->balance($invoice);
    expect($afterDp->remaining)->toBe(250000)
        ->and($afterDp->downPayment)->toBe(100000)
        ->and($afterDp->status)->toBe(InvoiceStatus::Sebagian);

    // Pelanggan membuka tautan nota publik: token menemukan nota yang sama, PDF dapat dibuat.
    $public = $this->invoices->findByPublicToken($invoice->public_token);
    expect($public?->id)->toBe($invoice->id)
        ->and($this->invoices->renderPdf($public))->toStartWith('%PDF-');

    // Belum Selesai: belum ada garansi, pengingat, atau pesan.
    expect(Warranty::query()->count())->toBe(0)
        ->and(Reminder::query()->count())->toBe(0)
        ->and(MessageLog::query()->count())->toBe(0);

    // 11.30 Kasir menandai Selesai: garansi 30 hari + pengingat 90 hari dibuat, pesan "selesai" siap dikirim.
    ($this->finish)($booking);

    $warranty = Warranty::query()->where('booking_id', $booking->id)->sole();
    $reminder = Reminder::query()->where('booking_id', $booking->id)->sole();
    $draft = $this->notifications->latestLog($booking, MessageType::Selesai);

    expect($booking->fresh()->stage)->toBe(Stage::Selesai)
        ->and($warranty->start_date->toDateString())->toBe('2026-12-07')
        ->and($warranty->end_date->toDateString())->toBe('2027-01-06')
        ->and($reminder->due_date->toDateString())->toBe('2027-03-07')
        ->and($reminder->status)->toBe(ReminderStatus::Menunggu)
        ->and($draft->status)->toBe(MessageStatus::Siap)
        ->and($draft->customer_id)->toBe($booking->customer_id)
        ->and(urldecode($this->notifications->finishedWaLink($booking)))->toContain($this->notifications->trackingUrl($booking));

    // 12.00 pelanggan menjemput: pelunasan Rp250.000 membuat nota Lunas; pembayaran berikutnya ditolak.
    $this->travelTo(jakarta('2026-12-07 12:00:00'));
    $this->payments->recordPayment($invoice, PaymentMethod::Qris, 250000, $this->kasir);

    $settled = $this->payments->balance($invoice);
    expect($settled->status)->toBe(InvoiceStatus::Lunas)
        ->and($settled->remaining)->toBe(0)
        ->and($settled->paid)->toBe(350000)
        ->and($this->payments->payments($invoice)->pluck('method')->all())->toBe([PaymentMethod::Dp, PaymentMethod::Qris])
        ->and(fn () => $this->payments->recordPayment($invoice, PaymentMethod::Tunai, 1000, $this->kasir))
        ->toThrow(PaymentRuleViolation::class, 'sudah lunas');

    $this->queue->advanceStage($booking, $this->kasir); // Selesai > Diambil
    expect($booking->fresh()->stage)->toBe(Stage::Diambil)
        ->and(Warranty::query()->count())->toBe(1); // garansi tidak ikut berubah

    // UC-11 pada 2 Jan 2027 (garansi masih berlaku): pelanggan datang membawa keluhan.
    $this->travelTo(jakarta('2027-01-02 10:00:00'));
    expect($this->warranties->isExpired($warranty))->toBeFalse();

    $claim = $this->warranties->addClaim($warranty, 'Cat memudar di kap mesin', $this->kasir);
    expect($claim->status)->toBe(ClaimStatus::Baru);

    $this->warranties->updateClaim($claim, ClaimStatus::Diproses, 'Dijadwalkan poles ulang Kamis.', $this->kasir);
    $this->warranties->updateClaim($claim, ClaimStatus::Selesai, 'Sudah dipoles ulang tanpa biaya.', $this->kasir);

    $plate = $booking->vehicle->plate_number;
    $active = $this->warranties->listWarranties($plate, expired: false);
    expect($claim->fresh()->status)->toBe(ClaimStatus::Selesai)
        ->and($claim->fresh()->handling_note)->toBe('Sudah dipoles ulang tanpa biaya.')
        ->and($active->pluck('booking_id')->all())->toBe([$booking->id])
        ->and($active->first()->claims)->toHaveCount(1);

    // 7 Jan 2027: sehari setelah berakhir garansi berstatus Kedaluwarsa, tetapi riwayat keluhan tetap ada.
    $this->travelTo(jakarta('2027-01-07 09:00:00'));
    $expired = $this->warranties->listWarranties($plate, expired: true);
    expect($this->warranties->isExpired($warranty))->toBeTrue()
        ->and($expired->pluck('booking_id')->all())->toBe([$booking->id])
        ->and($expired->first()->is_expired)->toBeTrue()
        ->and($this->warranties->listWarranties($plate, expired: false))->toBeEmpty();

    // S13: profil pelanggan menampilkan pesanan, nota, dan garansi beserta keluhannya.
    $profile = app(CustomerService::class)->profile(Customer::query()->findOrFail($booking->customer_id));
    expect($profile->bookings->sole()->invoice->id)->toBe($invoice->id)
        ->and($profile->bookings->sole()->warranty->claims)->toHaveCount(1);
});

it('mundur dari Selesai lalu Selesai kedua: satu garansi dengan tanggal baru, pengingat baru, dan draf pesan baru setelah yang lama terkirim', function () {
    $booking = ($this->book)();

    ($this->finish)($booking, '2026-12-07 11:30:00');
    expect(Warranty::query()->where('booking_id', $booking->id)->sole()->start_date->toDateString())->toBe('2026-12-07');

    // Kasir mengirim pesan selesai, lalu menemukan cacat dan memundurkan pesanan ke QC.
    $first = $this->notifications->markFinishedSent($booking, $this->kasir);
    $this->travelTo(jakarta('2026-12-08 09:00:00'));
    $this->queue->rollbackStage($booking, 'Ada gelembung di bumper, poles ulang', $this->kasir);

    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(Warranty::query()->count())->toBe(0)
        ->and(Reminder::query()->count())->toBe(0)
        ->and(MessageLog::query()->count())->toBe(1);

    // 10 Des: Selesai kedua. Garansi dihitung dari tanggal ini, hanya ada satu, dan pesan baru disiapkan.
    $this->travelTo(jakarta('2026-12-10 15:00:00'));
    $this->queue->advanceStage($booking, $this->kasir);

    $warranty = Warranty::query()->where('booking_id', $booking->id)->sole();
    $logs = MessageLog::query()->where('booking_id', $booking->id)->orderBy('id')->get();

    expect($warranty->start_date->toDateString())->toBe('2026-12-10')
        ->and($warranty->end_date->toDateString())->toBe('2027-01-09')
        ->and(Reminder::query()->where('booking_id', $booking->id)->sole()->due_date->toDateString())->toBe('2027-03-10')
        ->and($logs->pluck('status')->all())->toBe([MessageStatus::Terkirim, MessageStatus::Siap])
        ->and($logs[0]->id)->toBe($first->id)
        ->and(BookingStageLog::query()->where('booking_id', $booking->id)->where('to_stage', Stage::Selesai->value)->count())->toBe(2);
});

it('Selesai kedua tanpa pesan yang terkirim memakai ulang draf yang sama (tidak menggandakan pesan)', function () {
    $booking = ($this->book)();
    ($this->finish)($booking);

    $this->queue->rollbackStage($booking, 'Cek ulang hasil poles', $this->kasir);
    $this->queue->advanceStage($booking, $this->kasir);

    expect(MessageLog::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(Warranty::query()->count())->toBe(1);
});

it('garansi yang sudah punya keluhan bertahan saat pesanan dimundurkan dan Selesai berikutnya tidak menggesernya', function () {
    $booking = ($this->book)();
    ($this->finish)($booking, '2026-12-07 11:30:00');
    $warranty = Warranty::query()->where('booking_id', $booking->id)->sole();
    $this->warranties->addClaim($warranty, 'Ada goresan di pintu', $this->kasir);

    $this->travelTo(jakarta('2026-12-09 09:00:00'));
    $this->queue->rollbackStage($booking, 'Periksa ulang goresan', $this->kasir);

    expect(Warranty::query()->whereKey($warranty->id)->exists())->toBeTrue()
        ->and(WarrantyClaim::query()->where('warranty_id', $warranty->id)->count())->toBe(1)
        ->and(Reminder::query()->where('booking_id', $booking->id)->count())->toBe(0);

    $this->travelTo(jakarta('2026-12-11 09:00:00'));
    $this->queue->advanceStage($booking, $this->kasir);

    $kept = Warranty::query()->where('booking_id', $booking->id)->sole();
    expect($kept->id)->toBe($warranty->id)
        ->and($kept->start_date->toDateString())->toBe('2026-12-07')
        ->and(Reminder::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('TC-12: pengingat jatuh tempo hanya untuk pelanggan yang menyetujui; ReminderJob menyiapkan pesan, Kasir mengirim', function () {
    $consenting = ($this->book)('2026-12-07 10:00', true);
    $declining = ($this->book)('2026-12-07 13:00', false);
    ($this->finish)($consenting);
    $this->queue->assignTechnician($declining, $this->teknisi->id, $this->kasir);
    $this->queue->advanceStage($declining, $this->teknisi);
    $this->queue->advanceStage($declining, $this->teknisi);
    $this->queue->advanceStage($declining, $this->kasir);

    // Kedua pesanan Selesai punya pengingat (jatuh tempo 7 Mar 2027), tetapi hanya satu yang boleh dikirim.
    expect(Reminder::query()->count())->toBe(2);

    $reminders = app(ReminderService::class);

    $this->travelTo(jakarta('2027-03-06 09:00:00'));
    expect($reminders->dueReminders())->toBeEmpty();

    $this->travelTo(jakarta('2027-03-07 09:00:00'));
    $due = $reminders->dueReminders();
    expect($due->pluck('booking_id')->all())->toBe([$consenting->id])
        ->and($due->first()->wa_link)->toStartWith('https://wa.me/')
        ->and(urldecode($due->first()->wa_link))->toContain('sudah 3 bulan');

    ReminderJob::dispatchSync();
    expect(MessageLog::query()->where('type', MessageType::Pengingat->value)->pluck('booking_id')->all())->toBe([$consenting->id]);

    // Kasir menekan "Kirim WhatsApp" di S15: pengingat Terkirim dan hilang dari daftar.
    $sent = $reminders->markSent($due->first(), $this->kasir);
    expect($sent->status)->toBe(ReminderStatus::Terkirim)
        ->and($reminders->dueReminders())->toBeEmpty()
        ->and(MessageLog::query()->where('type', MessageType::Pengingat->value)->count())->toBe(1);
});

it('kegagalan membuat garansi menggagalkan perubahan tahap (sinkron di dalam transaksi): tetap QC, tanpa log, tanpa pesan', function () {
    $booking = ($this->book)();
    $this->queue->assignTechnician($booking, $this->teknisi->id, $this->kasir);
    $this->queue->advanceStage($booking, $this->teknisi);
    $this->queue->advanceStage($booking, $this->teknisi);

    $this->mock(WarrantyService::class)
        ->shouldReceive('createForBooking')
        ->once()
        ->andThrow(new RuntimeException('basis data bermasalah'));

    expect(fn () => $this->queue->advanceStage($booking, $this->kasir))->toThrow(RuntimeException::class);

    expect($booking->fresh()->stage)->toBe(Stage::Qc)
        ->and(BookingStageLog::query()->where('booking_id', $booking->id)->where('to_stage', Stage::Selesai->value)->count())->toBe(0)
        ->and(MessageLog::query()->count())->toBe(0)
        ->and(Warranty::query()->count())->toBe(0);
});

it('pelanggan melacak pesanan dari beranda dengan kode booking dan 4 digit terakhir WhatsApp (T-311)', function () {
    $booking = ($this->book)();
    $last4 = substr($booking->customer->whatsapp, -4);

    $token = app(TrackingService::class)->findTrackingToken(strtolower($booking->booking_code), $last4);

    expect($token)->toBe($booking->tracking_token)
        ->and(app(TrackingService::class)->findTrackingToken($booking->booking_code, '0000'))->toBeNull();
});

it('anonimisasi pelanggan tidak mengubah garansi, nota, dan pembayaran (laporan keuangan tetap utuh)', function () {
    $booking = ($this->book)();
    $invoice = $this->invoices->issueInvoice($booking, $this->kasir);
    $this->payments->recordPayment($invoice, PaymentMethod::Tunai, 350000, $this->kasir);
    ($this->finish)($booking);

    app(CustomerService::class)->anonymize(Customer::query()->findOrFail($booking->customer_id), Scenario::pemilik());

    $balance = $this->payments->balance($invoice->fresh());
    $receipt = $this->invoices->receiptData($invoice->fresh());

    expect($balance->status)->toBe(InvoiceStatus::Lunas)
        ->and($balance->paid)->toBe(350000)
        ->and(Warranty::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and($receipt['customer']->name)->toBe('Dihapus')
        ->and($this->invoices->renderPdf($invoice->fresh()))->toStartWith('%PDF-')
        ->and(Reminder::query()->where('booking_id', $booking->id)->sole()->status)->toBe(ReminderStatus::Dilewati);
});
