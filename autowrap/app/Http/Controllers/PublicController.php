<?php

namespace App\Http\Controllers;

use App\Enums\CarSize;
use App\Models\Service;
use App\Models\WorkArea;
use App\Services\AvailabilityService;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * M2 Halaman Publik: S1 Beranda versi R1 (FR-23.1). Status pelanggan (S4) ada di StatusController.
 */
class PublicController extends Controller
{
    public function __construct(
        private readonly BusinessSettings $settings,
        private readonly AvailabilityService $availability,
    ) {}

    /**
     * S1 Beranda versi R1: daftar layanan aktif + harga mulai + tombol Booking sekarang.
     */
    public function home(): View
    {
        $services = Service::query()
            ->where('is_active', true)
            ->with('prices')
            ->orderBy('id')
            ->get()
            ->map(function (Service $service): array {
                $minPrice = $service->prices->min(fn ($p) => (float) $p->price);

                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'duration_minutes' => $service->duration_minutes,
                    'duration_label' => $this->formatDuration($service->duration_minutes),
                    'starting_price' => $minPrice !== null ? number_format($minPrice, 2, '.', '') : null,
                ];
            });

        return view('public.home', [
            'services' => $services,
            'rail' => $this->railPreview($services),
            'areaCount' => WorkArea::query()->where('is_active', true)->count(),
            'businessName' => $this->settings->businessName(),
            'openTime' => $this->settings->openTime(),
            'closeTime' => $this->settings->closeTime(),
            'address' => $this->settings->address(),
            'whatsapp' => $this->settings->whatsapp(),
        ]);
    }

    /**
     * Potongan rel slot untuk bagian atas beranda: jam mulai yang belum lewat pada hari buka terdekat
     * (hari ini, atau hari berikutnya bila hari ini tutup atau jamnya sudah habis), untuk layanan
     * terpendek. Data sama dengan S2, jadi "Penuh" di sini sama dengan "Penuh" saat memesan.
     *
     * @param  Collection<int, array{id: int, name: string, duration_minutes: int, duration_label: string, starting_price: ?string}>  $services
     * @return array{service: array, day: CarbonImmutable, is_today: bool, slots: list<array>, free: int}|null
     */
    private function railPreview(Collection $services): ?array
    {
        $service = $services->sortBy('duration_minutes')->first();
        if ($service === null) {
            return null;
        }

        $today = CarbonImmutable::now(TimeHelper::TIMEZONE)->startOfDay();

        for ($offset = 0; $offset <= min(7, $this->settings->maxAdvanceDays()); $offset++) {
            $day = $today->addDays($offset);
            $slots = array_values(array_filter(
                $this->availability->getAvailableSlots($service['id'], CarSize::Kecil, $day->toDateString()),
                fn (array $slot): bool => ! $slot['is_past'],
            ));

            if ($slots !== []) {
                return [
                    'service' => $service,
                    'day' => $day,
                    'is_today' => $offset === 0,
                    'slots' => $slots,
                    'free' => count(array_filter($slots, fn (array $slot): bool => $slot['available'])),
                ];
            }
        }

        return null;
    }

    private function formatDuration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        if ($hours > 0 && $rem > 0) {
            return "{$hours} jam {$rem} menit";
        }

        if ($hours > 0) {
            return "{$hours} jam";
        }

        return "{$rem} menit";
    }
}
