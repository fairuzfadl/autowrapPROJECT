<?php

namespace App\Http\Controllers\Concerns;

/**
 * Header untuk halaman publik yang dibuka dengan tautan bertoken (S4 status, S20 nota). Tautan itu memuat rahasia
 * pelanggan: jangan diindeks mesin pencari, jangan bocor lewat header Referer, jangan disimpan cache bersama.
 */
trait SendsPrivacyHeaders
{
    /**
     * @return array<string, string>
     */
    protected function privacyHeaders(): array
    {
        return [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ];
    }
}
