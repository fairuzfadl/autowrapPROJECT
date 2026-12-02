<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /bookings/{booking}/area: area kerja tujuan. Bentrok dan area nonaktif dicek BookingService::moveArea.
 */
class MoveAreaRequest extends FormRequest
{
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
            'work_area_id' => ['required', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_area_id.required' => 'Pilih area kerja yang kosong.',
            'work_area_id.integer' => 'Pilih area kerja yang aktif.',
        ];
    }
}
