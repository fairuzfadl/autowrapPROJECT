<?php

namespace App\Http\Controllers;

use App\Enums\PhotoType;
use App\Enums\Role;
use App\Enums\Stage;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Presenters\StageActions;
use App\Http\Requests\StageRequest;
use App\Models\Booking;
use App\Services\PhotoService;
use App\Services\QueueService;
use Illuminate\Http\RedirectResponse;

/**
 * PATCH /bookings/{booking}/stage (FR-07.1, FR-07.3): maju satu tahap (Kasir dan Teknisi) atau mundur dengan alasan (Kasir).
 *
 * Teknisi yang melanggar aturan (pesanan orang lain, Selesai atau Diambil) memicu StageTransitionNotAllowed,
 * yang dijawab 403 oleh Laravel dengan pesannya (TC-04, TC-05). Tahap yang sudah berubah dari layar pengguna
 * (`expected_from`) menjadi BookingRuleViolation: pesan di halaman asal, tidak ada loncatan dua tahap.
 */
class BookingStageController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(
        private readonly QueueService $queue,
        private readonly PhotoService $photos,
    ) {}

    public function update(StageRequest $request, Booking $booking): RedirectResponse
    {
        $back = $this->backUrl($request, $booking);

        return $this->guarded($back, function () use ($request, $booking, $back): RedirectResponse {
            $actor = $request->user();
            $expected = $request->expectedFrom();

            if ($request->isAdvance()) {
                return $this->advance($request, $booking, $back, $expected);
            }

            $moved = $this->queue->rollbackStage($booking, (string) $request->input('reason'), $actor, $expected);
            $moved->loadMissing('vehicle');

            return redirect($back)
                ->with('ok', $moved->vehicle->plate_number.' dikembalikan ke '.$moved->stage->label().'.')
                ->with('flash_row', $booking->id);
        });
    }

    private function advance(StageRequest $request, Booking $booking, string $back, ?Stage $expected): RedirectResponse
    {
        $actor = $request->user();
        $current = $booking->stage;

        // Peringatan foto sesudah (UC-13) hanya untuk tahap yang dilihat pengguna, dan hanya bagi teknisi pemilik tugas;
        // layar basi dan teknisi lain dibiarkan ditolak service (409 atau 403) tanpa peringatan lebih dulu.
        $screenIsCurrent = $expected === null || $expected === $current;
        $ownsTask = $actor->role !== Role::Teknisi || (int) $booking->technician_id === $actor->id;
        if (
            $screenIsCurrent
            && $ownsTask
            && ! $request->boolean('confirm_no_after_photo')
            && StageActions::warnsAboutAfterPhoto($current, $actor->role, $this->photos->hasPhoto($booking, PhotoType::Sesudah))
        ) {
            $booking->loadMissing('vehicle');

            return redirect($back)->with('confirm_after_photo', [
                'booking' => $booking->id,
                'plate' => $booking->vehicle->plate_number,
                'question' => StageActions::afterPhotoQuestion($current),
                'expected_from' => $current->value,
                'label' => StageActions::advanceLabel($current),
                'url' => route('bookings.stage', $booking),
                'from' => $request->input('from'),
            ]);
        }

        $moved = $this->queue->advanceStage($booking, $actor, $expected);
        $moved->loadMissing('vehicle');

        return redirect($back)
            ->with('ok', $moved->vehicle->plate_number.' sekarang '.$moved->stage->label().'.')
            ->with('flash_row', $booking->id);
    }

    private function backUrl(StageRequest $request, Booking $booking): string
    {
        if ($request->user()->role === Role::Teknisi) {
            return route('teknisi.tugas').'#tugas-'.$booking->id;
        }

        return $request->input('from') === 'detail'
            ? route('kasir.pesanan.show', $booking)
            : route('kasir.antrean').'#baris-'.$booking->id;
    }
}
