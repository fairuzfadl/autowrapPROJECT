<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\Stage;
use App\Exceptions\SlotTakenException;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\BookingStageLog;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Models\WorkArea;
use App\Support\BookingCodeGenerator;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use App\Support\TokenGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M3 Pemesanan: pembuatan pesanan dalam transaksi + penguncian work_areas (FR-01.6, FR-03.1).
 */
class BookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly CustomerService $customers,
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * Buat pesanan baru (online atau walk-in) dengan pencegahan bentrok di level transaksi dan UNIQUE.
     *
     * @param  array{
     *     service_id: int|string,
     *     car_size: CarSize|string,
     *     date: string,
     *     time: string,
     *     name: string,
     *     whatsapp: string,
     *     plate_number: string,
     *     consent_data?: bool,
     *     consent_reminder?: bool
     * }  $data
     *
     * @throws SlotTakenException
     * @throws ValidationException
     */
    public function createBooking(
        array $data,
        BookingSource $source = BookingSource::Online,
        ?User $actor = null,
    ): Booking {
        $service = Service::query()
            ->where('is_active', true)
            ->find((int) $data['service_id']);

        if ($service === null) {
            throw ValidationException::withMessages([
                'service_id' => 'Layanan yang dipilih tidak tersedia.',
            ]);
        }

        $carSize = $data['car_size'] instanceof CarSize
            ? $data['car_size']
            : CarSize::tryFrom((string) $data['car_size']);

        if ($carSize === null) {
            throw ValidationException::withMessages([
                'car_size' => 'Pilih ukuran mobil yang tersedia.',
            ]);
        }

        $servicePrice = ServicePrice::query()
            ->where('service_id', $service->id)
            ->where('car_size', $carSize->value)
            ->first();

        if ($servicePrice === null) {
            throw ValidationException::withMessages([
                'car_size' => 'Harga layanan untuk ukuran mobil ini belum diatur.',
            ]);
        }

        $consentData = (bool) ($data['consent_data'] ?? false);
        $consentReminder = (bool) ($data['consent_reminder'] ?? false);

        if ($source === BookingSource::Online && ! $consentData) {
            throw ValidationException::withMessages([
                'consent_data' => 'Centang persetujuan penggunaan data pribadi untuk melanjutkan pemesanan.',
            ]);
        }

        $startAt = CarbonImmutable::parse($data['date'].' '.$data['time'], TimeHelper::TIMEZONE);
        $endAt = $startAt->addMinutes($service->duration_minutes);
        $now = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE);
        $today = $now->startOfDay();
        $maxDay = $today->addDays($this->settings->maxAdvanceDays());

        if ($startAt->startOfDay()->lessThan($today)) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal pemesanan tidak boleh di masa lalu.',
            ]);
        }

        if ($startAt->startOfDay()->greaterThan($maxDay)) {
            throw ValidationException::withMessages([
                'date' => 'Pemesanan paling jauh '.$this->settings->maxAdvanceDays().' hari ke depan.',
            ]);
        }

        if ($this->settings->isClosedDay($startAt)) {
            throw ValidationException::withMessages([
                'date' => 'Bengkel tutup pada tanggal tersebut. Pilih tanggal lain.',
            ]);
        }

        $openAt = $this->settings->openAt($startAt);
        $closeAt = $this->settings->closeAt($startAt);

        if ($startAt->lessThan($openAt) || $endAt->greaterThan($closeAt)) {
            throw ValidationException::withMessages([
                'time' => 'Jam yang dipilih membuat layanan selesai melewati jam tutup ('.$this->settings->closeTime().').',
            ]);
        }

        if ($source === BookingSource::Online && $startAt->lessThanOrEqualTo($now)) {
            throw ValidationException::withMessages([
                'time' => 'Jam yang dipilih sudah lewat. Pilih jam lain.',
            ]);
        }

        $slots = TimeHelper::slotsBetween($startAt, $endAt);
        if ($slots === []) {
            throw ValidationException::withMessages([
                'time' => 'Durasi layanan tidak valid.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $service,
                $servicePrice,
                $carSize,
                $source,
                $actor,
                $data,
                $consentData,
                $consentReminder,
                $startAt,
                $endAt,
                $slots,
            ): Booking {
                // Kunci seluruh work_areas aktif (<= 6 baris) untuk mencegah balapan antar permintaan paralel.
                WorkArea::query()
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $area = $this->availability->findFreeArea($startAt, $endAt);

                if ($area === null) {
                    throw new SlotTakenException(requestedTime: $startAt->format('H:i'));
                }

                $customerData = $this->customers->findOrCreate(
                    name: (string) $data['name'],
                    whatsapp: (string) $data['whatsapp'],
                    plate: (string) $data['plate_number'],
                    consentData: $consentData,
                    consentReminder: $consentReminder,
                );

                /** @var Booking $booking */
                $booking = Booking::query()->create([
                    'booking_code' => BookingCodeGenerator::next($startAt),
                    'tracking_token' => TokenGenerator::make32(),
                    'customer_id' => $customerData['customer']->id,
                    'vehicle_id' => $customerData['vehicle']->id,
                    'service_id' => $service->id,
                    'work_area_id' => $area->id,
                    'technician_id' => null,
                    'car_size' => $carSize,
                    'source' => $source,
                    'price' => $servicePrice->price, // Salin harga saat dipesan (TC-14)
                    'start_at' => $startAt,
                    'end_at' => $endAt,
                    'stage' => Stage::Menunggu,
                    'created_by' => $actor?->id,
                ]);

                foreach ($slots as $slotTime) {
                    BookingSlot::query()->create([
                        'booking_id' => $booking->id,
                        'work_area_id' => $area->id,
                        'slot_start' => $slotTime,
                    ]);
                }

                BookingStageLog::query()->create([
                    'booking_id' => $booking->id,
                    'from_stage' => null,
                    'to_stage' => Stage::Menunggu,
                    'changed_by' => $actor?->id,
                    'reason' => null,
                    'changed_at' => now(),
                ]);

                return $booking->load(['customer', 'vehicle', 'service', 'workArea', 'slots']);
            });
        } catch (SlotTakenException $e) {
            throw new SlotTakenException(
                nearestSlots: $this->availability->nearestSlots($service, $carSize, $startAt, 3),
                requestedTime: $startAt->format('H:i'),
                previous: $e,
            );
        } catch (QueryException $e) {
            if ($this->isDuplicateSlotError($e)) {
                throw new SlotTakenException(
                    nearestSlots: $this->availability->nearestSlots($service, $carSize, $startAt, 3),
                    requestedTime: $startAt->format('H:i'),
                    previous: $e,
                );
            }

            throw $e;
        }
    }

    private function isDuplicateSlotError(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000' && $driverCode === 1062
            && str_contains(strtolower($e->getMessage()), 'booking_slots');
    }
}
