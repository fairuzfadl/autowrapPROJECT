<?php

namespace App\Services;

use App\Contracts\WhatsAppGateway;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\User;
use App\Services\Concerns\GuardsBookingMutations;
use App\Services\WhatsApp\WhatsAppMessage;
use App\Support\BusinessSettings;
use App\Support\WhatsAppLink;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * M8 Notifikasi: tautan wa.me dan teks pesan WhatsApp, serta catatan `message_logs` (FR-09, FR-16, UC-05).
 *
 * R1-R2 memakai ManualWhatsApp: pesan disiapkan (status Siap) dan terkirim saat Kasir menekan tombol
 * "Kirim WhatsApp" (markSentManually). R3 mengganti pengikatan WhatsAppGateway menjadi CloudApiWhatsApp
 * tanpa mengubah kelas ini.
 *
 * Alur pesan "selesai" (S6, FR-09.1):
 *   Kasir menandai Selesai > event BookingFinished (setelah commit) > listener memanggil notifyFinished
 *   (baris Siap) > S6 menampilkan tombol dengan finishedWaLink > tombol memanggil markFinishedSent
 *   (baris menjadi Terkirim lalu pengguna dialihkan ke finishedWaLink) > S6 menampilkan "Terkirim 10.42".
 * Alur pengingat (S15) ada di ReminderService, memakai notifyReminder, reminderWaLink, markSentManually.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - BookingRuleViolation   pelanggan sudah dihapus (anonim) atau nomor WhatsApp tidak valid; pesanan belum
 *                           Selesai; catatan pesan bukan saluran tautan (409)
 *  - AuthorizationException pelaku bukan Kasir (403)
 */
class NotificationService
{
    use GuardsBookingMutations;

    /** Templat yang dikenal beserta isian wajibnya. :name dan :business diisi otomatis. */
    private const TEMPLATES = [
        'selesai' => ['plate', 'link'],
        'pengingat' => ['plate', 'service', 'interval', 'link'],
        'nota' => ['plate', 'number', 'link'],
    ];

