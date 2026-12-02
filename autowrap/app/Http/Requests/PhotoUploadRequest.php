<?php

namespace App\Http\Requests;

use App\Enums\PhotoType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /bookings/{booking}/photos. Hanya jenis foto yang divalidasi di sini. Berkasnya sengaja TIDAK memakai
 * aturan `file`/`required` Laravel: unggahan yang gagal di PHP (mis. melebihi upload_max_filesize) akan
 * menghasilkan pesan bawaan; PhotoService yang menilai berkas dan memberi pesan Indonesia.
 */
class PhotoUploadRequest extends FormRequest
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
            'type' => ['required', Rule::in(PhotoType::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Pilih jenis foto: sebelum atau sesudah.',
            'type.in' => 'Pilih jenis foto: sebelum atau sesudah.',
        ];
    }

    public function photoType(): PhotoType
    {
        return PhotoType::from($this->string('type')->toString());
    }
}
