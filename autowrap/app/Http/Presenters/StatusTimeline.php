<?php

namespace App\Http\Presenters;

use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingStageLog;
use Illuminate\Support\Collection;

/**
 * Linimasa 5 tahap untuk S4 (status pelanggan). Waktu tiap tahap diambil dari stage log: kejadian TERAKHIR masuk
 * ke tahap itu, sehingga pesanan yang pernah dimundurkan tidak menampilkan jam tahap yang kini belum dicapai.
 */
final class StatusTimeline
{
    /**
     * @param  Collection<int, BookingStageLog>  $logs  urut waktu naik
     * @return list<array{key: string, label: string, state: string, time: ?string, note: ?string}>
     */
    public static function steps(Booking $booking, Collection $logs): array
    {
        $flow = Stage::flow();
        $currentIndex = array_search($booking->stage, $flow, true);
        $allDone = $booking->stage === Stage::Diambil;

        $steps = [];
        foreach ($flow as $index => $step) {
            $state = match (true) {
                $currentIndex === false => 'upcoming',
                $allDone || $index < $currentIndex => 'done',
                $index === $currentIndex => 'current',
                default => 'upcoming',
            };

            $time = null;
            if ($state !== 'upcoming') {
                $entered = $logs->filter(fn (BookingStageLog $log): bool => $log->to_stage === $step)->last();
                $time = $entered !== null
                    ? LocalTime::clock($entered->changed_at)
                    : ($step === Stage::Menunggu ? LocalTime::clock($booking->created_at) : null);
            }

            $steps[] = [
                'key' => $step->value,
                'label' => $step->label(),
                'state' => $state,
                'time' => $time,
                'note' => $state === 'current' ? self::currentNote($step) : null,
            ];
        }

        return $steps;
    }

    private static function currentNote(Stage $step): string
    {
        return match ($step) {
            Stage::Selesai => 'Siap diambil',
            default => 'Sedang berlangsung',
        };
    }
}
