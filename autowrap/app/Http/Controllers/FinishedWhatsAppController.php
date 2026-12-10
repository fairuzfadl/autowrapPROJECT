<?php

namespace App\Http\Controllers;

use App\Enums\MessageStatus;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Models\Booking;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * POST /bookings/{booking}/whatsapp:
 *  - R1-R2 (WA_MODE=manual, FR-09.1): tombol "Kirim WhatsApp" di S6 mencatat Terkirim lalu mengalihkan ke wa.me.
 *  - R3 (WA_MODE=api, FR-09.2, T-504): tombol "Coba lagi" saat pengiriman otomatis Gagal, tanpa membuka wa.me
 *    sehingga pelanggan tidak pernah menerima pesan ganda.
 */
class FinishedWhatsAppController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(private readonly NotificationService $notifications) {}

    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $back = route('kasir.antrean').'#baris-'.$booking->id;

        return $this->guarded($back, function () use ($request, $booking, $back): RedirectResponse {
            if ($this->notifications->isAutoMode()) {
                $log = $this->notifications->retryFinishedApi($booking, $request->user());

                return $log->status === MessageStatus::Terkirim
                    ? redirect($back)->with('ok', 'WhatsApp terkirim otomatis.')->with('flash_row', $booking->id)
                    : redirect($back)->with('error', 'Gagal mengirim WhatsApp otomatis. Coba lagi sebentar lagi.');
            }

            $link = $this->notifications->finishedWaLink($booking);
            $this->notifications->markFinishedSent($booking, $request->user());

            return redirect()->away($link);
        });
    }
}
