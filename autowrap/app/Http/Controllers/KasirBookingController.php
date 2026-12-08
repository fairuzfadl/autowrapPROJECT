<?php

namespace App\Http\Controllers;

use App\Enums\PhotoType;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\QueueRowPresenter;
use App\Http\Presenters\StageActions;
use App\Http\Requests\AssignTechnicianRequest;
use App\Http\Requests\CancelBookingRequest;
use App\Http\Requests\MoveAreaRequest;
use App\Http\Requests\RescheduleRequest;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\PhotoService;
use App\Services\QueueService;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S11 Detail pesanan (kasir) dan aksi atas satu pesanan: tugaskan teknisi, ubah jam, pindah area, batalkan
 * (FR-04.2 s.d. FR-04.4, FR-07.2). Semua aksi hanya Kasir; aturan ada di Service.
 */
class KasirBookingController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(
        private readonly QueueService $queue,
        private readonly BookingService $bookings,
        private readonly AvailabilityService $availability,
        private readonly PhotoService $photos,
        private readonly BusinessSettings $settings,
        private readonly QueueRowPresenter $presenter,
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
    ) {}

    public function show(Request $request, Booking $booking): View
    {
        $booking->load(['customer', 'vehicle', 'service', 'workArea', 'technician', 'creator']);

        $photos = $this->photos->photosFor($booking);
        $hasAfterPhoto = $photos->contains(fn ($photo): bool => $photo->type === PhotoType::Sesudah);
        $stage = $booking->stage;
        $now = LocalTime::now();

        $railDate = $this->railDate($request, $booking, $now);
        $railSlots = StageActions::canReschedule($stage)
            ? $this->availability->getAvailableSlots(
                $this->railService($booking),
                $booking->car_size,
                $railDate,
                $booking->id,
            )
            : [];

        $freeAreas = StageActions::canMoveArea($stage)
            ? $this->availability
                ->freeAreas($booking->start_at, $booking->end_at, $booking->id)
                ->reject(fn (WorkArea $area): bool => $area->id === (int) $booking->work_area_id)
                ->values()
            : collect();

        $open = $request->query('buka');
        $invoice = $this->invoices->findForBooking($booking);

        return view('kasir.pesanan', [
            'booking' => $booking,
            'ctx' => $this->presenter->context($booking, $hasAfterPhoto),
            'late' => $this->queue->isLate($booking),
            'history' => $this->queue->history($booking, $request->user()),
            'photosByType' => [
                PhotoType::Sebelum->value => $photos->where('type', PhotoType::Sebelum)->values(),
                PhotoType::Sesudah->value => $photos->where('type', PhotoType::Sesudah)->values(),
            ],
            'hasAfterPhoto' => $hasAfterPhoto,
            'technicians' => User::query()
                ->where('role', 'teknisi')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'railDate' => $railDate,
            'railSlots' => $railSlots,
            'minDate' => $now->toDateString(),
            'maxDate' => $now->startOfDay()->addDays($this->settings->maxAdvanceDays())->toDateString(),
            'freeAreas' => $freeAreas,
            'invoice' => $invoice,
            'balance' => $invoice === null ? null : $this->payments->balance($invoice),
            'userName' => $request->user()->name,
            'dayLabel' => LocalTime::dayLong($booking->start_at),
            'timeRange' => LocalTime::range($booking->start_at, $booking->end_at),
            'openDialog' => is_string($open) && in_array($open, ['tugaskan', 'ubah-jam', 'pindah-area', 'mundur', 'batalkan'], true) ? $open : null,
        ]);
    }

    public function technician(AssignTechnicianRequest $request, Booking $booking): RedirectResponse
    {
        $back = $this->boardOrDetail($request, $booking);

        return $this->guarded($back, function () use ($request, $booking, $back): RedirectResponse {
            $updated = $this->queue->assignTechnician($booking, $request->technicianId(), $request->user());
            $updated->loadMissing(['vehicle', 'technician']);

            $message = $updated->technician === null
                ? $updated->vehicle->plate_number.' belum punya teknisi.'
                : $updated->vehicle->plate_number.' ditugaskan ke '.$updated->technician->name.'.';

            return redirect($back)->with('ok', $message)->with('flash_row', $booking->id);
        }, dialog: 'tugaskan');
    }

    public function schedule(RescheduleRequest $request, Booking $booking): RedirectResponse
    {
        $back = route('kasir.pesanan.show', $booking);

        return $this->guarded($back, function () use ($request, $booking, $back): RedirectResponse {
            $updated = $this->bookings->reschedule($booking, $request->newStart(), $request->user());
            $updated->loadMissing(['workArea']);

            return redirect($back)
                ->with('ok', sprintf(
                    'Jam diubah menjadi %s, %s di area %s.',
                    LocalTime::dayShort($updated->start_at),
                    LocalTime::range($updated->start_at, $updated->end_at),
                    $updated->workArea->name,
                ));
        }, dialog: 'ubah-jam', context: 'reschedule');
    }

    public function area(MoveAreaRequest $request, Booking $booking): RedirectResponse
    {
        $back = route('kasir.pesanan.show', $booking);

        return $this->guarded($back, function () use ($request, $booking, $back): RedirectResponse {
            $updated = $this->bookings->moveArea($booking, (int) $request->input('work_area_id'), $request->user());
            $updated->loadMissing(['workArea']);

            return redirect($back)->with('ok', 'Pesanan dipindah ke area '.$updated->workArea->name.'.');
        }, dialog: 'pindah-area');
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): RedirectResponse
    {
        $back = $this->boardOrDetail($request, $booking);

        return $this->guarded($back, function () use ($request, $booking): RedirectResponse {
            $cancelled = $this->bookings->cancel($booking, (string) $request->input('reason'), $request->user());
            $cancelled->loadMissing(['vehicle']);

            return redirect(route('kasir.antrean'))
                ->with('ok', 'Pesanan '.$cancelled->vehicle->plate_number.' dibatalkan. Jamnya dibuka kembali.');
        }, dialog: 'batalkan');
    }

    /**
     * Aksi dari papan kembali ke papan; aksi dari halaman detail kembali ke detail (`from=detail`).
     */
    private function boardOrDetail(Request $request, Booking $booking): string
    {
        return $request->input('from') === 'detail'
            ? route('kasir.pesanan.show', $booking)
            : route('kasir.antrean').'#baris-'.$booking->id;
    }

    /**
     * Tanggal rel slot "Ubah jam": pilihan terakhir bila ditolak, lalu `tanggal` di URL, lalu tanggal pesanan.
     */
    private function railDate(Request $request, Booking $booking, CarbonImmutable $now): string
    {
        $candidate = old('date', $request->query('tanggal'));

        if (is_string($candidate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate) === 1) {
            return $candidate;
        }

        $day = LocalTime::at($booking->start_at)->startOfDay();

        return $day->lessThan($now->startOfDay()) ? $now->toDateString() : $day->toDateString();
    }

    /**
     * Rel slot memakai durasi PESANAN (bukan durasi layanan terkini), sama seperti BookingService::reschedule.
     */
    private function railService(Booking $booking): Service
    {
        $probe = $booking->service->replicate();
        $probe->duration_minutes = max(
            TimeHelper::SLOT_MINUTES,
            intdiv($booking->end_at->getTimestamp() - $booking->start_at->getTimestamp(), 60),
        );

        return $probe;
    }
}
