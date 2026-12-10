<?php

namespace App\Services;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Exceptions\BookingRuleViolation;
use App\Models\Reminder;
use App\Models\User;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * M6 Pengingat perawatan (FR-16.1, UC-05 alternatif, TC-12): daftar pengingat yang jatuh tempo, persiapan
 * harian oleh ReminderJob, dan tindakan Kasir di S15 (kirim lewat WhatsApp atau lewati).
 *
 * Pengingat hanya muncul untuk pelanggan yang menyetujui (`customers.consent_reminder = 1`) dan datanya belum
 * dianonimkan. Status pengingat (`reminders.status`): Menunggu, Terkirim, Dilewati.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - BookingRuleViolation   pengingat sudah dilewati/dikirim, pelanggan tanpa persetujuan atau sudah dihapus (409)
 *  - AuthorizationException pelaku bukan Kasir (403)
 */
class ReminderService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Pengingat yang siap dikirim pada $today (SDD 3.8): status Menunggu, `due_date` <= $today, dan pelanggan
     * menyetujui pengingat. Pengingat yang terlambat diambil Kasir tetap muncul sampai dikirim atau dilewati.
     * Urut jatuh tempo lalu id.
     *
     * Eager load: booking.customer, booking.vehicle, booking.service. Tiap baris membawa atribut dinamis
     * `wa_link` (string tautan wa.me berisi draf pesan; null bila nomor pelanggan tidak valid).
     *
     * @param  CarbonInterface|null  $today  bawaan hari ini (Asia/Jakarta)
     * @return Collection<int, Reminder>
     */
    public function dueReminders(?CarbonInterface $today = null): Collection
    {
        $reminders = $this->dueQuery($today)
            ->with(['booking.customer', 'booking.vehicle', 'booking.service'])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        foreach ($reminders as $reminder) {
            try {
                $link = $this->notifications->reminderWaLink($reminder);
            } catch (BookingRuleViolation|InvalidArgumentException) {
                $link = null;
            }

            $reminder->setAttribute('wa_link', $link);
            $reminder->syncOriginalAttribute('wa_link');
        }

        return $reminders;
    }

    /**
     * Jumlah pengingat siap kirim (lencana menu).
     */
    public function countDue(?CarbonInterface $today = null): int
    {
        return $this->dueQuery($today)->count();
    }

    /**
     * Tugas harian ReminderJob (09.00): siapkan pesan untuk setiap pengingat yang jatuh tempo (SDD 3.8
     * "tandai siap kirim"). R1-R2 menyimpan draf berstatus Siap di message_logs (idempoten: tidak menggandakan
     * draf antar hari), R3 mengirim otomatis lewat gateway.
     *
     * @return int jumlah pengingat yang jatuh tempo dan dapat dihubungi
     */
    public function prepareDueReminders(?CarbonInterface $today = null): int
    {
        $prepared = 0;
        $failed = 0;

        foreach ($this->dueQuery($today)->with(['booking.customer', 'booking.vehicle', 'booking.service'])->orderBy('id')->get() as $reminder) {
            // Satu pengingat yang bermasalah tidak boleh menghentikan sisanya; catat tanpa data pribadi.
            try {
                $log = $this->notifications->notifyReminder($reminder);
                if ($log !== null) {
                    $prepared++;

                    // Mode otomatis R3 (WA_MODE=api): tandai pengingat Terkirim bila Cloud API berhasil.
                    if ($log->channel === MessageChannel::Api && $log->status === MessageStatus::Terkirim) {
                        $reminder->update([
                            'status' => ReminderStatus::Terkirim,
                            'sent_at' => now(),
                            'sent_by' => null,
                        ]);
                    }
                }
            } catch (Throwable $e) {
                $failed++;
                Log::error('reminders.prepare_failed', [
                    'reminder_id' => $reminder->id,
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        Log::info('reminders.prepared', ['count' => $prepared, 'failed' => $failed]);

        return $prepared;
    }

    /**
     * Tautan wa.me berisi draf pengingat untuk tombol "Kirim WhatsApp" di S15.
     *
     * @throws BookingRuleViolation nomor pelanggan tidak valid atau datanya sudah dihapus
     */
    public function waLink(Reminder $reminder): string
    {
        return $this->notifications->reminderWaLink($reminder);
    }

    /**
     * Kasir menekan "Kirim WhatsApp": pengingat menjadi Terkirim (`sent_at`, `sent_by`) dan pesan tercatat Terkirim
     * di message_logs. Setelah ini pengguna dialihkan ke waLink($reminder). Idempoten: pengingat yang sudah
     * Terkirim dikembalikan apa adanya (klik ganda tidak mencatat dua kali).
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation pengingat sudah Dilewati, pelanggan tidak menyetujui pengingat atau datanya sudah dihapus
     */
    public function markSent(Reminder $reminder, User $actor): Reminder
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mengirim pengingat.');

        return DB::transaction(function () use ($reminder, $actor): Reminder {
            $locked = $this->lockReminder($reminder);

            if ($locked->status === ReminderStatus::Terkirim) {
                return $this->syncInto($reminder, $locked);
            }

            if ($locked->status === ReminderStatus::Dilewati) {
                throw new BookingRuleViolation('Pengingat ini sudah dilewati dan tidak dapat dikirim.');
            }

            $locked->load('booking.customer', 'booking.vehicle', 'booking.service');
            $customer = $locked->booking->customer;

            if (! $customer->consent_reminder || $customer->deleted_at !== null) {
                throw new BookingRuleViolation('Pelanggan ini tidak menyetujui pengingat WhatsApp atau datanya sudah dihapus.');
            }

            $log = $this->notifications->notifyReminder($locked);

            if ($log === null) {
                throw new BookingRuleViolation('Pengingat tidak dapat dikirim: nomor WhatsApp pelanggan tidak valid.');
            }

            $this->notifications->markSentManually($log, $actor);

            $locked->update([
                'status' => ReminderStatus::Terkirim,
                'sent_at' => now(),
                'sent_by' => $actor->id,
            ]);

            return $this->syncInto($reminder, $locked);
        });
    }

    /**
     * Kasir menekan "Lewati": pengingat menjadi Dilewati dan tidak muncul lagi di daftar. Idempoten untuk
     * pengingat yang sudah Dilewati.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation pengingat sudah Terkirim
     */
    public function skip(Reminder $reminder, User $actor): Reminder
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat melewati pengingat.');

        return DB::transaction(function () use ($reminder): Reminder {
            $locked = $this->lockReminder($reminder);

            if ($locked->status === ReminderStatus::Terkirim) {
                throw new BookingRuleViolation('Pengingat ini sudah dikirim dan tidak dapat dilewati.');
            }

            if ($locked->status === ReminderStatus::Menunggu) {
                $locked->update(['status' => ReminderStatus::Dilewati]);
            }

            return $this->syncInto($reminder, $locked);
        });
    }

    /**
     * @return Builder<Reminder>
     */
    private function dueQuery(?CarbonInterface $today): Builder
    {
        $date = CarbonImmutable::instance($today ?? now())->setTimezone(TimeHelper::TIMEZONE)->toDateString();

        return Reminder::query()
            ->where('status', ReminderStatus::Menunggu->value)
            ->whereDate('due_date', '<=', $date)
            ->whereHas('booking.customer', function ($customer) {
                $customer->where('consent_reminder', true)->whereNull('deleted_at');
            });
    }

    /**
     * @throws BookingRuleViolation
     */
    private function lockReminder(Reminder $reminder): Reminder
    {
        /** @var Reminder|null $locked */
        $locked = Reminder::query()->whereKey($reminder->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            throw new BookingRuleViolation('Pengingat tidak ditemukan atau sudah dihapus.');
        }

        return $locked;
    }

    /**
     * Samakan instans pemanggil dengan baris terbaru, mempertahankan relasi yang sudah dimuat.
     */
    private function syncInto(Reminder $target, Reminder $fresh): Reminder
    {
        $target->setRawAttributes($fresh->getAttributes(), true);

        return $target;
    }

    private function requireKasir(User $actor, string $message): void
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException($message);
        }
    }
}
