<?php

namespace App\Http\Requests;

use App\Enums\ClaimStatus;
use App\Http\Requests\Concerns\ReturnsToWarrantyList;
use App\Services\WarrantyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH /garansi/keluhan/{claim}: status penanganan dan catatan penanganan (FR-15.2). `_form` dan `_garansi` bekerja
 * seperti di StoreClaimRequest.
 */
class UpdateClaimRequest extends FormRequest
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
            'status' => ['required', Rule::in(ClaimStatus::values())],
            'handling_note' => ['nullable', 'string', 'max:'.WarrantyService::NOTE_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Pilih status penanganan: Baru, Diproses, atau Selesai.',
            'status.in' => 'Pilih status penanganan: Baru, Diproses, atau Selesai.',
            'handling_note.max' => 'Catatan penanganan maksimal '.WarrantyService::NOTE_MAX_LENGTH.' karakter.',
        ];
    }

    public function claimStatus(): ClaimStatus
    {
        return ClaimStatus::from((string) $this->input('status'));
    }

    public function handlingNote(): ?string
    {
        $note = $this->input('handling_note');

        return is_string($note) ? $note : null;
    }
}
