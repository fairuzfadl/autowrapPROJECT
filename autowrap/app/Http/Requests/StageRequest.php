<?php

namespace App\Http\Requests;

use App\Enums\Stage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH /bookings/{booking}/stage. `expected_from` adalah tahap yang terlihat di layar pengguna: bila
 * sudah berubah (klik ganda, layar basi) QueueService menolaknya alih-alih memajukan dua tahap.
 */
class StageRequest extends FormRequest
{
    public const ADVANCE = 'advance';

    public const ROLLBACK = 'rollback';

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
            'action' => ['required', Rule::in([self::ADVANCE, self::ROLLBACK])],
            'expected_from' => ['nullable', Rule::in(Stage::values())],
            'reason' => ['nullable', 'string', 'max:255', 'required_if:action,'.self::ROLLBACK],
            'confirm_no_after_photo' => ['nullable', 'boolean'],
            'from' => ['nullable', Rule::in(['antrean', 'detail', 'tugas'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => 'Pilih aksi tahap: maju atau mundur.',
            'action.in' => 'Aksi tahap tidak dikenal.',
            'expected_from.in' => 'Tahap pesanan tidak dikenal. Muat ulang halaman lalu coba lagi.',
            'reason.required_if' => 'Tulis alasan agar tercatat di riwayat.',
            'reason.max' => 'Alasan maksimal 255 karakter.',
        ];
    }

    public function isAdvance(): bool
    {
        return $this->input('action') === self::ADVANCE;
    }

    public function expectedFrom(): ?Stage
    {
        $value = $this->input('expected_from');

        return is_string($value) && $value !== '' ? Stage::tryFrom($value) : null;
    }
}
