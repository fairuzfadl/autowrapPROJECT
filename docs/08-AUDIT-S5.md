# Laporan Audit Sprint S5: Performa, Keamanan, dan Aksesibilitas

Dokumen ini mencatat hasil verifikasi **T-502 (Performa NFR-03)**, **T-505 (Audit Keamanan NFR-06)**, dan **T-506 (Audit Aksesibilitas & Responsif WCAG 2.2 AA / 360 px)**.

---

## 1. Optimasi Kecepatan (T-502, NFR-03 < 3 detik di 4G)

| Aspek | Implementasi | Hasil |
|---|---|---|
| **Cache katalog layanan publik** | `ServiceCatalogService::cachedPublicCatalog()` (`services.public_catalog`, TTL 3600 dtk) + invalidasi otomatis di `create/update/setActive` | 0 kueri DB layanan pada permintaan beranda berikutnya (teruji di `CatalogCacheTest`) |
| **Cache jumlah area kerja aktif** | `WorkAreaService::cachedActiveCount()` (`work_areas.active_count`, TTL 3600 dtk) + invalidasi otomatis di `create/rename/setActive` | 0 kueri DB jumlah area di beranda (teruji di `CatalogCacheTest`) |
| **Font self-host subset Latin** | `@fontsource/plus-jakarta-sans` (400, 600, 700) dan `@fontsource/jetbrains-mono` (500) tanpa CDN eksternal | Bebas latensi DNS/TLS pihak ketiga |
| **Ukuran bundel aset (`npm run build`)** | CSS Tailwind terpurifikasi (~9 kB gzip) + Alpine.js/app (~46 kB gzip) | Total aset < 60 kB gzip, sangat aman di Slow 4G (< 3 detik) |
| **Cek slot 1 kueri/hari** | `AvailabilityService::getAvailableSlots()` memakai 1 rentang kueri terindeks pada `booking_slots.slot_start` | Respons lokal < 100 ms |

---

## 2. Audit Keamanan (T-505, NFR-06)

Seluruh poin diaudit dan diuji otomatis di `tests/Feature/Security/SecurityAuditTest.php`:

| Area | Temuan & Mekanisme Perlindungan | Status |
|---|---|---|
| **CSRF** | Seluruh formulir POST/PATCH/DELETE memakai `@csrf` dan middleware `VerifyCsrfToken` Laravel | ✅ Lulus |
| **XSS / Output Escaping** | 0 penggunaan `{!! !!}` mentah di seluruh `resources/views/**/*.blade.php`; seluruh masukan user di-escape Blade `{{ }}` | ✅ Lulus |
| **SQL Injection** | Seluruh kueri memakai Eloquent ORM / query builder berparameter; uji payload `' OR 1=1 --` aman | ✅ Lulus |
| **Rate Limiting / Throttle** | Login staf dibatasi 5 percobaan/menit per email+IP (`AuthService`); `/cek-status` dibatasi 5 percobaan/menit per IP (`throttle:5,1,cek-status`) | ✅ Lulus |
| **Akses File Foto Privat** | Foto disimpan di disk privat `private_photos` (di luar `public/`), symlink `/storage` tidak dipakai; akses staf lewat `GET /photos/{photo}` + cek peran/kepemilikan; pelanggan lewat `GET /status/{trackingToken}/foto/{photo}` | ✅ Lulus |
| **IDOR & RBAC** | Teknisi hanya bisa melihat/memajukan tahap/unggah/hapus foto miliknya sendiri (403 untuk milik teknisi lain); Kasir ditolak di `/pemilik/*` dan anonimisasi (403); akun nonaktif otomatis logout | ✅ Lulus |
| **Security Headers** | Middleware `App\Http\Middleware\SecurityHeaders` menambahkan `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, dan `Referrer-Policy: strict-origin-when-cross-origin` pada seluruh respons web; rute privat menambahkan `Cache-Control: no-store` dan `X-Robots-Tag: noindex` | ✅ Lulus |

---

## 3. Audit Aksesibilitas & Responsif (T-506, UI/UX Bagian 7 & 9)

Diperiksa pada seluruh layar S1–S19 dan diuji otomatis di `tests/Feature/Accessibility/AccessibilityAuditTest.php`:

| Kriteria (UI/UX Bagian 7 & 9) | Verifikasi | Status |
|---|---|---|
| Bahasa dokumen & struktur landmark | `lang="id"`, skip link `#konten`, `<main id="konten">`, tepat satu `<h1>` di seluruh halaman publik & staf | ✅ Lulus |
| Kontrol semantik & rel slot | Rel slot S2 memakai `role="radiogroup"`, slot penuh `disabled` + teks `"Penuh"` + arsir `.hatch-full` | ✅ Lulus |
| Status tidak hanya warna | Semua tahap, label Terlambat, stok menipis, dan status WA disertai ikon SVG + teks | ✅ Lulus |
| Fokus & target sentuh | `:focus-visible` 2px ring; kelas `.touch` (≥ 44 px) di seluruh aksi dan `.touch-lg` (56 px) di tombol utama Teknisi | ✅ Lulus |
| Input ≥ 16 px & 360 px tanpa gulir samping | `input, select, textarea { font-size: 1rem; }`; layout mobile-first 1 kolom di 360 px; tabel/kalender HP beralih ke daftar/tab per area | ✅ Lulus |
| Tanpa klaim hype / angka palsu / foto stok | Beranda S1 hanya memuat fakta usaha dari `BusinessSettings`, layanan aktual, dan rel slot nyata | ✅ Lulus |
