<?php

namespace App\Services;

use App\Models\Booking;

/**
 * M2/M4 Cek status dari beranda (FR-23.3, temuan SDD #3, T-311): pelanggan memasukkan kode booking dan
 * 4 digit terakhir nomor WhatsApp-nya, lalu diarahkan ke /status/{tracking_token}.
 *
 * Kode booking hanya punya sekitar 1 juta kombinasi per hari dan tanggalnya mudah ditebak, jadi kode saja
 * tidak cukup; digit terakhir nomor menjadi faktor kedua. Pembatasan laju (5 percobaan per menit) dipasang di
 * rute oleh lapisan HTTP, bukan di sini.
 */
class TrackingService
{
    /** Jumlah digit terakhir nomor WhatsApp yang diminta. */
    public const PHONE_DIGITS = 4;

    /**
     * Token pelacakan pesanan bila kode booking dan 4 digit terakhir nomor WhatsApp pelanggan cocok; null untuk
     * SEMUA kegagalan (kode tidak ada, digit salah, isian tidak valid, pelanggan sudah dianonimkan) agar pemanggil
     * tidak dapat membedakan mana yang salah ("Kode atau nomor tidak cocok.").
     *
     * Kode tidak peka huruf besar/kecil dan toleran terhadap spasi atau tanda hubung yang hilang
     * ("bk-261207-7k3p", "BK 261207 7K3P", "BK2612077K3P" semuanya sama). Digit boleh diketik dengan spasi atau
     * tanda hubung ("78 90"); harus tepat 4 digit.
     *
     * @param  string  $bookingCode  kode booking, contoh "BK-261207-7K3P"
     * @param  string  $lastDigits  4 digit terakhir nomor WhatsApp, contoh "7890"
     */
    public function findTrackingToken(string $bookingCode, string $lastDigits): ?string
    {
        $code = $this->normalizeCode($bookingCode);
        $digits = preg_replace('/\D+/', '', $lastDigits) ?? '';

        if ($code === null || strlen($digits) !== self::PHONE_DIGITS) {
            return null;
        }

        $booking = Booking::query()
            ->where('booking_code', $code)
            ->with('customer:id,whatsapp,deleted_at')
            ->first();

        if ($booking === null || $booking->customer->deleted_at !== null) {
            return null;
        }

        $actual = substr(preg_replace('/\D+/', '', $booking->customer->whatsapp) ?? '', -self::PHONE_DIGITS);

        if (strlen($actual) !== self::PHONE_DIGITS || ! hash_equals($actual, $digits)) {
            return null;
        }

        return $booking->tracking_token;
    }

    /**
     * Bentuk baku kode booking `BK-yymmdd-XXXX` dari ketikan pengguna, atau null bila bentuknya tidak mungkin
     * kode booking (6 digit tanggal lalu 4 karakter huruf/angka).
     */
    private function normalizeCode(string $raw): ?string
    {
        $compact = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw) ?? '');

        if (preg_match('/^BK(\d{6})([A-Z0-9]{4})$/', $compact, $m) !== 1) {
            return null;
        }

        return 'BK-'.$m[1].'-'.$m[2];
    }
}
