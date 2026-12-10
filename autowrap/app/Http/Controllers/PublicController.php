<?php

namespace App\Http\Controllers;

use App\Enums\CarSize;
use App\Services\AvailabilityService;
use App\Services\ServiceCatalogService;
use App\Services\WorkAreaService;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * M2 Halaman Publik: S1 Beranda lengkap R2 (FR-23.1 s.d. FR-23.4). Status pelanggan (S4) ada di StatusController.
 */
class PublicController extends Controller
{
    private const WEEKDAY_NAMES = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function __construct(
        private readonly BusinessSettings $settings,
        private readonly AvailabilityService $availability,
        private readonly ServiceCatalogService $catalog,
        private readonly WorkAreaService $workAreas,
    ) {}

    /**
     * S1 Beranda lengkap (R2, FR-23): katalog layanan + harga mulai (di-cache, T-502),
     * rel slot jam kosong, panduan 4 langkah, cek status booking, jam buka + hari tutup, dan lokasi + peta.
     */
    public function home(): View
    {
        $services = collect($this->catalog->cachedPublicCatalog());

        return view('public.home', [
            'services' => $services,
            'rail' => $this->railPreview($services),
            'areaCount' => $this->workAreas->cachedActiveCount(),
            'businessName' => $this->settings->businessName(),
            'openTime' => $this->settings->openTime(),
            'closeTime' => $this->settings->closeTime(),
            'closedDaysLabel' => $this->closedDaysLabel(),
            'address' => $this->settings->address(),
            'mapUrl' => $this->settings->mapUrl(),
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

    private function closedDaysLabel(): ?string
    {
        $closed = $this->settings->closedWeekdays();
        if ($closed === []) {
            return null;
        }

        $names = array_values(array_filter(array_map(
            static fn (int $day): ?string => self::WEEKDAY_NAMES[$day] ?? null,
            $closed,
        )));

        return $names === [] ? null : implode(', ', $names);
    }
}
