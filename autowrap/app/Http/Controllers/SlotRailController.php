<?php

namespace App\Http\Controllers;

use App\Enums\CarSize;
use App\Models\Booking;
use App\Models\Service;
use App\Services\AvailabilityService;
use App\Support\TimeHelper;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Pecahan HTML rel slot (S9 versi staf) untuk "Ubah jam" di S11 dan "Ubah jam" walk-in di S10.
 *
 * Dengan `booking`, layanan, ukuran, dan durasi diambil dari pesanan itu dan slot miliknya sendiri
 * tidak dihitung Penuh. Tanpa `booking`, `service_id` dan `car_size` wajib. Diminta lewat fetch dan
 * dipasang JS ke wadah rel; kegagalan input dijawab 422 berisi kalimat pendek, bukan pengalihan.
 */
class SlotRailController extends Controller
{
    public function __construct(
        private readonly AvailabilityService $availability,
    ) {}

    public function show(): Response
    {
        $validator = Validator::make(request()->query(), [
            'booking' => ['nullable', 'integer', 'exists:bookings,id'],
            'service_id' => ['nullable', 'required_without:booking', 'integer'],
            'car_size' => ['nullable', 'required_without:booking', Rule::in(CarSize::values())],
            'date' => ['required', 'date_format:Y-m-d'],
            'selected' => ['nullable', 'date_format:H:i'],
        ]);

        if ($validator->fails()) {
            return $this->problem('Pilihan layanan, ukuran, atau tanggal belum lengkap.');
        }

        $data = $validator->validated();
        $booking = isset($data['booking']) ? Booking::query()->with('service')->find($data['booking']) : null;

        if ($booking !== null) {
            $service = $booking->service->replicate();
            $service->duration_minutes = max(
                TimeHelper::SLOT_MINUTES,
                intdiv($booking->end_at->getTimestamp() - $booking->start_at->getTimestamp(), 60),
            );
            $size = $booking->car_size;
        } else {
            $service = Service::query()->where('is_active', true)->find($data['service_id']);
            $size = CarSize::from($data['car_size']);
        }

        if ($service === null) {
            return $this->problem('Layanan tidak ditemukan atau tidak aktif.');
        }

        $slots = $this->availability->getAvailableSlots($service, $size, $data['date'], $booking?->id);

        return response()->view('kasir.partials.slot-rail', [
            'slots' => $slots,
            'selected' => $data['selected'] ?? null,
        ]);
    }

    private function problem(string $message): Response
    {
        return response('<p class="text-danger" role="alert">'.e($message).'</p>', 422);
    }
}
