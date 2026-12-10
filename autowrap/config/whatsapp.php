<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mode Pengiriman WhatsApp (FR-09.1 & FR-09.2)
    |--------------------------------------------------------------------------
    |
    | - 'manual' (R1-R2): Kasir mengirim lewat tombol wa.me (ManualWhatsApp).
    | - 'api'    (R3)   : Sistem mengirim otomatis <= 1 menit lewat WhatsApp
    |                     Cloud API (CloudApiWhatsApp), tombol wa.me diganti status.
    |
    */
    'mode' => env('WA_MODE', 'manual'),

    'cloud_api' => [
        'base_url' => env('WA_CLOUD_BASE_URL', 'https://graph.facebook.com/v21.0'),
        'phone_number_id' => env('WA_CLOUD_PHONE_NUMBER_ID', ''),
        'access_token' => env('WA_CLOUD_ACCESS_TOKEN', ''),
        'timeout' => (int) env('WA_CLOUD_TIMEOUT', 10),
        'use_template' => filter_var(env('WA_CLOUD_USE_TEMPLATE', false), FILTER_VALIDATE_BOOL),
        'language_code' => env('WA_CLOUD_LANGUAGE_CODE', 'id'),
        'templates' => [
            'selesai' => env('WA_TEMPLATE_SELESAI', 'mobil_selesai'),
            'pengingat' => env('WA_TEMPLATE_PENGINGAT', 'pengingat_perawatan'),
        ],
    ],

];
