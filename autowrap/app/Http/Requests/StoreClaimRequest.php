<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ReturnsToWarrantyList;
use App\Services\WarrantyService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /garansi/{warranty}/keluhan: keluhan pelanggan (FR-15.2). Satu halaman memuat banyak formulir; `_form` menandai
 * formulir mana yang menampilkan galat, dan galat membawa Kasir kembali ke garansi yang sama.
 */
class StoreClaimRequest extends FormRequest
{
    use ReturnsToWarrantyList;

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
            'complaint' => ['required', 'string', 'max:'.WarrantyService::COMPLAINT_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'complaint.required' => 'Tulis keluhan pelanggan agar tercatat.',
            'complaint.max' => 'Keluhan maksimal '.WarrantyService::COMPLAINT_MAX_LENGTH.' karakter.',
        ];
    }
}
