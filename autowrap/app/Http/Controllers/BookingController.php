<?php

namespace App\Http\Controllers;

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Exceptions\SlotTakenException;
use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\Service;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M3 Pemesanan Online (S2 Pemesanan, GET /booking/slots, POST /booking, S3 Konfirmasi).
 * Controller tipis: validasi, panggil Service, kembalikan view/redirect/JSON (SDD 6).
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly BookingService $bookings,
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * S2 Pemesanan Layanan (FR-01 s.d. FR-03).
     */
    public function create(Request $request): View
    {
        $services = Service::query()
            ->where('is_active', true)
            ->with('prices')
            ->orderBy('id')
            ->get();

        $now = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE);
        $today = $now->startOfDay();
        $maxAdvanceDays = $this->settings->maxAdvanceDays();
        $maxDate = $today->addDays($maxAdvanceDays);

        $quickDates = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $today->addDays($i);
            $quickDates[] = [
                'date' => $day->toDateString(),
                'day_name' => $day->locale('id')->isoFormat('ddd'),
                'day_number' => $day->format('j'),
                'month_short' => $day->locale('id')->isoFormat('MMM'),
                'label' => $day->locale('id')->isoFormat('ddd, D MMM'),
                'is_today' => $i === 0,
                'is_closed' => $this->settings->isClosedDay($day),
            ];
        }

        $serviceCatalog = $services->map(function (Service $service): array {
            $pricesBySize = [];
            foreach ($service->prices as $price) {
                $pricesBySize[$price->car_size->value] = (float) $price->price;
            }
            $minPrice = $pricesBySize !== [] ? min($pricesBySize) : 0.0;

            return [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
                'slots_needed' => TimeHelper::slotsNeeded($service->duration_minutes),
                'prices' => $pricesBySize,
                'min_price' => $minPrice,
            ];
        })->values()->all();

        $preselectedService = (int) old('service_id', $request->query('layanan', 0));
        $validServiceIds = array_column($serviceCatalog, 'id');
        if (! in_array($preselectedService, $validServiceIds, true)) {
            $preselectedService = $validServiceIds[0] ?? 0;
        }

        $preselectedSize = (string) old('car_size', CarSize::Sedang->value);
        if (! in_array($preselectedSize, CarSize::values(), true)) {
            $preselectedSize = CarSize::Sedang->value;
        }

        $defaultOpenDate = collect($quickDates)->firstWhere('is_closed', false)['date'] ?? $today->toDateString();
        $preselectedDate = (string) old('date', $defaultOpenDate);
        $preselectedTime = (string) old('time', '');

        return view('public.booking', [
            'services' => $services,
            'serviceCatalog' => $serviceCatalog,
            'carSizes' => CarSize::cases(),
            'quickDates' => $quickDates,
            'minDate' => $today->toDateString(),
            'maxDate' => $maxDate->toDateString(),
            'maxAdvanceDays' => $maxAdvanceDays,
            'preselectedService' => $preselectedService,
            'preselectedSize' => $preselectedSize,
            'preselectedDate' => $preselectedDate,
            'preselectedTime' => $preselectedTime,
            'openTime' => $this->settings->openTime(),
            'closeTime' => $this->settings->closeTime(),
            'whatsapp' => $this->settings->whatsapp(),
        ]);
    }

    /**
     * Endpoint JSON daftar jam kosong per tanggal (T-108, FR-02).
     */
    public function slots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'car_size' => ['required', 'string', 'in:'.implode(',', CarSize::values())],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $service = Service::query()
            ->where('is_active', true)
            ->with('prices')
            ->find($validated['service_id']);

        if ($service === null) {
            return response()->json([
                'message' => 'Layanan tidak ditemukan atau tidak aktif.',
            ], 404);
        }

        $carSize = CarSize::from($validated['car_size']);
        $date = CarbonImmutable::parse($validated['date'], TimeHelper::TIMEZONE)->startOfDay();
        $today = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
        $maxDay = $today->addDays($this->settings->maxAdvanceDays());

        $isOutOfRange = $date->lessThan($today) || $date->greaterThan($maxDay);
        $isClosed = ! $isOutOfRange && $this->settings->isClosedDay($date);

        $allSlots = ($isOutOfRange || $isClosed)
            ? []
            : $this->availability->getAvailableSlots($service, $carSize, $date);

        // Jam lewat hari ini tidak ditampilkan di rel slot pelanggan (04-UIUX-FLOW 4 F1).
        $visibleSlots = array_values(array_filter(
            $allSlots,
            static fn (array $slot): bool => ! $slot['is_past'],
        ));

        $hasAvailable = collect($visibleSlots)->contains('available', true);
        $nextAvailable = (! $isOutOfRange && ! $hasAvailable)
            ? $this->availability->nextAvailableSlotAfter($service, $carSize, $date)
            : null;

        if ($nextAvailable !== null) {
            $nextDate = CarbonImmutable::parse($nextAvailable['date'], TimeHelper::TIMEZONE);
            $nextAvailable['label'] = $nextDate->locale('id')->isoFormat('ddd D MMM').' '.str_replace(':', '.', $nextAvailable['time']);
        }

        $priceRow = $service->prices->firstWhere('car_size', $carSize);

        return response()->json([
            'date' => $date->toDateString(),
            'is_closed' => $isClosed,
            'is_out_of_range' => $isOutOfRange,
            'all_full' => ! $isClosed && ! $isOutOfRange && ! $hasAvailable,
            'duration_minutes' => $service->duration_minutes,
            'slots_needed' => TimeHelper::slotsNeeded($service->duration_minutes),
            'price' => $priceRow !== null ? (float) $priceRow->price : null,
            'slots' => $visibleSlots,
            'next_available' => $nextAvailable,
        ]);
    }

    /**
     * Simpan pesanan online (FR-01.6, FR-03.1, FR-03.2).
     */
    public function store(BookingRequest $request): RedirectResponse
    {
        try {
            $booking = $this->bookings->createBooking(
                data: $request->validated(),
                source: BookingSource::Online,
            );
        } catch (SlotTakenException $e) {
            return redirect()
                ->route('booking.create')
                ->withInput($request->except('time'))
                ->with('slot_taken', [
                    'requested_time' => $e->requestedTime,
                    'nearest_slots' => $e->nearestSlots,
                ]);
        }

        // Simpan kode booking di sesi agar halaman konfirmasi hanya bisa diakses pemesan (SDD 3.7).
        $confirmedCodes = (array) $request->session()->get('confirmed_booking_codes', []);
        if (! in_array($booking->booking_code, $confirmedCodes, true)) {
            $confirmedCodes[] = $booking->booking_code;
            $request->session()->put('confirmed_booking_codes', $confirmedCodes);
        }

        return redirect()->route('booking.konfirmasi', ['kode' => $booking->booking_code]);
    }

    /**
     * S3 Konfirmasi Pemesanan (FR-01.6). Hanya tampil untuk pesanan yang baru dibuat di sesi ini.
     */
    public function confirmation(Request $request, string $kode): View
    {
        $confirmedCodes = (array) $request->session()->get('confirmed_booking_codes', []);
        abort_unless(in_array($kode, $confirmedCodes, true), 404);

        $booking = Booking::query()
            ->where('booking_code', $kode)
            ->with(['customer', 'vehicle', 'service', 'workArea', 'slots'])
            ->firstOrFail();

        $statusUrl = route('status.show', ['trackingToken' => $booking->tracking_token]);
        $startLocal = CarbonImmutable::instance($booking->start_at)->setTimezone(TimeHelper::TIMEZONE);
        $endLocal = CarbonImmutable::instance($booking->end_at)->setTimezone(TimeHelper::TIMEZONE);

        $saveWaText = sprintf(
            'Pesanan %s (%s) — %s %s-%s. Pantau status: %s',
            $booking->booking_code,
            $booking->vehicle->plate_number,
            $startLocal->locale('id')->isoFormat('ddd, D MMM YYYY'),
            $startLocal->format('H.i'),
            $endLocal->format('H.i'),
            $statusUrl,
        );

        $saveToOwnWaUrl = 'https://wa.me/'.$booking->customer->whatsapp.'?text='.rawurlencode($saveWaText);
        $businessWa = $this->settings->whatsapp();
        $contactCashierUrl = $businessWa !== ''
            ? 'https://wa.me/'.$businessWa.'?text='.rawurlencode('Halo 317 Autowrap, saya ingin menanyakan pesanan '.$booking->booking_code.'.')
            : null;

        return view('public.confirmation', [
            'booking' => $booking,
            'startLocal' => $startLocal,
            'endLocal' => $endLocal,
            'slotCount' => max(1, $booking->slots->count()),
            'statusUrl' => $statusUrl,
            'saveToOwnWaUrl' => $saveToOwnWaUrl,
            'businessWhatsapp' => $businessWa,
            'contactCashierUrl' => $contactCashierUrl,
        ]);
    }
}
