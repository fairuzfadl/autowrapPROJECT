<?php

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\ReminderStatus;
use App\Exceptions\BookingRuleViolation;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Services\NotificationService;
use App\Services\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->kasir = Scenario::kasir();
    $this->reminders = fn () => app(ReminderService::class);
});

// dueReminders -----------------------------------------------------------------------------------

it('TC-12: hanya pelanggan yang menyetujui pengingat (consent_reminder = 1) yang muncul', function () {
    $consenting = Scenario::reminder('2026-12-07');
    $withoutConsent = Scenario::reminder('2026-12-07', Customer::factory()->create(['consent_reminder' => false]));

    $due = ($this->reminders)()->dueReminders();

    expect($due->pluck('id')->all())->toBe([$consenting->id])
        ->and($due->pluck('id')->all())->not->toContain($withoutConsent->id)
        ->and(($this->reminders)()->countDue())->toBe(1);
});

it('jatuh tempo mencakup hari ini dan yang terlambat, tidak termasuk besok (batas)', function () {
    $yesterday = Scenario::reminder('2026-12-06');
    $today = Scenario::reminder('2026-12-07');
    Scenario::reminder('2026-12-08');

    $due = ($this->reminders)()->dueReminders();

    expect($due->pluck('id')->all())->toBe([$yesterday->id, $today->id])
        ->and(($this->reminders)()->countDue())->toBe(2);
});

it('hanya pengingat berstatus Menunggu yang muncul', function () {
    $waiting = Scenario::reminder('2026-12-01');
    Scenario::reminder('2026-12-01', null, ReminderStatus::Terkirim);
    Scenario::reminder('2026-12-01', null, ReminderStatus::Dilewati);

    expect(($this->reminders)()->dueReminders()->pluck('id')->all())->toBe([$waiting->id]);
});

it('pelanggan yang sudah dianonimkan tidak muncul walau persetujuan lamanya masih tercatat', function () {
    $customer = Customer::factory()->withReminderConsent()->create();
    Scenario::reminder('2026-12-01', $customer);
    $customer->forceFill(['deleted_at' => now()])->save();

    expect(($this->reminders)()->dueReminders())->toBeEmpty()
        ->and(($this->reminders)()->countDue())->toBe(0);
});

it('urut menurut tanggal jatuh tempo lalu id', function () {
    $late = Scenario::reminder('2026-12-05');
    $a = Scenario::reminder('2026-12-03');
    $b = Scenario::reminder('2026-12-03');

    expect(($this->reminders)()->dueReminders()->pluck('id')->all())->toBe([$a->id, $b->id, $late->id]);
});

it('memuat booking, pelanggan, kendaraan, layanan, dan tautan wa.me berisi draf pengingat', function () {
    $customer = Customer::factory()->withReminderConsent()->create(['name' => 'Budi Santoso', 'whatsapp' => '6281234567890']);
    $reminder = Scenario::reminder('2026-12-07', $customer);

    $row = ($this->reminders)()->dueReminders()->sole();

    expect($row->id)->toBe($reminder->id)
        ->and($row->booking->relationLoaded('customer'))->toBeTrue()
        ->and($row->booking->relationLoaded('vehicle'))->toBeTrue()
        ->and($row->booking->relationLoaded('service'))->toBeTrue()
        ->and($row->wa_link)->toStartWith('https://wa.me/6281234567890?text=')
        ->and(urldecode($row->wa_link))->toContain('Halo Budi')
        ->and(urldecode($row->wa_link))->toContain('sudah 3 bulan');
});

it('pengingat bernomor tidak valid tetap tampil tanpa tautan agar Kasir dapat memperbaiki nomornya', function () {
    $customer = Customer::factory()->withReminderConsent()->create(['whatsapp' => '08123']);
    Scenario::reminder('2026-12-07', $customer);

    $row = ($this->reminders)()->dueReminders()->sole();

    expect($row->wa_link)->toBeNull();
});

it('hari dibaca menurut Asia/Jakarta walau waktu diberikan dalam UTC', function () {
    $reminder = Scenario::reminder('2026-12-08');

    // 18.30 UTC tanggal 7 = 01.30 tanggal 8 di Jakarta.
    $due = ($this->reminders)()->dueReminders(CarbonImmutable::parse('2026-12-07 18:30:00', 'UTC'));

    expect($due->pluck('id')->all())->toBe([$reminder->id]);
});

// prepareDueReminders ----------------------------------------------------------------------------

