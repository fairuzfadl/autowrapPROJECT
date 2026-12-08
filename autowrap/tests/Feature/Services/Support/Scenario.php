<?php

namespace Tests\Feature\Services\Support;

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\ReminderStatus;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingStageLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\BookingService;
use App\Services\InvoiceService;
use App\Support\BusinessSettings;
use Carbon\CarbonImmutable;

/**
 * Pembantu data tes sprint S2 (antrean, jadwal, foto) dan S3 (nota, garansi, pengingat). Semua waktu Asia/Jakarta.
 */
final class Scenario
{
    private static int $sequence = 0;

    /**
     * Jam buka 08:00-21:00, pesan maksimal 30 hari, tanpa hari tutup mingguan.
     */
    public static function businessHours(): void
    {
        $settings = app(BusinessSettings::class);
        $settings->set('open_time', '08:00');
        $settings->set('close_time', '21:00');
        $settings->set('max_advance_days', '30');
        $settings->set('closed_weekdays', '');
    }

    public static function area(string $name = 'A1', bool $active = true): WorkArea
    {
        return WorkArea::factory()->create(['name' => $name, 'is_active' => $active]);
    }

    /**
     * Layanan aktif dengan harga untuk tiga ukuran mobil.
     */
    public static function service(int $minutes = 60, string $price = '250000.00', string $name = 'Poles Body'): Service
    {
        $service = Service::factory()->create([
            'name' => $name.' '.++self::$sequence,
            'duration_minutes' => $minutes,
            'is_active' => true,
        ]);

        foreach (CarSize::cases() as $size) {
            ServicePrice::query()->create([
                'service_id' => $service->id,
                'car_size' => $size,
                'price' => $price,
            ]);
        }

        return $service;
    }

    public static function kasir(): User
    {
        return User::factory()->kasir()->create();
    }

    public static function teknisi(array $attributes = []): User
    {
        return User::factory()->teknisi()->create($attributes);
    }

    public static function pemilik(): User
    {
        return User::factory()->pemilik()->create();
    }

    /**
     * Pesanan online sungguhan lewat BookingService::createBooking (slot dan stage log awal terbentuk).
     * $start format 'Y-m-d H:i', harus di depan waktu tes. WhatsApp dan plat dibuat unik.
     */
    public static function booking(Service $service, string $start, CarSize $size = CarSize::Sedang): Booking
    {
        $number = ++self::$sequence;
        $at = CarbonImmutable::parse($start, 'Asia/Jakarta');

        return app(BookingService::class)->createBooking([
            'service_id' => $service->id,
            'car_size' => $size,
            'date' => $at->toDateString(),
            'time' => $at->format('H:i'),
            'name' => 'Pelanggan '.$number,
            'whatsapp' => sprintf('0812000%04d', $number),
            'plate_number' => sprintf('D %04d QA', $number),
            'consent_data' => true,
        ], BookingSource::Online);
    }

    /**
     * Stage log pesanan urut id sebagai [dari, ke, changed_by, alasan], mis. ['qc', 'selesai', 5, null].
     *
     * @return list<array{0: ?string, 1: string, 2: ?int, 3: ?string}>
     */
    public static function logs(Booking $booking): array
    {
        return BookingStageLog::query()
            ->where('booking_id', $booking->id)
            ->orderBy('id')
            ->get()
            ->map(fn (BookingStageLog $log): array => [
                $log->from_stage?->value,
                $log->to_stage->value,
                $log->changed_by,
                $log->reason,
            ])
            ->all();
    }

    /**
     * Pesanan MENTAH dari pabrik (tanpa slot dan stage log), untuk tes yang hanya perlu baris pesanan.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function rawBooking(array $attributes = [], ?Stage $stage = null): Booking
    {
        $factory = Booking::factory();

        if ($stage !== null) {
            $factory = $factory->stage($stage);
        }

        return $factory->create($attributes);
    }

    /**
     * Pesanan mentah yang mulai pada $start ('Y-m-d H:i') berdurasi $minutes.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function rawBookingAt(string $start, int $minutes = 60, array $attributes = [], ?Stage $stage = null): Booking
    {
        $at = CarbonImmutable::parse($start, 'Asia/Jakarta');

        return self::rawBooking([
            'start_at' => $at,
            'end_at' => $at->addMinutes($minutes),
            ...$attributes,
        ], $stage);
    }

    // ---------------------------------------------------------------------------------------------
    // Sprint S3: nota, garansi, pengingat
    // ---------------------------------------------------------------------------------------------

    /**
     * Layanan bergaransi $warrantyDays hari dengan pengingat tiap $reminderDays hari (null = tanpa pengingat).
     */
    public static function warrantyService(
        int $warrantyDays = 30,
        ?int $reminderDays = 90,
        string $price = '350000.00',
        string $name = 'Coating',
    ): Service {
        $service = self::service(60, $price, $name);
        $service->update(['warranty_days' => $warrantyDays, 'reminder_interval_days' => $reminderDays]);

        return $service;
    }

    /**
     * Pesanan mentah berharga $price rupiah (harga salinan pesanan, dasar total nota). Bawaan layanan tanpa garansi.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function pricedBooking(int $price = 350000, ?Service $service = null, ?Stage $stage = null, array $attributes = []): Booking
    {
        return self::rawBooking([
            'price' => $price,
            ...($service !== null ? ['service_id' => $service->id] : []),
            ...$attributes,
        ], $stage);
    }

    /**
     * Nota yang diterbitkan Kasir untuk pesanan (Kasir baru bila tidak diberikan).
     */
    public static function invoice(Booking $booking, ?User $kasir = null): Invoice
    {
        return app(InvoiceService::class)->issueInvoice($booking, $kasir ?? self::kasir());
    }

    /**
     * Pengingat jatuh tempo $due ('Y-m-d') untuk pesanan Diambil milik $customer (pelanggan baru yang menyetujui
     * pengingat bila tidak diberikan), layanan bergaransi dengan interval $interval hari.
     */
    public static function reminder(
        string $due = '2026-12-07',
        ?Customer $customer = null,
        ReminderStatus $status = ReminderStatus::Menunggu,
        int $interval = 90,
    ): Reminder {
        $customer ??= Customer::factory()->withReminderConsent()->create();
        $booking = self::pricedBooking(350000, self::warrantyService(30, $interval), Stage::Diambil, ['customer_id' => $customer->id]);

        return Reminder::query()->create(['booking_id' => $booking->id, 'due_date' => $due, 'status' => $status]);
    }
}
