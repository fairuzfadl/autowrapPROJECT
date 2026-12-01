# 317 Autowrap: Sistem Penjadwalan dan Manajemen Operasional

Aplikasi pemesanan berbasis kapasitas dan operasional harian untuk bengkel detailing mobil **317 Autowrap** (Cimahi). Proyek capstone Kelompok 20.

- Kerangka kerja: Laravel 12 (12.74), PHP 8.3, MySQL 8 (InnoDB)
- Antarmuka: Blade, Tailwind CSS, Alpine.js (dikerjakan tim UI)
- Pengujian: Pest, dengan **MySQL asli** (bukan SQLite) agar `FOR UPDATE`, `UNIQUE`, dan kolom tergenerasi teruji
- Dokumen rancangan ada di `../docs/` (PRD, SRS, SDD, UI/UX, task breakdown, keputusan S0)

## Prasyarat

| Kebutuhan | Versi | Catatan |
|---|---|---|
| PHP | 8.3 (Laragon: `C:\laragon\bin\php\php-8.3.27-nts-Win32-vs16-x64`) | **Jangan** memakai PHP XAMPP 8.2 yang ada di PATH Windows |
| Composer | 2.x | `C:\ProgramData\ComposerSetup\bin\composer` |
| MySQL | 8.0 (Laragon), `127.0.0.1:3306`, pengguna `root`, tanpa kata sandi | |
| Node.js | 22 (npm 10) | Untuk Vite dan Tailwind (tim UI) |
| Git | 2.x | Repositori ada di root proyek (satu tingkat di atas folder ini), bukan di `autowrap/` |

Ekstensi PHP yang dipakai: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `bcmath`, `curl`.

## Menyiapkan PHP 8.3 di terminal

Setiap sesi terminal, taruh PHP 8.3 Laragon di depan PATH.

Git Bash:

```bash
export PATH="/c/laragon/bin/php/php-8.3.27-nts-Win32-vs16-x64:$PATH"
php -v   # harus menampilkan PHP 8.3.27
```

PowerShell:

```powershell
$env:Path = "C:\laragon\bin\php\php-8.3.27-nts-Win32-vs16-x64;" + $env:Path
php -v
```

Dengan PATH di atas, `composer` otomatis memakai PHP 8.3.

## Setup pertama kali

Jalankan dari folder `autowrap/` (setelah PATH di atas diatur).

```bash
# 1. Dependensi PHP (termasuk Pest). Audit keamanan Composer tetap aktif, tidak ada pengecualian advisori.
composer install

# 2. Berkas lingkungan
cp .env.example .env
php artisan key:generate

# 3. Basis data. Buat dua basis data kosong, collation utf8mb4_unicode_ci:
#    autowrap317 (pengembangan) dan autowrap317_test (pengujian)
/c/laragon/bin/mysql/mysql-8.0.30-winx64/bin/mysql.exe -uroot -e "CREATE DATABASE IF NOT EXISTS autowrap317 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE IF NOT EXISTS autowrap317_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 4. Tabel + data demo
php artisan migrate:fresh --seed

# 5. Jalankan server pengembangan
php artisan serve        # http://localhost:8000
```

`.env` memakai `DB_DATABASE=autowrap317`. Pengujian memakai `autowrap317_test`, ditetapkan dan dipaksa di `phpunit.xml`
sehingga tes tidak pernah menyentuh basis data pengembangan.

### Pest

Pest 3 (`pestphp/pest`, `pestphp/pest-plugin-laravel`) sudah tercatat di `composer.json` dan terpasang oleh `composer install`
(dipasang pertama kali dengan `composer require pestphp/pest pestphp/pest-plugin-laravel --dev --with-all-dependencies`).

`tests/Pest.php` sudah ada (TestCase Laravel + `RefreshDatabase` untuk `Unit` dan `Feature`).

## Menjalankan tes

```bash
php artisan test                       # seluruh tes
php artisan test --filter=SchemaTest   # satu berkas / satu nama
./vendor/bin/pest tests/Unit           # langsung lewat Pest
```

`tests/bootstrap.php` menolak berjalan bila `DB_DATABASE` tidak berakhiran `_test`, supaya `migrate:fresh`
milik `RefreshDatabase` tidak pernah menghapus basis data pengembangan.

## Akun demo dan peran (hanya lokal)

`php artisan db:seed` membuat akun staf berikut. Kata sandi semuanya `password`.
**Hanya untuk pengembangan lokal**; ganti atau hapus sebelum deploy ke VPS.

