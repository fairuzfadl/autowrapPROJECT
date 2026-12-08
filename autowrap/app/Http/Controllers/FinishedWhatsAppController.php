<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Models\Booking;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * POST /bookings/{booking}/whatsapp: tombol "Kirim WhatsApp" pada baris Selesai di S6 (T-306, FR-09.1, UC-05).
 *
 * Formulirnya dibuka di tab baru: server mencatat pesan Terkirim lalu mengalihkan tab itu ke wa.me dengan draf terisi,
 * sehingga papan di tab semula tetap berjalan dan fungsinya sama tanpa JavaScript. Tautan dibuat lebih dulu supaya
 * pelanggan yang tidak dapat dihubungi tidak ditandai terkirim; bila ditolak, pesannya tampil di papan pada tab baru itu.
 */
class FinishedWhatsAppController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(private readonly NotificationService $notifications) {}

    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $back = route('kasir.antrean').'#baris-'.$booking->id;

        return $this->guarded($back, function () use ($request, $booking): RedirectResponse {
            $link = $this->notifications->finishedWaLink($booking);
            $this->notifications->markFinishedSent($booking, $request->user());

            return redirect()->away($link);
        });
    }
}
