<?php

namespace App\Http\Presenters;

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\MessageLog;
use App\Services\NotificationService;
use App\Support\WhatsAppLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Mengubah pesanan papan antrean (QueueService::todayBoard) menjadi baris tampilan S6.
 * Semua yang dibutuhkan Blade dan menu aksi ada di array, sehingga view tidak menyentuh model.
 */
final class QueueRowPresenter
{
    /**
     * @param  Collection<int, Booking>  $bookings  hasil QueueService::todayBoard (membawa is_late)
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $bookings): array
    {
        $withAfterPhoto = BookingPhoto::query()
            ->whereIn('booking_id', $bookings->modelKeys())
            ->where('type', PhotoType::Sesudah->value)
            ->distinct()
            ->pluck('booking_id')
            ->flip();

        // Satu query untuk seluruh papan: catatan pesan "selesai" terakhir tiap pesanan Selesai, bukan satu per baris.
        $finishedIds = $bookings->filter(fn (Booking $booking): bool => $booking->stage === Stage::Selesai)->modelKeys();
        $finishedLogs = $finishedIds === []
            ? collect()
            : app(NotificationService::class)->latestLogs($finishedIds, MessageType::Selesai);

        return $bookings
            ->map(fn (Booking $booking): array => $this->row($booking, $withAfterPhoto->has($booking->id), $finishedLogs->get($booking->id)))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Booking $booking, bool $hasAfterPhoto, ?MessageLog $finishedLog = null): array
    {
        $stage = $booking->stage;

        return [
            'id' => $booking->id,
            'code' => $booking->booking_code,
            'plate' => $booking->vehicle->plate_number,
            'service' => $booking->service->name,
            'size' => $booking->car_size->label(),
            'start' => LocalTime::clock($booking->start_at),
            'end' => LocalTime::clock($booking->end_at),
            'area' => $booking->workArea->name,
            'technician' => $booking->technician?->name,
            'technician_short' => $booking->technician === null ? null : Str::before($booking->technician->name, ' '),
            'stage' => $stage->value,
            'stage_label' => $stage->label(),
            'late' => (bool) $booking->getAttribute('is_late'),
            'advance_label' => StageActions::advanceLabel($stage),
            'warn_after_photo' => StageActions::warnsAboutAfterPhoto($stage, auth()->user()->role, $hasAfterPhoto),
            'ctx' => $this->context($booking, $hasAfterPhoto),
            'wa' => $this->whatsapp($booking, $finishedLog),
        ];
    }

    /**
     * Status/tombol WhatsApp baris Selesai (FR-09.1 & FR-09.2, T-306, T-504):
     *  - mode 'manual' (R1-R2): tombol "Kirim WhatsApp" / "Terkirim HH.MM · Kirim ulang"
     *  - mode 'api'    (R3)   : "WhatsApp terkirim otomatis HH.MM" / "Gagal kirim · Coba lagi" / "Mengirim..."
     * Null untuk tahap lain. Tautan wa.me sengaja tidak ada di sini: server membuatnya saat tombol ditekan.
     *
     * @return array{mode: string, url: string, reachable: bool, sent: bool, failed: bool, sent_at: string|null}|null
     */
    private function whatsapp(Booking $booking, ?MessageLog $log): ?array
    {
        if ($booking->stage !== Stage::Selesai) {
            return null;
        }

        $customer = $booking->customer;
        $mode = config('whatsapp.mode') === 'api' ? 'api' : 'manual';
        $sent = $log !== null && $log->status === MessageStatus::Terkirim;
        $failed = $mode === 'api' && $log !== null && $log->status === MessageStatus::Gagal;

        return [
            'mode' => $mode,
            'url' => route('bookings.whatsapp', $booking),
            'reachable' => $customer->deleted_at === null && WhatsAppLink::isValidNumber($customer->whatsapp),
            'sent' => $sent,
            'failed' => $failed,
            'sent_at' => $sent && $log->sent_at !== null ? LocalTime::clock($log->sent_at) : null,
        ];
    }

    /**
     * Data untuk menu ⋯ dan dialog papan: apa yang boleh, ke mana formulir dikirim.
     *
     * @return array<string, mixed>
     */
    public function context(Booking $booking, bool $hasAfterPhoto): array
    {
        $stage = $booking->stage;

        return [
            'id' => $booking->id,
            'plate' => $booking->vehicle->plate_number,
            'stage' => $stage->value,
            'stageLabel' => $stage->label(),
            'technicianId' => $booking->technician_id,
            'canAssign' => StageActions::canAssign($stage),
            'canReschedule' => StageActions::canReschedule($stage),
            'canMoveArea' => StageActions::canMoveArea($stage),
            'canRollback' => StageActions::canRollback($stage),
            'canCancel' => StageActions::canCancel($stage),
            'rollbackTo' => $stage->previous()?->label(),
            'rollbackFromSelesai' => $stage === Stage::Selesai,
            'warnAfterPhoto' => StageActions::warnsAboutAfterPhoto($stage, auth()->user()->role, $hasAfterPhoto),
            'afterPhotoQuestion' => StageActions::afterPhotoQuestion($stage),
            'urls' => [
                'stage' => route('bookings.stage', $booking),
                'technician' => route('bookings.technician', $booking),
                'cancel' => route('bookings.cancel', $booking),
                'detail' => route('kasir.pesanan.show', $booking),
                'invoice' => route('kasir.nota.show', $booking),
                'reschedule' => route('kasir.pesanan.show', ['booking' => $booking, 'buka' => 'ubah-jam']),
                'area' => route('kasir.pesanan.show', ['booking' => $booking, 'buka' => 'pindah-area']),
            ],
        ];
    }
}
