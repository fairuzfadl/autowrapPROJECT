<?php

namespace App\Http\Presenters;

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingPhoto;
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

        return $bookings
            ->map(fn (Booking $booking): array => $this->row($booking, $withAfterPhoto->has($booking->id)))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Booking $booking, bool $hasAfterPhoto): array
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
                'reschedule' => route('kasir.pesanan.show', ['booking' => $booking, 'buka' => 'ubah-jam']),
                'area' => route('kasir.pesanan.show', ['booking' => $booking, 'buka' => 'pindah-area']),
            ],
        ];
    }
}
