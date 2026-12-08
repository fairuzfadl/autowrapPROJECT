<?php

namespace App\Http\Presenters;

use App\Enums\ClaimStatus;
use App\Models\Warranty;
use App\Models\WarrantyClaim;

/**
 * Baris S14 Garansi dan keluhan dari WarrantyService::listWarranties (FR-15). View tidak menyentuh model.
 */
final class WarrantyPresenter
{
    /**
     * @param  Warranty  $warranty  membawa `is_expired` (WarrantyService) dan relasi booking.vehicle/service/customer, claims
     * @return array<string, mixed>
     */
    public static function row(Warranty $warranty): array
    {
        $booking = $warranty->booking;
        $claims = $warranty->claims->sortBy('id')->values();

        return [
            'id' => $warranty->id,
            'plate' => $booking->vehicle->plate_number,
            'service' => $booking->service->name,
            'customer' => $booking->customer->name,
            'from' => LocalTime::date($warranty->start_date),
            'until' => LocalTime::date($warranty->end_date),
            'expired' => (bool) $warranty->getAttribute('is_expired'),
            'claims' => $claims->map(fn (WarrantyClaim $claim): array => self::claim($claim))->all(),
            'open_claims' => $claims->filter(fn (WarrantyClaim $claim): bool => $claim->status !== ClaimStatus::Selesai)->count(),
            'store_url' => route('garansi.keluhan.store', $warranty),
            'booking_url' => route('kasir.pesanan.show', $warranty->booking_id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function claim(WarrantyClaim $claim): array
    {
        return [
            'id' => $claim->id,
            'complaint' => $claim->complaint,
            'status' => $claim->status,
            'note' => $claim->handling_note,
            'created' => LocalTime::date($claim->created_at).', '.LocalTime::clock($claim->created_at),
            'update_url' => route('garansi.keluhan.update', $claim),
        ];
    }
}