it('menyiapkan draf Siap hanya untuk pengingat jatuh tempo milik pelanggan yang menyetujui (T-309, TC-12)', function () {
    $a = Scenario::reminder('2026-12-07');
    $b = Scenario::reminder('2026-12-02');
    $noConsent = Scenario::reminder('2026-12-07', Customer::factory()->create(['consent_reminder' => false]));
    $notYet = Scenario::reminder('2026-12-20');

    $prepared = ($this->reminders)()->prepareDueReminders();

    $logs = MessageLog::query()->orderBy('id')->get();

    expect($prepared)->toBe(2)
        ->and($logs)->toHaveCount(2)
        ->and($logs->pluck('booking_id')->all())->toBe([$a->booking_id, $b->booking_id])
        ->and($logs->every(fn (MessageLog $log) => $log->type === MessageType::Pengingat && $log->status === MessageStatus::Siap))->toBeTrue()
        ->and(MessageLog::query()->whereIn('booking_id', [$noConsent->booking_id, $notYet->booking_id])->count())->toBe(0)
        ->and(Reminder::query()->where('status', ReminderStatus::Menunggu->value)->count())->toBe(4); // status pengingat tidak berubah
});

it('IDEMPOTEN: dijalankan pada hari-hari berturut-turut tidak menggandakan draf', function () {
    Scenario::reminder('2026-12-07');
    Scenario::reminder('2026-12-06');

    ($this->reminders)()->prepareDueReminders();
    $this->travelTo(jakarta('2026-12-08 09:00:00'));
    $count = ($this->reminders)()->prepareDueReminders();
    $this->travelTo(jakarta('2026-12-09 09:00:00'));
    ($this->reminders)()->prepareDueReminders();

    expect($count)->toBe(2)
        ->and(MessageLog::query()->count())->toBe(2);
});

it('melewati pelanggan yang tidak dapat dihubungi tanpa menghentikan sisanya', function () {
    Scenario::reminder('2026-12-07', Customer::factory()->withReminderConsent()->create(['whatsapp' => '08123']));
    $ok = Scenario::reminder('2026-12-07');

    $prepared = ($this->reminders)()->prepareDueReminders();

    expect($prepared)->toBe(1)
        ->and(MessageLog::query()->sole()->booking_id)->toBe($ok->booking_id);
});

it('satu pengingat yang gagal dicatat ke log tanpa data pribadi dan tidak menghentikan sisanya', function () {
    Log::spy();
    $first = Scenario::reminder('2026-12-06');
    $second = Scenario::reminder('2026-12-07');

    $notifications = Mockery::mock(NotificationService::class);
    $notifications->shouldReceive('notifyReminder')
        ->once()
        ->withArgs(fn (Reminder $reminder) => $reminder->id === $first->id)
        ->andThrow(new RuntimeException('boom'));
    $notifications->shouldReceive('notifyReminder')
        ->once()
        ->withArgs(fn (Reminder $reminder) => $reminder->id === $second->id)
        ->andReturn(new MessageLog);

    $prepared = (new ReminderService($notifications))->prepareDueReminders();

    expect($prepared)->toBe(1);

    Log::shouldHaveReceived('error')->once()->with('reminders.prepare_failed', Mockery::on(
        fn (array $context) => $context['reminder_id'] === $first->id && $context['exception'] === RuntimeException::class,
    ));
    Log::shouldHaveReceived('info')->with('reminders.prepared', ['count' => 1, 'failed' => 1]);
});

// markSent ---------------------------------------------------------------------------------------

it('markSent menandai pengingat Terkirim dan mencatat pesan Terkirim di message_logs', function () {
    $reminder = Scenario::reminder('2026-12-07');
    $this->travelTo(jakarta('2026-12-07 10:15:00'));

    $sent = ($this->reminders)()->markSent($reminder, $this->kasir);

    $log = MessageLog::query()->sole();

    expect($sent->status)->toBe(ReminderStatus::Terkirim)
        ->and($sent->sent_by)->toBe($this->kasir->id)
        ->and($sent->sent_at->equalTo(jakarta('2026-12-07 10:15:00')))->toBeTrue()
        ->and($reminder->status)->toBe(ReminderStatus::Terkirim) // instans pemanggil ikut tersinkron
        ->and($log->type)->toBe(MessageType::Pengingat)
        ->and($log->status)->toBe(MessageStatus::Terkirim)
        ->and($log->booking_id)->toBe($reminder->booking_id)
        ->and(($this->reminders)()->dueReminders())->toBeEmpty();
});

it('markSent memakai draf Siap yang sudah disiapkan ReminderJob, bukan membuat yang kedua', function () {
    $reminder = Scenario::reminder('2026-12-07');
    ($this->reminders)()->prepareDueReminders();
    $draft = MessageLog::query()->sole();

    ($this->reminders)()->markSent($reminder, $this->kasir);

    expect(MessageLog::query()->count())->toBe(1)
        ->and($draft->fresh()->status)->toBe(MessageStatus::Terkirim);
});

