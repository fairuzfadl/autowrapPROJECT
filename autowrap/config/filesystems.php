<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Disk privat (foto pengerjaan, nota). `serve` dimatikan agar rute bawaan /storage/{path}
            // (GET dan PUT, storage.local) tidak ada: berkas hanya disajikan lewat rute terotorisasi
            // (PhotoService::streamResponse). Tidak ada kode yang membuat URL bertanda tangan.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // Cadangan basis data harian (T-411, NFR-05). Dua disk TERPISAH: salinan di server dan salinan offsite.
        // Keduanya hanya berisi berkas terenkripsi (App\Support\Backup\BackupCipher) dan tidak pernah disajikan lewat web.
        // `throw` menyala agar kegagalan menulis menjadi galat yang dicatat dan diberitahukan, bukan hilang diam-diam.
        'backups' => [
            'driver' => 'local',
            'root' => env('BACKUP_ROOT', storage_path('app/backups')),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        // Salinan offsite: di produksi arahkan BACKUP_OFFSITE_ROOT ke volume atau mesin lain (mis. mount NFS/SFTP).
        // Bawaan ini hanya folder lain di mesin yang sama agar pengembangan lokal berjalan; BUKAN perlindungan offsite.
        'backups_offsite' => [
            'driver' => 'local',
            'root' => env('BACKUP_OFFSITE_ROOT', storage_path('app/backups-offsite')),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
