<?php

/*
|--------------------------------------------------------------------------
| Ekspor laporan (T-408, FR-21)
|--------------------------------------------------------------------------
|
| Excel (.xlsx) dan CSV dibuat tanpa ext-zip maupun PhpSpreadsheet (lihat App\Support\Reports\XlsxWriter).
|
*/

return [

    'csv' => [

        /*
         | Pemisah kolom CSV: ";" (bawaan), "," , "|", atau "tab". Excel berbahasa Indonesia memakai titik koma
         | sebagai pemisah daftar; dengan koma, berkas yang dibuka dengan klik ganda menumpuk semua kolom di
         | kolom A. Ganti ke "," bila CSV akan dibaca aplikasi bergaya Amerika.
         */
        'delimiter' => env('REPORT_CSV_DELIMITER', ';'),

        /*
         | Awali berkas dengan BOM UTF-8 agar Excel membaca huruf dengan benar.
         */
        'bom' => (bool) env('REPORT_CSV_BOM', true),

    ],

];
