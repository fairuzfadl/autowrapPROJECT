<?php

namespace App\Http\Requests\Concerns;

use Closure;

/**
 * Aturan nomor WhatsApp dan plat yang sama dengan pemesanan online (BookingRequest) dan BookingService::createWalkIn,
 * lengkap dengan pesan Indonesia dari 04-UIUX-FLOW bagian 8.
 */
trait ValidatesContactFields
{
    /**
     * @return list<Closure>
     */
    protected function whatsappRules(): array
    {
        return [
            function (string $attribute, mixed $value, Closure $fail): void {
                $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
                $validPrefix = str_starts_with($digits, '08') || str_starts_with($digits, '628');

                if (! $validPrefix || strlen($digits) < 10 || strlen($digits) > 15) {
                    $fail('Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.');
                }
            },
        ];
    }

    /**
     * @return list<Closure>
     */
    protected function plateRules(): array
    {
        return [
            function (string $attribute, mixed $value, Closure $fail): void {
                $normalized = preg_replace('/\s+/', ' ', strtoupper(trim((string) $value))) ?? '';

                if (strlen($normalized) < 3 || strlen($normalized) > 12) {
                    $fail('Isi plat nomor, contoh D 1234 ABC.');
                }
            },
        ];
    }
}
