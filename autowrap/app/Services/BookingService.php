<?php

namespace App\Services;

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\SlotTakenException;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\BookingStageLog;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\Concerns\GuardsBookingMutations;
use App\Support\BookingCodeGenerator;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use App\Support\TokenGenerator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * M3 Pemesanan: pembuatan pesanan, walk-in, ubah jam, pindah area, dan pembatalan.
 * Semua perubahan jadwal berjalan dalam transaksi dengan penguncian `work_areas` (urutan kunci
 * SELALU: work_areas lalu baris pesanan) dan UNIQUE (work_area_id, slot_start) sebagai jaring
 * pengaman (FR-01.6, FR-03.1, FR-04).
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - SlotTakenException     jam/area bentrok; `message` siap tampil, `nearestSlots` bisa kosong
 *  - ValidationException    isian salah (kunci: date, time, reason, work_area_id, whatsapp, ...)
 *  - BookingRuleViolation   tahap pesanan tidak mengizinkan aksi (409)
 *  - AuthorizationException pelaku bukan Kasir (403)
 */
class BookingService
{
    use GuardsBookingMutations;

    /** Tahap yang masih boleh pindah area (pesanan sedang berjalan). */
    private const MOVABLE_STAGES = [Stage::Menunggu, Stage::Dikerjakan, Stage::Qc];

    /** Konteks pesan SlotTakenException. */
    private const CONTEXT_WALKIN = 'walkin';

    private const CONTEXT_RESCHEDULE = 'reschedule';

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
        $service = $this->resolveService($data['service_id'] ?? null);
        $carSize = $this->resolveCarSize($data['car_size'] ?? null);
        $servicePrice = $this->resolvePrice($service, $carSize);

        $consentData = (bool) ($data['consent_data'] ?? false);
        $consentReminder = (bool) ($data['consent_reminder'] ?? false);

        if ($source === BookingSource::Online && ! $consentData) {
            throw ValidationException::withMessages([
                'consent_data' => 'Centang persetujuan penggunaan data pribadi untuk melanjutkan pemesanan.',
            ]);
        }

        $startAt = CarbonImmutable::parse($data['date'].' '.$data['time'], TimeHelper::TIMEZONE);
        $endAt = $startAt->addMinutes($service->duration_minutes);

        $this->assertWindowAllowed($startAt, $endAt, requireFuture: $source === BookingSource::Online);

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
                $this->lockActiveAreas();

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