    public function __construct(
        private readonly WhatsAppGateway $gateway,
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * Apakah saluran aktif memakai pengiriman otomatis Cloud API (R3, WA_MODE=api).
     */
    public function isAutoMode(): bool
    {
        return $this->gateway->channel() === MessageChannel::Api;
    }

    // ---------------------------------------------------------------------------------------------
    // Tautan dan teks (tidak menulis basis data)
    // ---------------------------------------------------------------------------------------------

    /**
     * Tautan wa.me berisi draf pesan untuk $customer (SDD 3.6 buildWaLink).
     *
     * @param  MessageType|string  $template  "selesai", "pengingat", atau "nota" (atau MessageType)
     * @param  array<string, scalar>  $vars  isian templat; :name dan :business diisi otomatis
     *                                       (selesai: plate, link | pengingat: plate, service, interval, link |
     *                                       nota: plate, number, link)
     *
     * @throws InvalidArgumentException templat tidak dikenal atau isian wajib kurang
     * @throws BookingRuleViolation pelanggan sudah dihapus atau nomor WhatsApp tidak valid
     */
    public function buildWaLink(Customer $customer, MessageType|string $template, array $vars = []): string
    {
        $message = $this->compose($customer, $template, $vars);

        return WhatsAppLink::make($message->to, $message->text);
    }

    /**
     * Pesan lengkap (nomor tujuan, templat, isian, teks) tanpa menyusun tautan; dasar buildWaLink dan gateway.
     *
     * @param  array<string, scalar>  $vars
     *
     * @throws InvalidArgumentException
     * @throws BookingRuleViolation
     */
    public function compose(Customer $customer, MessageType|string $template, array $vars = []): WhatsAppMessage
    {
        $key = $template instanceof MessageType ? $template->value : strtolower(trim($template));

        $required = self::TEMPLATES[$key] ?? throw new InvalidArgumentException("Templat WhatsApp tidak dikenal: {$key}.");
        $missing = array_values(array_diff($required, array_keys($vars)));

        if ($missing !== []) {
            throw new InvalidArgumentException("Isian templat WhatsApp '{$key}' belum lengkap: ".implode(', ', $missing).'.');
        }

        $to = $this->recipientNumber($customer);

        /** @var array<string, string> $replace */
        $replace = array_map(static fn ($value): string => (string) $value, $vars)
            + ['name' => $this->firstName($customer), 'business' => $this->settings->businessName()];

        // Locale dikunci ke Indonesia agar teks tidak berubah bila bahasa aplikasi diganti.
        return new WhatsAppMessage($to, $key, $replace, trans('whatsapp.'.$key, $replace, 'id'));
    }

    /**
     * Tautan khusus pelanggan untuk memantau pesanan: /status/{tracking_token} (SDD 3.8 notifyFinished).
     */
    public function trackingUrl(Booking $booking): string
    {
        return url('/status/'.$booking->tracking_token);
    }

    /**
     * Tautan nota publik: /nota/{public_token} (keputusan S0 #7).
     */
    public function invoiceUrl(Invoice $invoice): string
    {
        return url('/nota/'.$invoice->public_token);
    }

    /**
     * Halaman pemesanan, dipakai pesan pengingat ("Pesan jadwal perawatan").
     */
    public function bookingUrl(): string
    {
        return url('/booking');
    }

    /**
     * Tautan wa.me pesan "mobil selesai" berisi plat dan tautan status (S6).
     *
     * @throws BookingRuleViolation
     */
    public function finishedWaLink(Booking $booking): string
    {
        return $this->buildWaLink($this->customerOf($booking), MessageType::Selesai, $this->finishedVars($booking));
    }

    /**
     * Tautan wa.me pesan pengingat perawatan (S15).
     *
     * @throws BookingRuleViolation
     */
    public function reminderWaLink(Reminder $reminder): string
    {
        $reminder->loadMissing('booking.service');
        $booking = $reminder->booking;

        return $this->buildWaLink($this->customerOf($booking), MessageType::Pengingat, $this->reminderVars($reminder));
    }

    /**
     * Tautan wa.me untuk membagikan nota (tautan S20) ke pelanggan (S12 "Kirim nota ke WhatsApp").
     * Tidak dicatat di message_logs: jenis pesan tercatat hanya "selesai" dan "pengingat" (SDD 4.3).
     *
     * @throws BookingRuleViolation
     */
    public function invoiceWaLink(Invoice $invoice): string
    {
        $invoice->loadMissing('booking.customer', 'booking.vehicle');
        $booking = $invoice->booking;

        return $this->buildWaLink($this->customerOf($booking), 'nota', [
            'plate' => $booking->vehicle->plate_number,
            'number' => $invoice->invoice_number,
            'link' => $this->invoiceUrl($invoice),
        ]);
    }

    // ---------------------------------------------------------------------------------------------
    // Catatan pesan (message_logs)
    // ---------------------------------------------------------------------------------------------

    /**
     * Siapkan pesan "selesai" untuk pesanan yang baru Selesai (listener BookingFinished, di luar transaksi).
     * Memanggil gateway: ManualWhatsApp menyiapkan draf (baris Siap), CloudApiWhatsApp (R3) langsung mengirim.
     *
     * IDEMPOTEN: bila catatan terakhir pesan ini masih Siap (belum dikirim), baris itu dipakai ulang. Bila
     * sudah Terkirim (Selesai kedua setelah mundur) atau Gagal, dibuat baris baru.
     *
     * @return MessageLog|null null bila pelanggan tidak dapat dihubungi (data dihapus atau nomor tidak valid)
     */
    public function notifyFinished(Booking $booking): ?MessageLog
    {
        $booking->loadMissing(['customer', 'vehicle']);

        return $this->prepare(
            $booking,
            MessageType::Selesai,
            fn (): WhatsAppMessage => $this->compose($booking->customer, MessageType::Selesai, $this->finishedVars($booking)),
        );
    }

    /**
     * Siapkan pesan pengingat (ReminderService::prepareDueReminders, tiap hari 09.00). Idempoten seperti
     * notifyFinished. Status pengingat (`reminders.status`) tidak diubah di sini.
     *
     * @return MessageLog|null null bila pelanggan tidak dapat dihubungi
     */
    public function notifyReminder(Reminder $reminder): ?MessageLog
    {
        $reminder->loadMissing('booking.customer', 'booking.service', 'booking.vehicle');
        $booking = $reminder->booking;

        return $this->prepare(
            $booking,
            MessageType::Pengingat,
            fn (): WhatsAppMessage => $this->compose($booking->customer, MessageType::Pengingat, $this->reminderVars($reminder)),
        );
    }

    /**
     * Catat bahwa Kasir mengirim pesan secara manual (tombol "Kirim WhatsApp" ditekan): baris Siap (atau Gagal)
     * menjadi Terkirim dengan `sent_at` sekarang. Bila baris sudah Terkirim ("Kirim ulang"), dibuat baris baru
     * berstatus Terkirim agar tiap pengiriman tercatat; baris baru itulah yang dikembalikan.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation catatan tidak ada lagi, atau saluran bukan tautan (pesan otomatis R3)
     */
    public function markSentManually(MessageLog $log, User $actor): MessageLog
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mengirim pesan WhatsApp.');

        return DB::transaction(function () use ($log): MessageLog {
            /** @var MessageLog|null $locked */
            $locked = MessageLog::query()->whereKey($log->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                throw new BookingRuleViolation('Catatan pesan tidak ditemukan atau sudah dihapus.');
            }

            if ($locked->channel !== MessageChannel::Tautan) {
                throw new BookingRuleViolation('Pesan otomatis tidak dapat ditandai terkirim secara manual.');
            }

            if ($locked->status === MessageStatus::Terkirim) {
                return MessageLog::query()->create([
                    'customer_id' => $locked->customer_id,
                    'booking_id' => $locked->booking_id,
                    'type' => $locked->type,
                    'channel' => $locked->channel,
                    'status' => MessageStatus::Terkirim,
                    'sent_at' => now(),
                ]);
            }

            $locked->update(['status' => MessageStatus::Terkirim, 'sent_at' => now()]);
            $log->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /**
     * Tombol "Kirim WhatsApp" di S6: pastikan pesan "selesai" tercatat lalu tandai Terkirim. Setelah ini
     * pengguna dialihkan ke finishedWaLink($booking). Hanya untuk pesanan berstatus Selesai.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation pesanan belum/tidak lagi Selesai, atau pelanggan tidak dapat dihubungi
     */
    public function markFinishedSent(Booking $booking, User $actor): MessageLog
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mengirim pesan WhatsApp.');

        // value() melewati cast model, jadi hasilnya sudah enum Stage.
        $current = Booking::query()->whereKey($booking->getKey())->value('stage');

        if ($current !== Stage::Selesai) {
            throw new BookingRuleViolation('Pesan selesai hanya dapat dikirim untuk pesanan berstatus Selesai.');
        }

        $log = $this->latestLog($booking, MessageType::Selesai) ?? $this->notifyFinished($booking);

        if ($log === null) {
            throw new BookingRuleViolation('Pesan tidak dapat dikirim: data pelanggan sudah dihapus atau nomor WhatsApp tidak valid.');
        }

        return $this->markSentManually($log, $actor);
    }

    /**
     * Tombol "Coba lagi" di S6 pada mode otomatis R3 (WA_MODE=api) ketika pengiriman sebelumnya Gagal (T-504).
     * Idempoten: bila catatan terakhir sudah Terkirim, tidak mengirim pesan ganda.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation bukan mode API, pesanan bukan Selesai, atau pelanggan tidak dapat dihubungi
     */
    public function retryFinishedApi(Booking $booking, User $actor): MessageLog
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mengirim ulang pesan WhatsApp.');

        if (! $this->isAutoMode()) {
            throw new BookingRuleViolation('Pengiriman ulang otomatis hanya berlaku pada mode WhatsApp API.');
        }

        $current = Booking::query()->whereKey($booking->getKey())->value('stage');

        if ($current !== Stage::Selesai) {
            throw new BookingRuleViolation('Pesan selesai hanya dapat dikirim untuk pesanan berstatus Selesai.');
        }

        $log = $this->notifyFinished($booking);

        if ($log === null) {
            throw new BookingRuleViolation('Pesan tidak dapat dikirim: data pelanggan sudah dihapus atau nomor WhatsApp tidak valid.');
        }

        return $log;
    }

    /**
     * Catatan terakhir pesan $type untuk pesanan (null bila belum ada). Untuk "Terkirim 10.42" di S6.
     */
    public function latestLog(Booking $booking, MessageType $type): ?MessageLog
    {
        return MessageLog::query()
            ->where('booking_id', $booking->id)
            ->where('type', $type->value)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Catatan terakhir pesan $type untuk banyak pesanan sekaligus (satu query; papan S6). Kunci = booking_id;
     * pesanan tanpa catatan tidak ada di hasil.
     *
     * @param  iterable<int>  $bookingIds
     * @return Collection<int, MessageLog>
     */
    public function latestLogs(iterable $bookingIds, MessageType $type): Collection
    {
        $ids = collect($bookingIds)->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return MessageLog::query()
            ->whereIn('booking_id', $ids)
            ->where('type', $type->value)
            ->orderBy('id')
            ->get()
            ->keyBy('booking_id'); // baris dengan id terbesar menimpa yang lama
    }

    // ---------------------------------------------------------------------------------------------

    /**
     * @param  Closure(): WhatsAppMessage  $makeMessage
     */
    private function prepare(Booking $booking, MessageType $type, Closure $makeMessage): ?MessageLog
    {
        $customer = $booking->customer;

        if (! $this->canReach($customer)) {
            return null;
        }

        return DB::transaction(function () use ($booking, $type, $makeMessage, $customer): MessageLog {
            // Kunci baris pesanan agar dua pemanggil bersamaan tidak membuat dua draf.
            $this->lockBooking($booking);

            $latest = $this->latestLog($booking, $type);

            if ($latest !== null && $latest->channel === $this->gateway->channel()) {
                // R1-R2: pakai ulang draf Siap yang belum diklik Kasir.
                if ($latest->status === MessageStatus::Siap) {
                    return $latest;
                }

                // R3 (FR-09.2): cegah pesan ganda bila pengiriman otomatis sudah Terkirim.
                if ($this->gateway->channel() === MessageChannel::Api && $latest->status === MessageStatus::Terkirim) {
                    return $latest;
                }
            }

            $delivery = $this->gateway->deliver($makeMessage());

            return MessageLog::query()->create([
                'customer_id' => $customer->id,
                'booking_id' => $booking->id,
                'type' => $type,
                'channel' => $this->gateway->channel(),
                'status' => $delivery->status,
                'sent_at' => $delivery->status === MessageStatus::Terkirim ? now() : null,
            ]);
        });
    }

    /**
     * @return array{plate: string, link: string}
     */
    private function finishedVars(Booking $booking): array
    {
        $booking->loadMissing('vehicle');

        return [
            'plate' => $booking->vehicle->plate_number,
            'link' => $this->trackingUrl($booking),
        ];
    }

    /**
     * @return array{plate: string, service: string, interval: string, link: string}
     */
    private function reminderVars(Reminder $reminder): array
    {
        $reminder->loadMissing('booking.vehicle', 'booking.service');
        $booking = $reminder->booking;

        $days = (int) ($booking->service->reminder_interval_days ?? 0);

        if ($days < 1) {
            // Layanan sudah tidak punya interval: perkirakan dari jarak jatuh tempo ke tanggal pesanan.
            $days = max(1, (int) $booking->end_at->copy()->startOfDay()->diffInDays($reminder->due_date->copy()->startOfDay()));
        }

        return [
            'plate' => $booking->vehicle->plate_number,
            'service' => $booking->service->name,
            'interval' => $this->intervalLabel($days),
            'link' => $this->bookingUrl(),
        ];
    }

    /**
     * Lama dalam bahasa sehari-hari: 365 hari = "1 tahun", 90 = "3 bulan", 14 = "2 minggu", selain itu "N hari".
     */
    private function intervalLabel(int $days): string
    {
        return match (true) {
            $days % 365 === 0 => intdiv($days, 365).' tahun',
            $days % 30 === 0 => intdiv($days, 30).' bulan',
            $days % 7 === 0 => intdiv($days, 7).' minggu',
            default => $days.' hari',
        };
    }

    private function customerOf(Booking $booking): Customer
    {
        $booking->loadMissing('customer');

        return $booking->customer;
    }

    /**
     * Pelanggan masih dapat dihubungi: data belum dianonimkan dan nomor WhatsApp valid.
     */
    private function canReach(Customer $customer): bool
    {
        return $customer->deleted_at === null && WhatsAppLink::isValidNumber($customer->whatsapp);
    }

    /**
     * @throws BookingRuleViolation
     */
    private function recipientNumber(Customer $customer): string
    {
        if (! $this->canReach($customer)) {
            throw new BookingRuleViolation('Pesan WhatsApp tidak dapat dibuat: data pelanggan sudah dihapus atau nomor WhatsApp tidak valid.');
        }

        return $customer->whatsapp;
    }

    /**
     * Nama depan untuk sapaan ("Halo Budi"): kata pertama nama pelanggan.
     */
    private function firstName(Customer $customer): string
    {
        $name = trim($customer->name);

        return $name === '' ? 'Pelanggan' : (explode(' ', $name, 2)[0]);
    }

    private function requireKasir(User $actor, string $message): void
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException($message);
        }
    }
}
