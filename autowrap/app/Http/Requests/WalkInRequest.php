<?php

namespace App\Http\Requests;

use App\Enums\CarSize;
use App\Http\Requests\Concerns\ValidatesContactFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * S10 Walk-in: empat isian wajib (layanan, ukuran, plat, WhatsApp), nama opsional, jam opsional
 * (kosong = slot 30 menit berikutnya, diisi bila kasir memilih saran jam atau "Ubah jam").
 */
class WalkInRequest extends FormRequest
{
    use ValidatesContactFields;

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
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_active', true)],
            'car_size' => ['required', 'string', Rule::in(CarSize::values())],
            'plate_number' => ['required', 'string', ...$this->plateRules()],
            'whatsapp' => ['required', 'string', 'max:25', ...$this->whatsappRules()],
            'name' => ['nullable', 'string', 'max:100'],
            'time' => ['nullable', 'date_format:H:i'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'service_id.required' => 'Pilih layanan terlebih dahulu.',
            'service_id.exists' => 'Layanan yang dipilih tidak tersedia.',
            'car_size.required' => 'Pilih ukuran mobil terlebih dahulu.',
            'car_size.in' => 'Pilih ukuran mobil yang tersedia.',
            'plate_number.required' => 'Isi plat nomor, contoh D 1234 ABC.',
            'whatsapp.required' => 'Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.',
            'name.max' => 'Nama maksimal 100 karakter.',
            'time.date_format' => 'Format jam tidak valid, contoh 14:30.',
        ];
    }
}
