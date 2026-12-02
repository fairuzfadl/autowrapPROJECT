<?php

namespace App\Services\Concerns;

use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use Illuminate\Validation\ValidationException;

/**
 * Pembantu bersama untuk Service yang mengubah pesanan (QueueService, BookingService).
 */
trait GuardsBookingMutations
{
    /**
     * Kunci baris pesanan (SELECT ... FOR UPDATE) lalu segarkan atribut instans $booking
     * dari basis data, sehingga aturan dicek terhadap kondisi TERKINI, bukan salinan basi
     * yang dibawa pemanggil. Wajib dipanggil di dalam DB::transaction.
     *
     * @throws BookingRuleViolation bila pesanan tidak ada lagi
     */
    protected function lockBooking(Booking $booking): Booking
    {
        $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->first();

        if ($locked === null) {
            throw new BookingRuleViolation('Pesanan tidak ditemukan atau sudah dihapus.');
        }

        $booking->setRawAttributes($locked->getAttributes(), true);

        return $booking;
    }

    /**
     * Rapikan alasan (buang spasi tepi) dan pastikan terisi serta paling banyak 255 karakter
     * (FR-07.3, FR-04.4). Alasan kosong adalah galat isian `reason`.
     *
     * @throws ValidationException
     */
    protected function normalizeReason(string $reason): string
    {
        $clean = preg_replace('/^\s+|\s+$/u', '', $reason) ?? trim($reason);

        if ($clean === '') {
            throw ValidationException::withMessages([
                'reason' => 'Tulis alasan agar tercatat di riwayat.',
            ]);
        }

        if (mb_strlen($clean) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan maksimal 255 karakter.',
            ]);
        }

        return $clean;
    }
}
