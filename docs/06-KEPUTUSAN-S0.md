# Keputusan Sprint S0 (T-001)

**Status: usulan orkestrator, menunggu konfirmasi PM (Putra).** Keputusan ini dipakai untuk implementasi S0 karena memengaruhi skema basis data. Bila PM menolak salah satunya, buat migrasi perubahan.

Sumber: [03-SDD.md](03-SDD.md) bagian 7.

| No | Temuan | Keputusan yang dipakai di kode |
|---|---|---|
| 1 | UQ `stock_movements (booking_id, material_id, type)` membuat mundur dari Selesai dua kali gagal | Hapus UQ tiga kolom. Tambah kolom `reversed_at DATETIME NULL` pada baris `keluar`. Idempotensi dijaga dengan kolom tergenerasi `active_out_key` = `CONCAT(booking_id,'-',material_id)` bila `type='keluar' AND reversed_at IS NULL`, selain itu NULL, dengan UNIQUE. `restoreStock` mengisi `reversed_at` dan menyisipkan baris `kembali` (tanpa UQ) |
| 2 | Tidak ada rute penugasan teknisi | Tambah `PATCH /bookings/{id}/technician` (Kasir). Implementasi di S2 (T-204) |
| 3 | Cek status dengan kode booking dapat ditebak | Cek status beranda memakai kode booking + 4 digit terakhir WhatsApp, throttle 5/menit. Implementasi S3 (T-311) |
| 4 | Walk-in penuh tanpa saran | `createWalkIn` melempar `SlotTakenException` berisi `nearestSlots`, sama dengan online (S2) |
| 5 | Ekspor laporan PDF vs Excel/CSV | Excel + CSV (sesuai SRS FR-21). PDF hanya untuk nota |
| 6 | Pengaturan usaha tanpa layar | Tambah `resource /pemilik/pengaturan` (S4, T-406). Seeder S0 mengisi nilai awal |
| 7 | Rute nota publik | Tambah `invoices.public_token CHAR(32) UQ` dan `GET /nota/{token}` (S3) |
| 8 | Anonimisasi tanpa rute | Aksi Pemilik di detail pelanggan (S3, T-310) |
| 9 | Rujukan "5.11" | Koreksi dokumen saja |

## Keputusan teknis tambahan S0

| Isu | Keputusan | Alasan |
|---|---|---|
| Versi PHP | PHP 8.3.27 dari Laragon (`C:\laragon\bin\php\php-8.3.27-nts-Win32-vs16-x64`) | Sesuai SDD; PHP di PATH (XAMPP 8.2) tidak dipakai |
| Folder aplikasi | `autowrap/` di root proyek | Root berisi `docs/` dan `.claude/`; Composer butuh folder kosong |
| Basis data | MySQL 8.0.30 Laragon, `autowrap317` (dev) dan `autowrap317_test` (tes) | Tes memakai MySQL asli agar `FOR UPDATE` dan UNIQUE teruji |
| Kerangka uji | Pest | Ringkas; didukung Laravel 12 |
| Auth | Session Laravel bawaan, tanpa Breeze/Jetstream | Tidak ada registrasi publik; layar login dirancang sendiri |
| `users.password_hash` | Kolom bernama `password` (konvensi Laravel), berisi hash bcrypt | Menghindari override `getAuthPassword`; isi tetap sesuai SDD |
| Font | Self-host via paket npm `@fontsource/plus-jakarta-sans` dan `@fontsource/jetbrains-mono` | NFR-03, tanpa CDN pihak ketiga |
| Versi Laravel | Laravel 12 (bukan 11) | Semua rilis Laravel 11 (EOL) diblokir audit keamanan Composer; diputuskan user 1 Des 2026 |
