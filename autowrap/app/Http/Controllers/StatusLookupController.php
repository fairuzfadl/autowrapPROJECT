<?php

namespace App\Http\Controllers;

use App\Http\Requests\StatusLookupRequest;
use App\Services\TrackingService;
use Illuminate\Http\RedirectResponse;

/**
 * POST /cek-status (T-311, FR-23.3, temuan SDD #3): dari beranda ke /status/{token} dengan kode booking dan 4 digit
 * terakhir nomor WhatsApp. Pembatasan 5 percobaan per menit per IP dipasang di rute.
 *
 * Semua kegagalan (kode tidak ada, digit salah, pelanggan sudah dianonimkan) dijawab satu kalimat yang sama, supaya
 * penebak tidak tahu mana yang benar.
 */
class StatusLookupController extends Controller
{
    public function __construct(private readonly TrackingService $tracking) {}

    public function store(StatusLookupRequest $request): RedirectResponse
    {
        $token = $this->tracking->findTrackingToken((string) $request->input('kode'), (string) $request->input('digit'));

        if ($token === null) {
            return redirect(route('beranda', [], false).'#cek-status')
                ->withInput($request->only('kode', 'digit'))
                ->withErrors(['lookup' => StatusLookupRequest::MISMATCH_MESSAGE]);
        }

        return redirect()->route('status.show', $token);
    }
}
