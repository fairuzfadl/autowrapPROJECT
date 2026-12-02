<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Presenters\LocalTime;
use App\Http\Requests\WalkInRequest;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;

/**
 * S10 Walk-in (FR-04.1, UC-08). Empat isian wajib; jam otomatis = slot berikutnya kecuali kasir memilih jam lain.
 */
class WalkInController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(
        private readonly BookingService $bookings,
    ) {}

    public function store(WalkInRequest $request): RedirectResponse
    {
        $board = route('kasir.antrean');

        return $this->guarded($board, function () use ($request, $board): RedirectResponse {
            $data = $request->validated();
            $data['time'] = ($data['time'] ?? null) ?: null;

            $booking = $this->bookings->createWalkIn($data, $request->user());
            $booking->loadMissing(['vehicle', 'workArea']);

            $message = sprintf(
                'Walk-in %s dicatat. Mulai %s di area %s.',
                $booking->vehicle->plate_number,
                LocalTime::clock($booking->start_at),
                $booking->workArea->name,
            );

            return redirect($board.'#baris-'.$booking->id)
                ->with('ok', $message)
                ->with('flash_row', $booking->id);
        }, dialog: 'walk-in', context: 'walkin');
    }
}