it('markSent idempoten: klik ganda tidak mencatat dua kali dan tidak menggeser waktu kirim', function () {
    $reminder = Scenario::reminder('2026-12-07');
    $first = ($this->reminders)()->markSent($reminder, $this->kasir);
    $this->travelTo(jakarta('2026-12-07 15:00:00'));

    $second = ($this->reminders)()->markSent($reminder->fresh(), Scenario::kasir());

    expect($second->status)->toBe(ReminderStatus::Terkirim)
        ->and($second->sent_at->equalTo($first->sent_at))->toBeTrue()
        ->and($second->sent_by)->toBe($this->kasir->id)
        ->and(MessageLog::query()->count())->toBe(1);
});

it('markSent menolak pengingat yang sudah dilewati', function () {
    $reminder = Scenario::reminder('2026-12-07', null, ReminderStatus::Dilewati);

    expect(fn () => ($this->reminders)()->markSent($reminder, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'sudah dilewati');

    expect(MessageLog::query()->count())->toBe(0);
});

it('markSent menolak pelanggan yang mencabut persetujuan atau sudah dianonimkan (TC-12)', function (array $change) {
    $customer = Customer::factory()->withReminderConsent()->create();
    $reminder = Scenario::reminder('2026-12-07', $customer);
    $customer->forceFill($change)->save();

    expect(fn () => ($this->reminders)()->markSent($reminder, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'tidak menyetujui');

    expect($reminder->fresh()->status)->toBe(ReminderStatus::Menunggu)
        ->and(MessageLog::query()->count())->toBe(0);
})->with([
    'persetujuan dicabut' => [['consent_reminder' => false]],
    'dianonimkan' => [['deleted_at' => '2026-12-01 10:00:00']],
]);

it('markSent menolak pelanggan bernomor tidak valid', function () {
    $reminder = Scenario::reminder('2026-12-07', Customer::factory()->withReminderConsent()->create(['whatsapp' => '08123']));

    expect(fn () => ($this->reminders)()->markSent($reminder, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'nomor WhatsApp');

    expect($reminder->fresh()->status)->toBe(ReminderStatus::Menunggu);
});

it('hanya Kasir yang dapat mengirim atau melewati pengingat', function () {
    $reminder = Scenario::reminder('2026-12-07');

    foreach ([Scenario::pemilik(), Scenario::teknisi()] as $actor) {
        expect(fn () => ($this->reminders)()->markSent($reminder, $actor))->toThrow(AuthorizationException::class)
            ->and(fn () => ($this->reminders)()->skip($reminder, $actor))->toThrow(AuthorizationException::class);
    }

    expect($reminder->fresh()->status)->toBe(ReminderStatus::Menunggu);
});

it('pengingat yang sudah tidak ada ditolak dengan BookingRuleViolation', function () {
    $reminder = Scenario::reminder('2026-12-07');
    Reminder::query()->whereKey($reminder->id)->delete();

    expect(fn () => ($this->reminders)()->markSent($reminder, $this->kasir))->toThrow(BookingRuleViolation::class, 'tidak ditemukan')
        ->and(fn () => ($this->reminders)()->skip($reminder, $this->kasir))->toThrow(BookingRuleViolation::class, 'tidak ditemukan');
});

// skip -------------------------------------------------------------------------------------------

it('skip menjadikan pengingat Dilewati sehingga tidak muncul lagi dan tidak disiapkan job', function () {
    $reminder = Scenario::reminder('2026-12-07');

    $skipped = ($this->reminders)()->skip($reminder, $this->kasir);

    expect($skipped->status)->toBe(ReminderStatus::Dilewati)
        ->and($reminder->status)->toBe(ReminderStatus::Dilewati)
        ->and(($this->reminders)()->dueReminders())->toBeEmpty()
        ->and(($this->reminders)()->prepareDueReminders())->toBe(0)
        ->and(MessageLog::query()->count())->toBe(0);
});

it('skip idempoten, dan menolak pengingat yang sudah Terkirim', function () {
    $skipped = Scenario::reminder('2026-12-07');
    ($this->reminders)()->skip($skipped, $this->kasir);
    $sent = Scenario::reminder('2026-12-07');
    ($this->reminders)()->markSent($sent, $this->kasir);

    expect(($this->reminders)()->skip($skipped->fresh(), $this->kasir)->status)->toBe(ReminderStatus::Dilewati)
        ->and(fn () => ($this->reminders)()->skip($sent->fresh(), $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'sudah dikirim');

    expect($sent->fresh()->status)->toBe(ReminderStatus::Terkirim);
});

it('waLink mengembalikan tautan wa.me draf pengingat', function () {
    $customer = Customer::factory()->withReminderConsent()->create(['whatsapp' => '6281234567890']);
    $reminder = Scenario::reminder('2026-12-07', $customer);

    expect(($this->reminders)()->waLink($reminder))->toStartWith('https://wa.me/6281234567890?text=');
});
