<?php

namespace App\Http\Requests;

use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH /bookings/{booking}/schedule: tanggal dan jam baru (kelipatan 30 menit, dicek BookingService::reschedule).
 */
class RescheduleRequest extends FormRequest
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
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => 'Pilih tanggal pengerjaan.',
            'date.date_format' => 'Format tanggal tidak valid.',
            'time.required' => 'Pilih jam pengerjaan yang masih kosong.',
            'time.date_format' => 'Format jam tidak valid, contoh 14:30.',
        ];
    }

    public function newStart(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            $this->string('date')->toString().' '.$this->string('time')->toString(),
            TimeHelper::TIMEZONE,
        );
    }
}
