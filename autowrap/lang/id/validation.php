<?php

return [
    'accepted' => ':Attribute harus disetujui.',
    'after' => ':Attribute harus setelah :date.',
    'after_or_equal' => ':Attribute harus pada atau setelah :date.',
    'array' => ':Attribute harus berupa daftar.',
    'before' => ':Attribute harus sebelum :date.',
    'before_or_equal' => ':Attribute harus pada atau sebelum :date.',
    'between' => [
        'array' => ':Attribute harus berisi :min sampai :max item.',
        'file' => 'Ukuran :attribute harus antara :min dan :max KB.',
        'numeric' => ':Attribute harus antara :min dan :max.',
        'string' => ':Attribute harus antara :min dan :max karakter.',
    ],
    'boolean' => ':Attribute harus berupa ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'date' => ':Attribute bukan tanggal yang benar.',
    'date_format' => ':Attribute harus berformat :format.',
    'digits' => ':Attribute harus berisi :digits angka.',
    'digits_between' => ':Attribute harus berisi :min sampai :max angka.',
    'email' => 'Isi :attribute dengan alamat yang benar, contoh nama@contoh.com.',
    'exists' => ':Attribute yang dipilih tidak ada.',
    'file' => ':Attribute harus berupa berkas.',
    'image' => ':Attribute harus berupa gambar.',
    'in' => ':Attribute yang dipilih tidak valid.',
    'integer' => ':Attribute harus berupa bilangan bulat.',
    'max' => [
        'array' => ':Attribute tidak boleh lebih dari :max item.',
        'file' => 'Ukuran :attribute tidak boleh lebih dari :max KB.',
        'numeric' => ':Attribute tidak boleh lebih dari :max.',
        'string' => ':Attribute tidak boleh lebih dari :max karakter.',
    ],
    'mimes' => ':Attribute harus berjenis berkas: :values.',
    'min' => [
        'array' => ':Attribute harus berisi minimal :min item.',
        'file' => 'Ukuran :attribute minimal :min KB.',
        'numeric' => ':Attribute minimal :min.',
        'string' => ':Attribute minimal :min karakter.',
    ],
    'not_in' => ':Attribute yang dipilih tidak valid.',
    'numeric' => ':Attribute harus berupa angka.',
    'regex' => 'Format :attribute tidak benar.',
    'required' => 'Isi :attribute.',
    'same' => ':Attribute dan :other harus sama.',
    'size' => [
        'array' => ':Attribute harus berisi :size item.',
        'file' => 'Ukuran :attribute harus :size KB.',
        'numeric' => ':Attribute harus :size.',
        'string' => ':Attribute harus :size karakter.',
    ],
    'string' => ':Attribute harus berupa teks.',
    'unique' => ':Attribute sudah dipakai.',
    'url' => 'Format :attribute tidak benar.',

    'custom' => [],

    // Nama kolom yang tampil di pesan galat. Tambahkan di sini saat formulir baru dibuat.
    'attributes' => [
        'email' => 'email',
        'password' => 'kata sandi',
    ],
];
