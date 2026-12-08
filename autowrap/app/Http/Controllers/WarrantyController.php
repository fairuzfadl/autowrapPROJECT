<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Presenters\WarrantyListState;
use App\Http\Presenters\WarrantyPresenter;
use App\Http\Requests\StoreClaimRequest;
use App\Http\Requests\UpdateClaimRequest;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\WarrantyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S14 Garansi dan keluhan (FR-15, UC-11): daftar garansi dengan pencarian dan filter Aktif/Kedaluwarsa, catat keluhan,
 * dan ubah status penanganan. Hanya Kasir.
 */
class WarrantyController extends Controller
{
    use RespondsToDomainFailures;

    private const LIMIT = 100;

    public function __construct(private readonly WarrantyService $warranties) {}

    public function index(Request $request): View
    {
        $term = WarrantyListState::term($request->query('q'));
        $status = WarrantyListState::status($request->query('status'));

        $found = $this->warranties->listWarranties(
            $term === '' ? null : $term,
            match ($status) {
                'aktif' => false,
                'kedaluwarsa' => true,
                default => null,
            },
            null,
            self::LIMIT,
        );

        return view('staff.garansi', [
            'userName' => $request->user()->name,
            'term' => $term,
            'status' => $status,
            'rows' => $found->map(WarrantyPresenter::row(...))->all(),
            'limit' => self::LIMIT,
            'limited' => $found->count() >= self::LIMIT,
            // Garansi yang baru diubah, atau yang formulirnya ditolak, terbuka saat halaman dimuat.
            'openId' => (int) ($request->session()->get('buka_garansi') ?? $request->old('_garansi') ?? 0),
        ]);
    }

    public function storeClaim(StoreClaimRequest $request, Warranty $warranty): RedirectResponse
    {
        $back = $request->listUrl($warranty->id);

        return $this->guarded($back, function () use ($request, $warranty, $back): RedirectResponse {
            $warranty->loadMissing('booking.vehicle');
            $this->warranties->addClaim($warranty, (string) $request->input('complaint'), $request->user());

            return redirect($back)
                ->with('ok', 'Keluhan untuk '.$warranty->booking->vehicle->plate_number.' tercatat dengan status Baru.')
                ->with('buka_garansi', $warranty->id);
        });
    }

    public function updateClaim(UpdateClaimRequest $request, WarrantyClaim $claim): RedirectResponse
    {
        $back = $request->listUrl($claim->warranty_id);

        return $this->guarded($back, function () use ($request, $claim, $back): RedirectResponse {
            $claim->loadMissing('warranty.booking.vehicle');
            $updated = $this->warranties->updateClaim($claim, $request->claimStatus(), $request->handlingNote(), $request->user());

            return redirect($back)
                ->with('ok', 'Keluhan untuk '.$claim->warranty->booking->vehicle->plate_number.' diperbarui: '.$updated->status->label().'.')
                ->with('buka_garansi', $claim->warranty_id);
        });
    }
}
