<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /bookings/{booking}/technician. Kosong berarti melepas penugasan; aktif atau tidaknya teknisi
 * dicek QueueService::assignTechnician.
 */
class AssignTechnicianRequest extends FormRequest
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
            'technician_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'technician_id.integer' => 'Pilih teknisi yang aktif.',
        ];
    }

    public function technicianId(): ?int
    {
        $value = $this->input('technician_id');

        return $value === null || $value === '' ? null : (int) $value;
    }
}