| Peran | Email | Halaman awal | Boleh membuka |
|---|---|---|---|
| Pemilik | `pemilik@autowrap.test` | `/pemilik/laporan` | Halaman `/pemilik/*` |
| Kasir | `kasir@autowrap.test` | `/kasir/antrean` | Halaman `/kasir/*` |
| Teknisi | `teknisi@autowrap.test` | `/teknisi/tugas` | Halaman `/teknisi/*` |
| Teknisi (kedua) | `teknisi2@autowrap.test` | `/teknisi/tugas` | Halaman `/teknisi/*` |

Peran yang membuka halaman peran lain mendapat 403 ("Halaman ini khusus Pemilik.") dengan tombol kembali ke halaman
awalnya. Tamu diarahkan ke `/login`. Akun yang dinonaktifkan keluar otomatis pada permintaan berikutnya.

### Rute yang sudah ada (T-010)

| Rute | Akses | Keterangan |
|---|---|---|
| `GET /` | Publik | Penanda sementara dengan tautan "Masuk staf"; beranda sebenarnya (S1) menyusul |
| `GET /login`, `POST /login` | Tamu | S5. Maksimal 5 percobaan gagal per menit per email dan IP (`AuthService`); pengguna yang sudah masuk diarahkan ke halaman awalnya |
| `POST /logout` | Staf | Menghapus sesi dan token CSRF, lalu ke `/login` |
| `GET /kasir/antrean` | Kasir | Penanda; layar asli menyusul |
| `GET /teknisi/tugas` | Teknisi | Penanda; layar asli menyusul |
| `GET /pemilik/laporan` | Pemilik | Penanda; layar asli menyusul |
| `GET /dev/komponen` | Hanya `APP_ENV=local` | Halaman uji komponen Blade; 404 di lingkungan lain |

Rute baru yang dibatasi peran memakai `->middleware('role:kasir,pemilik')` (alias `role`, `App\Http\Middleware\RoleMiddleware`).
Pesan galat berbahasa Indonesia ada di `lang/id/`.

Nama staf dan pelanggan pada data demo fiktif. Harga layanan, takaran bahan, alamat ("Cimahi"), dan nomor WhatsApp
(`6281200000000`) adalah **nilai contoh bertanda TODO**, ganti dengan data dari mitra sebelum demo.

Seeder idempoten: aman dijalankan ulang (`php artisan db:seed`) tanpa menggandakan baris atau mereset saldo stok.

## Struktur penting

| Lokasi | Isi |
|---|---|
| `app/Enums/` | Enum string: `CarSize`, `Stage`, `Role`, `PaymentMethod`, `PaymentStatus`, `StockMovementType`, `PhotoType`, `ReminderStatus`, `ClaimStatus`, `BookingSource`, `MessageType`, `MessageChannel` |
| `app/Models/` | 23 model Eloquent, satu per tabel SDD 4.4 |
| `app/Support/` | M0 Core: `BusinessSettings`, `TimeHelper`, `BookingCodeGenerator`, `TokenGenerator` |
| `app/Providers/CoreServiceProvider.php` | Mendaftarkan `BusinessSettings` sebagai singleton |
| `database/migrations/` | 23 tabel SDD 4.4 + tabel bawaan Laravel (`sessions`, `cache`, `jobs`, ...) |
| `database/seeders/` | Data demo S0 |
| `database/factories/` | Pabrik: User, Customer, Vehicle, Service, WorkArea, Booking, Material |
| `tests/Unit`, `tests/Feature` | Pest |

## Konvensi

- Aturan bisnis hanya di kelas Service (`app/Services/...`), bukan di Controller atau Model (SDD bagian 6).
- Zona waktu aplikasi `Asia/Jakarta`; bahasa `id`. Semua waktu DATETIME disimpan sebagai waktu lokal WIB.
- Uang `DECIMAL(12,2)`; Eloquent mengembalikannya sebagai string (`'100000.00'`), jangan dibandingkan dengan `==` ke float.
- Kapasitas ditegakkan basis data: `UNIQUE (work_area_id, slot_start)` pada `booking_slots`.
- Pengurangan stok ganda dicegah kolom tergenerasi `stock_movements.active_out_key` (keputusan S0 #1).
- Basis data sengaja tanpa `branch_id` (NFR-09 ditunda).

## Cabang Git

Repositori Git berada di root proyek (`B:/sistem salon mobil`), bukan di `autowrap/`. Aturan cabang menyusul dari PM.
