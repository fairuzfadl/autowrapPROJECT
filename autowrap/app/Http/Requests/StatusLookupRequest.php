<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /cek-status (T-311): kode booking dan 4 digit terakhir WhatsApp. Isian kosong dijawab dengan satu kalimat yang
 * sama untuk kedua kolom; kecocokan data diperiksa TrackingService dan dijawab satu pesan umum, tanpa menyebut mana yang salah.
 */
class StatusLookupRequest extends FormRequest
{
    public const MISMATCH_MESSAGE = 'Kode atau nomor tidak cocok.';

    private const MISSING_MESSAGE = 'Isi kode booking dan 4 digit terakhir nomor WhatsApp.';

    /** Kembali ke bagian cek status di beranda, bukan ke Referer (bisa kosong atau dari situs lain). */
    protected $redirect = '/#cek-status';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kode' => ['required', 'string', 'max:40'],
            'digit' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode.required' => self::MISSING_MESSAGE,
            'kode.max' => self::MISMATCH_MESSAGE,
            'digit.required' => self::MISSING_MESSAGE,
            'digit.max' => self::MISMATCH_MESSAGE,
        ];
    }
}
