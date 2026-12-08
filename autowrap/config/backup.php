<?php

/*
|--------------------------------------------------------------------------
| Cadangan basis data harian (T-411, NFR-05, SDD 3.8 BackupJob)
|--------------------------------------------------------------------------
|
| BackupJob 02.00 Asia/Jakarta (routes/console.php): mysqldump --single-transaction, dimampatkan (gzip),
| dienkripsi (AES-256-GCM, App\Support\Backup\BackupCipher), disimpan di disk lokal dan disalin ke disk offsite,
| lalu cadangan yang lebih tua dari `retention_days` dibuang. Perintah manual: backup:run, backup:list,
| backup:verify, backup:restore, backup:key.
|
*/

$windows = PHP_OS_FAMILY === 'Windows';

// Jam jalan harian harus "J:MM" atau "JJ:MM" (00:00-23:59); isian lain jatuh ke 02:00 agar penjadwal tidak salah jalan.
$time = (string) env('BACKUP_TIME', '02:00');
$time = preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $time) === 1 ? $time : '02:00';

return [

    /*
     | Matikan penjadwalan harian (mis. di mesin pengembangan). Perintah manual tetap berjalan.
     */
    'enabled' => (bool) env('BACKUP_ENABLED', true),

    /*
     | Jam jalan harian (H:i, zona Asia/Jakarta).
     */
    'time' => $time,

    /*
     | Yang disimpan adalah `retention_days` hari kalender terakhir (hari ini termasuk; 14 berarti 14 tanggal
     | berturut-turut, SDD 4.1 "retensi 14 hari"). Yang lebih lama dibuang, tetapi hanya SETELAH cadangan baru
     | berhasil dibuat, diperiksa ulang, dan disalin. `min_keep` cadangan terbaru tidak pernah dibuang berapa
     | pun umurnya (jaring pengaman bila cadangan gagal berhari-hari atau jam server melompat). Nilai di bawah 1
     | dipaksa menjadi 1.
     */
    'retention_days' => max(1, (int) env('BACKUP_RETENTION_DAYS', 14)),
    'min_keep' => max(1, (int) env('BACKUP_MIN_KEEP', 3)),

    /*
     | Disk salinan di server dan disk offsite (config/filesystems.php: `backups`, `backups_offsite`).
     | Berkas diletakkan pada `directory` di dalam disk.
     */
    'disk' => env('BACKUP_DISK', 'backups'),
    'offsite_disk' => env('BACKUP_OFFSITE_DISK', 'backups_offsite'),
    'directory' => env('BACKUP_DIRECTORY', 'database'),

    /*
     | Kunci enkripsi: "base64:" + 32 byte atau lebih. Buat dengan `php artisan backup:key`. WAJIB diisi dan
     | disimpan juga di luar server (pengelola kata sandi atau salinan tercetak): tanpa kunci ini cadangan
     | tidak dapat dibuka. Sengaja terpisah dari APP_KEY agar cadangan tetap dapat dipulihkan di server lain.
     */
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

    /*
     | Lokasi biner klien MySQL. Bawaan Windows mengikuti Laragon; di Linux (VPS) cukup `mysqldump` dan `mysql`
     | bila ada di PATH, atau tulis jalur lengkapnya (mis. /usr/bin/mysqldump).
     */
    'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH', $windows ? 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe' : 'mysqldump'),
    'mysql_path' => env('BACKUP_MYSQL_PATH', $windows ? 'C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' : 'mysql'),

    /*
     | Opsi mysqldump, dipisah spasi, bentuk --opsi=nilai. --single-transaction (SDD 3.10.11) mengambil dump yang
     | konsisten tanpa mengunci tabel. --no-tablespaces perlu bila akun basis data tidak punya hak PROCESS; hapus
     | opsi itu bila memakai MariaDB (tidak dikenal). Tambahkan --routines --events bila kelak ada rutin atau event.
     | JANGAN pakai --skip-comments: cadangan dianggap utuh hanya bila baris penutup "-- Dump completed" ada.
     */
    'mysqldump_options' => env('BACKUP_MYSQLDUMP_OPTIONS', '--single-transaction --quick --hex-blob --no-tablespaces --default-character-set=utf8mb4'),

    /*
     | Batas waktu satu proses mysqldump atau mysql (detik).
     */
    'timeout' => (int) env('BACKUP_TIMEOUT', 900),

    /*
     | Kirim email ke semua Pemilik aktif bila cadangan gagal (SDD 3.8: "IF gagal THEN alert(email pemilik)").
     | Memakai konfigurasi email aplikasi (MAIL_*).
     */
    'alert_owner' => (bool) env('BACKUP_ALERT_OWNER', true),

    /*
     | Folder kerja sementara (dibuat dan dibersihkan setiap proses; berisi dump mentah sesaat).
     */
    'temp_directory' => env('BACKUP_TEMP_DIRECTORY', storage_path('app/backup-tmp')),

];
