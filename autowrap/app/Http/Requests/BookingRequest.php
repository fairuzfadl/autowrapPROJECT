<?php

namespace App\Http\Requests;

use App\Enums\CarSize;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi formulir pemesanan online S2 (FR-01.5, NFR-07).
 * Pesan galat berbahasa Indonesia sesuai 04-UIUX-FLOW bagian 8.
 */
class BookingRequest extends FormRequest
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
            'service_id' => [
                'required',
                'integer',
                Rule::exists('services', 'id')->where('is_active', true),
            ],
            'car_size' => [
                'required',
                'string',
                Rule::in(CarSize::values()),
            ],
            'date' => [
                'required',
                'date_format:Y-m-d',
            ],
            'time' => [
                'required',
                'date_format:H:i',
            ],
            'name' => [
                'required',
                'string',
                'max:100',
            ],
            'whatsapp' => [
                'required',
                'string',
                'max:25',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
                    $validPrefix = str_starts_with($digits, '08') || str_starts_with($digits, '628');
                    $validLength = strlen($digits) >= 10 && strlen($digits) <= 15;

                    if (! $validPrefix || ! $validLength) {
                        $fail('Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.');
                    }
                },
            ],
            'plate_number' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = preg_replace('/\s+/', ' ', strtoupper(trim((string) $value))) ?? '';

                    if (strlen($normalized) < 3 || strlen($normalized) > 12) {
                        $fail('Isi plat nomor, contoh D 1234 ABC.');
                    }
                },
            ],
            'consent_data' => [
                'accepted',
            ],
            'consent_reminder' => [
                'nullable',
                'boolean',
            ],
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
            'date.required' => 'Pilih tanggal pemesanan.',
            'date.date_format' => 'Format tanggal tidak valid.',
            'time.required' => 'Pilih jam pengerjaan yang masih kosong.',
            'time.date_format' => 'Format jam tidak valid.',
            'name.required' => 'Isi nama lengkap Anda.',
            'name.max' => 'Nama maksimal 100 karakter.',
            'whatsapp.required' => 'Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.',
            'plate_number.required' => 'Isi plat nomor, contoh D 1234 ABC.',
            'consent_data.accepted' => 'Centang persetujuan penggunaan data pribadi untuk melanjutkan pemesanan.',
        ];
    }
}
