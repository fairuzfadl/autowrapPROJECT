<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Service;
use App\Support\BusinessSettings;
use Illuminate\View\View;

/**
 * M2 Halaman Publik: S1 Beranda versi R1 (FR-23.1) dan tautan status awal.
 */
class PublicController extends Controller
{
    public function __construct(
        private readonly BusinessSettings $settings,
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
            'businessName' => $this->settings->businessName(),
            'openTime' => $this->settings->openTime(),
            'closeTime' => $this->settings->closeTime(),
            'address' => $this->settings->address(),
            'whatsapp' => $this->settings->whatsapp(),
        ]);
    }

    /**
     * Penanda sementara S4 Status Pengerjaan (implementasi penuh di S2 T-213)
     * agar tautan dari S3 Konfirmasi berfungsi.
     */
    public function status(string $trackingToken): View
    {
        $booking = Booking::query()
            ->where('tracking_token', $trackingToken)
            ->with(['service', 'vehicle', 'workArea'])
            ->first();

        return view('public.status-placeholder', [
            'booking' => $booking,
            'whatsapp' => $this->settings->whatsapp(),
        ]);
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