                $this->insertSlots($booking, $area->id, $slots);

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
            throw $this->slotTaken($service, $carSize, $startAt, $e);
        } catch (QueryException $e) {
            if ($this->isDuplicateSlotError($e)) {
                throw $this->slotTaken($service, $carSize, $startAt, $e);
            }

            throw $e;
        }
    }

    /**
     * Catat pesanan walk-in oleh Kasir (FR-04.1, NFR-01, TC-15).
     *
     * Jam mulai = slot 30 menit berikutnya (TimeHelper::roundUpToSlot) atau jam buka bila pelanggan
     * datang sebelum buka. Kasir boleh memilih jam lain lewat `time` (mis. salah satu saran saat penuh).
     * Validasi kapasitas, penguncian, dan jaring UNIQUE sama dengan pemesanan online (createBooking).
     * Persetujuan data tidak wajib karena dicatat tatap muka; `consent_data` / `consent_reminder`
     * hanya diteruskan bila dikirim. Nama opsional: pelanggan lama dikenali dari nomor WhatsApp dan
     * namanya dipertahankan; pelanggan baru tanpa nama diberi nama "Pelanggan" (CustomerService).
     *
     * @param  array{
     *     service_id: int|string,
     *     car_size: CarSize|string,
     *     plate_number: string,
     *     whatsapp: string,
     *     name?: string|null,
     *     time?: string|null,
     *     consent_data?: bool,
     *     consent_reminder?: bool
     * }  $data  `time` format H:i (hari ini, kelipatan 30 menit, tidak sebelum slot berikutnya)
     *
     * @throws SlotTakenException bila penuh atau melewati jam tutup; `nearestSlots` berisi hingga 3 jam
     *                            kosong terdekat HARI INI, kosong bila hari ini sudah tidak ada jam (pesan menjelaskan)
     * @throws ValidationException isian salah (service_id, car_size, whatsapp, plate_number, name, time)
     * @throws BookingRuleViolation bengkel tutup hari ini
     * @throws AuthorizationException pelaku bukan Kasir
     */
    public function createWalkIn(array $data, User $cashier): Booking
    {
        if ($cashier->role !== Role::Kasir) {
            throw new AuthorizationException('Hanya Kasir yang dapat mencatat pesanan walk-in.');
        }

        $service = $this->resolveService($data['service_id'] ?? null);
        $carSize = $this->resolveCarSize($data['car_size'] ?? null);
        $this->resolvePrice($service, $carSize);
        ['name' => $name, 'whatsapp' => $whatsapp, 'plate' => $plate] = $this->validateWalkInContact($data);

        $now = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE);

        if ($this->settings->isClosedDay($now)) {
            throw new BookingRuleViolation('Bengkel tutup hari ini, pesanan walk-in tidak dapat dicatat.');
        }

        $earliest = TimeHelper::roundUpToSlot($now);
        $openAt = $this->settings->openAt($now);
        if ($earliest->lessThan($openAt)) {
            $earliest = $openAt;
        }

        $startAt = $earliest;
        if ($earliest->isSameDay($now) && trim((string) ($data['time'] ?? '')) !== '') {
            $startAt = $this->parseWalkInTime((string) $data['time'], $now, $earliest);
        }

        $endAt = $startAt->addMinutes($service->duration_minutes);

        if (! $startAt->isSameDay($now) || $endAt->greaterThan($this->settings->closeAt($now))) {
            // Melewati jam tutup (atau lewat tengah malam): tawarkan jam kosong terdekat hari ini bila ada.
            $anchor = $startAt->isSameDay($now) ? $startAt : $now;

            throw $this->slotTaken($service, $carSize, $anchor, null, self::CONTEXT_WALKIN);
        }

        try {
            return $this->createBooking([
                'service_id' => $service->id,
                'car_size' => $carSize,
                'date' => $startAt->toDateString(),
                'time' => $startAt->format('H:i'),
                'name' => $name,
                'whatsapp' => $whatsapp,
                'plate_number' => $plate,
                'consent_data' => (bool) ($data['consent_data'] ?? false),
                'consent_reminder' => (bool) ($data['consent_reminder'] ?? false),
            ], BookingSource::Walkin, $cashier);
        } catch (SlotTakenException $e) {
            // Saran jam sudah dihitung createBooking; ganti pesannya agar sesuai konteks walk-in.
            throw new SlotTakenException(
                nearestSlots: $e->nearestSlots,
                requestedTime: $e->requestedTime,
                message: $this->slotTakenMessage(self::CONTEXT_WALKIN, $startAt, $e->nearestSlots),
                previous: $e,
            );
        }
    }

    /**
     * Ubah jam pesanan (FR-04.2). Hanya tahap Menunggu. Durasi pesanan dipertahankan; area semula
     * diutamakan, bila terisi dipilih area kosong pertama. Slot lama dilepas dan slot baru ditempati
     * dalam satu transaksi (gagal = slot lama utuh). Slot milik pesanan ini sendiri tidak dihitung bentrok.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation tahap bukan Menunggu
     * @throws ValidationException jam di masa lalu, lewat jam tutup, hari tutup, > max_advance_days, atau bukan kelipatan 30 menit
     * @throws SlotTakenException bentrok; `nearestSlots` berisi hingga 3 jam kosong terdekat pada tanggal baru
     */
    public function reschedule(Booking $booking, CarbonInterface $newStart, User $actor): Booking
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mengubah jam pesanan.');

        if ($booking->stage !== Stage::Menunggu) {
            throw new BookingRuleViolation('Jam hanya dapat diubah untuk pesanan berstatus Menunggu.');
        }

        $startAt = CarbonImmutable::instance($newStart)->setTimezone(TimeHelper::TIMEZONE);
        $durationMinutes = $this->durationMinutes($booking);
        $endAt = $startAt->addMinutes($durationMinutes);

        if ($startAt->second !== 0 || $startAt->minute % TimeHelper::SLOT_MINUTES !== 0) {
            throw ValidationException::withMessages([
                'time' => 'Jam harus kelipatan '.TimeHelper::SLOT_MINUTES.' menit.',
            ]);
        }

        $this->assertWindowAllowed($startAt, $endAt, requireFuture: true);

        $slots = TimeHelper::slotsBetween($startAt, $endAt);

        try {
            return DB::transaction(function () use ($booking, $startAt, $endAt, $slots, $actor): Booking {
                $this->lockActiveAreas();
                $this->lockBooking($booking);

                if ($booking->stage !== Stage::Menunggu) {
                    throw new BookingRuleViolation('Jam hanya dapat diubah untuk pesanan berstatus Menunggu.');
                }

                if ($startAt->equalTo($booking->start_at)) {
                    return $this->hydrated($booking);
                }

                $free = $this->availability->freeAreas($startAt, $endAt, $booking->id);
                $area = $free->firstWhere('id', $booking->work_area_id) ?? $free->first();

                if ($area === null) {
                    throw new SlotTakenException(requestedTime: $startAt->format('H:i'));
                }

                $previousStart = $booking->start_at;

                BookingSlot::query()->where('booking_id', $booking->id)->delete();
                $this->insertSlots($booking, $area->id, $slots);

                $booking->update([
                    'work_area_id' => $area->id,
                    'start_at' => $startAt,
                    'end_at' => $endAt,
                ]);

                Log::info('booking.rescheduled', [
                    'booking_id' => $booking->id,
                    'from' => $previousStart->format('Y-m-d H:i'),
                    'to' => $startAt->format('Y-m-d H:i'),
                    'work_area_id' => $area->id,
                    'actor_id' => $actor->id,
                ]);

                return $this->hydrated($booking);
            });
        } catch (SlotTakenException $e) {
            throw $this->rescheduleSlotTaken($booking, $startAt, $durationMinutes, $e);
        } catch (QueryException $e) {
            if ($this->isDuplicateSlotError($e)) {
                throw $this->rescheduleSlotTaken($booking, $startAt, $durationMinutes, $e);
            }

            throw $e;
        }
    }

    /**
     * Pindahkan pesanan ke area kerja lain pada jam yang sama (FR-04.3). Boleh untuk Menunggu,
     * Dikerjakan, dan QC. Area tujuan harus aktif dan seluruh slot pesanan di sana kosong;
     * `booking_slots` dan `bookings.work_area_id` berubah atomik.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation tahap tidak mengizinkan (Selesai, Diambil, Batal)
     * @throws ValidationException area tujuan tidak ada atau tidak aktif (kunci: work_area_id)
     * @throws SlotTakenException area tujuan bentrok; pesan menyebut jam terisi, `nearestSlots` kosong
     */
    public function moveArea(Booking $booking, int $newAreaId, User $actor): Booking
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat memindahkan area kerja.');
        $this->assertMovable($booking);

        try {
            return DB::transaction(function () use ($booking, $newAreaId, $actor): Booking {
                $areas = $this->lockActiveAreas();
                $this->lockBooking($booking);
                $this->assertMovable($booking);

                /** @var WorkArea|null $target */
                $target = $areas->firstWhere('id', $newAreaId);
                if ($target === null) {
                    throw ValidationException::withMessages([
                        'work_area_id' => 'Pilih area kerja yang aktif.',
                    ]);
                }

                if ((int) $booking->work_area_id === $target->id) {
                    return $this->hydrated($booking);
                }

                $slots = TimeHelper::slotsBetween($booking->start_at, $booking->end_at);
                $slotStrings = array_map(
                    static fn (CarbonImmutable $slot): string => $slot->format('Y-m-d H:i:s'),
                    $slots,
                );

                $conflictingBookingIds = BookingSlot::query()
                    ->where('work_area_id', $target->id)
                    ->whereIn('slot_start', $slotStrings)
                    ->where('booking_id', '!=', $booking->id)
                    ->pluck('booking_id')
                    ->unique()
                    ->values();

                if ($conflictingBookingIds->isNotEmpty()) {
                    $occupied = Booking::query()
                        ->whereIn('id', $conflictingBookingIds)
                        ->orderBy('start_at')
                        ->get(['start_at', 'end_at'])
                        ->map(fn (Booking $other): string => $this->timeRange($other->start_at, $other->end_at))
                        ->implode(', ');

                    throw new SlotTakenException(
                        requestedTime: $booking->start_at->format('H:i'),
                        message: "Area {$target->name} sudah terisi {$occupied}. Pilih area atau jam lain.",
                    );
                }

                $previousAreaId = (int) $booking->work_area_id;

                BookingSlot::query()->where('booking_id', $booking->id)->delete();
                $this->insertSlots($booking, $target->id, $slots);
                $booking->update(['work_area_id' => $target->id]);

                Log::info('booking.area_moved', [
                    'booking_id' => $booking->id,
                    'from_area_id' => $previousAreaId,
                    'to_area_id' => $target->id,
                    'actor_id' => $actor->id,
                ]);

                return $this->hydrated($booking);
            });
        } catch (QueryException $e) {
            if ($this->isDuplicateSlotError($e)) {
                throw new SlotTakenException(
                    requestedTime: $booking->start_at->format('H:i'),
                    message: 'Area kerja yang dipilih baru saja terisi. Pilih area atau jam lain.',
                    previous: $e,
                );
            }

            throw $e;
        }
    }

    /**
     * Batalkan pesanan (FR-04.4, TC-07). Hanya tahap Menunggu dan alasan wajib. Slot dibebaskan
     * (jam dibuka kembali), tahap menjadi Batal, `cancel_reason` terisi, dan stage log mencatat alasan.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation tahap bukan Menunggu
     * @throws ValidationException alasan kosong atau lebih dari 255 karakter (kunci: reason)
     */
    public function cancel(Booking $booking, string $reason, User $actor): Booking
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat membatalkan pesanan.');

        if ($booking->stage !== Stage::Menunggu) {
            throw new BookingRuleViolation('Hanya pesanan berstatus Menunggu yang dapat dibatalkan.');
        }

        $reason = $this->normalizeReason($reason);

        return DB::transaction(function () use ($booking, $reason, $actor): Booking {
            $this->lockBooking($booking);

            if ($booking->stage !== Stage::Menunggu) {
                throw new BookingRuleViolation('Hanya pesanan berstatus Menunggu yang dapat dibatalkan.');
            }

            BookingSlot::query()->where('booking_id', $booking->id)->delete();

            $booking->update([
                'stage' => Stage::Batal,
                'cancel_reason' => $reason,
            ]);

            BookingStageLog::query()->create([
                'booking_id' => $booking->id,
                'from_stage' => Stage::Menunggu,
                'to_stage' => Stage::Batal,
                'changed_by' => $actor->id,
                'reason' => $reason,
                'changed_at' => now(),
            ]);

            return $this->hydrated($booking);
        });
    }

    private function requireKasir(User $actor, string $message): void
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException($message);
        }
    }

    private function assertMovable(Booking $booking): void
    {
        if (! in_array($booking->stage, self::MOVABLE_STAGES, true)) {
            throw new BookingRuleViolation('Area kerja hanya dapat dipindahkan saat pesanan masih Menunggu, Dikerjakan, atau QC.');
        }
    }

    /**
     * @throws ValidationException
     */
    private function resolveService(mixed $serviceId): Service
    {
        $service = Service::query()
            ->where('is_active', true)
            ->find((int) $serviceId);

        if ($service === null) {
            throw ValidationException::withMessages([
                'service_id' => 'Layanan yang dipilih tidak tersedia.',
            ]);
        }

        return $service;
    }

    /**
     * @throws ValidationException
     */
    private function resolveCarSize(mixed $carSize): CarSize
    {
        $resolved = $carSize instanceof CarSize ? $carSize : CarSize::tryFrom((string) $carSize);

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'car_size' => 'Pilih ukuran mobil yang tersedia.',
            ]);
        }

        return $resolved;
    }

    /**
     * @throws ValidationException
     */
    private function resolvePrice(Service $service, CarSize $carSize): ServicePrice
    {
        $servicePrice = ServicePrice::query()
            ->where('service_id', $service->id)
            ->where('car_size', $carSize->value)
            ->first();

        if ($servicePrice === null) {
            throw ValidationException::withMessages([
                'car_size' => 'Harga layanan untuk ukuran mobil ini belum diatur.',
            ]);
        }

        return $servicePrice;
    }

    /**
     * Aturan jendela waktu bersama: bukan masa lalu, <= max_advance_days, bukan hari tutup,
     * dalam jam buka-tutup, dan (bila $requireFuture) jam mulai sudah di depan.
     *
     * @throws ValidationException
     */
    private function assertWindowAllowed(CarbonImmutable $startAt, CarbonImmutable $endAt, bool $requireFuture): void
    {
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

        if ($requireFuture && $startAt->lessThanOrEqualTo($now)) {
            throw ValidationException::withMessages([
                'time' => 'Jam yang dipilih sudah lewat. Pilih jam lain.',
            ]);
        }
    }

    /**
     * Kunci seluruh area kerja aktif (urut ID, selalu urutan yang sama) sebelum menyentuh slot.
     *
     * @return Collection<int, WorkArea>
     */
    private function lockActiveAreas(): Collection
    {
        return WorkArea::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  list<CarbonImmutable>  $slots
     */
    private function insertSlots(Booking $booking, int $areaId, array $slots): void
    {
        foreach ($slots as $slotTime) {
            BookingSlot::query()->create([
                'booking_id' => $booking->id,
                'work_area_id' => $areaId,
                'slot_start' => $slotTime,
            ]);
        }
    }

    /**
     * Muat ulang relasi yang dipakai papan/detail agar tidak ada relasi basi setelah perubahan.
     */
    private function hydrated(Booking $booking): Booking
    {
        return $booking
            ->unsetRelations()
            ->load(['customer', 'vehicle', 'service', 'workArea', 'technician', 'slots']);
    }

    private function durationMinutes(Booking $booking): int
    {
        return max(
            TimeHelper::SLOT_MINUTES,
            intdiv($booking->end_at->getTimestamp() - $booking->start_at->getTimestamp(), 60),
        );
    }

    /**
     * @throws ValidationException
     */
    private function parseWalkInTime(string $time, CarbonImmutable $now, CarbonImmutable $earliest): CarbonImmutable
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim($time), $m) !== 1) {
            throw ValidationException::withMessages(['time' => 'Format jam tidak valid, contoh 14:30.']);
        }

        if ((int) $m[2] % TimeHelper::SLOT_MINUTES !== 0) {
            throw ValidationException::withMessages([
                'time' => 'Jam harus kelipatan '.TimeHelper::SLOT_MINUTES.' menit.',
            ]);
        }

        $startAt = $now->setTime((int) $m[1], (int) $m[2], 0, 0);

        if ($startAt->lessThan($earliest)) {
            throw ValidationException::withMessages([
                'time' => 'Jam walk-in paling awal '.$earliest->format('H.i').'.',
            ]);
        }

        return $startAt;
    }

    /**
     * Validasi isian kontak walk-in (CustomerService melempar InvalidArgumentException untuk isian
     * kosong, jadi dicegat di sini dengan pesan galat yang bisa ditampilkan).
     *
     * @return array{name: string, whatsapp: string, plate: string}
     *
     * @throws ValidationException
     */
    private function validateWalkInContact(array $data): array
    {
        $errors = [];

        $name = trim((string) ($data['name'] ?? ''));
        if (mb_strlen($name) > 100) {
            $errors['name'] = 'Nama maksimal 100 karakter.';
        }

        $whatsapp = (string) ($data['whatsapp'] ?? '');
        $digits = preg_replace('/\D+/', '', $whatsapp) ?? '';
        $validPrefix = str_starts_with($digits, '08') || str_starts_with($digits, '628');
        if (! $validPrefix || strlen($digits) < 10 || strlen($digits) > 15) {
            $errors['whatsapp'] = 'Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.';
        }

        $plate = (string) ($data['plate_number'] ?? $data['plate'] ?? '');
        $normalizedPlate = preg_replace('/\s+/', ' ', strtoupper(trim($plate))) ?? '';
        if (strlen($normalizedPlate) < 3 || strlen($normalizedPlate) > 12) {
            $errors['plate_number'] = 'Isi plat nomor, contoh D 1234 ABC.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => $name, 'whatsapp' => $whatsapp, 'plate' => $plate];
    }

    /**
     * Susun SlotTakenException dengan saran jam kosong terdekat. Tanpa $context memakai pesan bawaan
     * SlotTakenException (perilaku S1 untuk pemesanan online).
     */
    private function slotTaken(
        Service $service,
        CarSize $carSize,
        CarbonImmutable $startAt,
        ?Throwable $previous = null,
        ?string $context = null,
        ?int $excludeBookingId = null,
    ): SlotTakenException {
        $nearest = $this->availability->nearestSlots($service, $carSize, $startAt, 3, $excludeBookingId);

        $arguments = [
            'nearestSlots' => $nearest,
            'requestedTime' => $startAt->format('H:i'),
            'previous' => $previous,
        ];

        $message = $this->slotTakenMessage($context, $startAt, $nearest);
        if ($message !== null) {
            $arguments['message'] = $message;
        }

        return new SlotTakenException(...$arguments);
    }

    /**
     * Saran jam saat mengubah jadwal dihitung dengan durasi PESANAN (bukan durasi layanan terkini)
     * dan tanpa menghitung slot pesanan itu sendiri.
     */
    private function rescheduleSlotTaken(
        Booking $booking,
        CarbonImmutable $startAt,
        int $durationMinutes,
        Throwable $previous,
    ): SlotTakenException {
        /** @var Service $probe Salinan tidak tersimpan, hanya membawa durasi pesanan ke AvailabilityService. */
        $probe = $booking->service()->firstOrFail()->replicate();
        $probe->duration_minutes = $durationMinutes;

        return $this->slotTaken(
            $probe,
            $booking->car_size,
            $startAt,
            $previous,
            self::CONTEXT_RESCHEDULE,
            $booking->id,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $nearest
     */
    private function slotTakenMessage(?string $context, CarbonImmutable $startAt, array $nearest): ?string
    {
        $time = $startAt->format('H.i');

        return match ($context) {
            self::CONTEXT_WALKIN => $nearest === []
                ? 'Tidak ada jam kosong lagi hari ini untuk layanan ini.'
                : "Semua area kerja penuh pada jam {$time}. Pilih salah satu jam kosong terdekat hari ini.",
            self::CONTEXT_RESCHEDULE => $nearest === []
                ? "Jam {$time} sudah terisi dan tidak ada jam kosong lain pada tanggal itu."
                : "Jam {$time} sudah terisi. Pilih salah satu jam kosong terdekat.",
            default => null,
        };
    }

    private function timeRange(CarbonInterface $start, CarbonInterface $end): string
    {
        return CarbonImmutable::instance($start)->setTimezone(TimeHelper::TIMEZONE)->format('H.i')
            .'-'
            .CarbonImmutable::instance($end)->setTimezone(TimeHelper::TIMEZONE)->format('H.i');
    }

    private function isDuplicateSlotError(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000' && $driverCode === 1062
            && str_contains(strtolower($e->getMessage()), 'booking_slots');
    }
}
