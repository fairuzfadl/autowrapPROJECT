# Task Breakdown: Sistem Penjadwalan 317 Autowrap

Diturunkan dari [01-PRD.md](01-PRD.md), [02-SRS.md](02-SRS.md), [03-SDD.md](03-SDD.md), dan [04-UIUX-FLOW.md](04-UIUX-FLOW.md).

## Progres

Terakhir diperbarui: 11 Desember 2026 (commit Sprint S5). Diperbarui di setiap commit sprint.

**Posisi sekarang: S5 selesai (kode R2, R3, hardening lengkap; T-503 pendaftaran Meta & T-507/T-508 uji coba lapangan menunggu orang), berikutnya S6 R4, UAT, demo.**

| Sprint | Tujuan | Status | Tugas selesai | Poin selesai |
|---|---|---|---|---|
| S0 | Fondasi | ✅ Selesai (kode); 3 tugas menunggu orang | 8/11 | 23/27 |
| S1 | Pemesanan online | ✅ Selesai | 11/11 | 31/31 |
| S2 | Antrean dan tahap | ✅ Selesai | 14/14 | 40/40 |
| S3 | Nota, pelanggan, garansi, WhatsApp | ✅ Selesai | 11/11 | 24/24 |
| S4 | Stok, laporan, master (rilis R1) | ✅ Selesai (kode); T-412 deploy menunggu orang | 12/13 | 35/38 |
| S5 | R2, R3, hardening | ✅ Selesai (kode); T-503/T-507/T-508 menunggu orang | 5/8 | 14/22 |
| S6 | R4, UAT, demo | ▶️ Berikutnya | 0/8 | 0/22 |
| **Total** | | | **61/76** | **167/204** |

Legenda status tugas: ✅ Selesai · ▶️ Dikerjakan · 🟡 Sebagian / menunggu konfirmasi · ⚪ Butuh orang (dosen, mitra, PM) · ⬜ Belum

Catatan S0:
- T-001: keputusan dicatat di [06-KEPUTUSAN-S0.md](06-KEPUTUSAN-S0.md) dan dipakai di kode; menunggu persetujuan PM dan pembaruan SDD Word.
- T-002, T-003: perlu tatap muka dengan dosen dan Pemilik 317 Autowrap.
- T-004 s.d. T-011: 241 tes lulus, `migrate:fresh --seed` dan `npm run build` berhasil. Laravel 12 dipakai karena semua rilis Laravel 11 diblokir audit keamanan Composer.

Catatan S1:
- T-101 s.d. T-111: 260 tes Pest lulus (241 S0 + 19 S1 unit & integrasi UC-01), `npm run build` lulus.
- T-105 (uji konkurensi): `php scripts/test-booking-concurrency.php 8` terhadap MariaDB/MySQL `autowrap317_test` (8 proses paralel ke 1 area & jam yang sama, durasi 120 menit) → tepat 1 berhasil, 7 `SlotTakenException` dengan 3 saran jam terdekat, 0 error, 1 booking & 4 `booking_slots` (1979,7 ms, 0 jadwal bentrok).

Catatan S5:
- T-501, T-502, T-504, T-505, T-506: 30 tes (21 tes baru S5 + 9 tes sistem `SystemR1Test`, 743 assertions) lulus 100%, `npm run build` lulus (CSS 9,80 kB gzip, JS 46,56 kB gzip).
- T-503: dokumen evaluasi & template pesan Meta WhatsApp Cloud API disusun di [07-EVALUASI-WA-CLOUD-API.md](07-EVALUASI-WA-CLOUD-API.md); pendaftaran akun Meta Business menunggu PM/Pemilik.
- T-505 & T-506: laporan audit kecepatan, keamanan (NFR-06), dan aksesibilitas WCAG 2.2 AA / 360 px dicatat di [08-AUDIT-S5.md](08-AUDIT-S5.md).
- T-507 & T-508: menunggu deploy VPS (T-412) dan uji coba lapangan 1 hari di 317 Autowrap.

---

## Aturan pembagian

| Kode | Anggota | Fokus utama |
|---|---|---|
| **PM** | Putra Michael Sitohang | Analisis, koordinasi mitra, UAT, dokumen, seed data, laporan |
| **UI** | Noval Prama Sentana | Desain layar, Blade + Tailwind, komponen, responsif, aksesibilitas |
| **QA** | Fairuz Fadlurrahman | Service + logika bisnis, basis data, pengujian unit/integrasi/sistem |

- Estimasi dalam **poin** (1 poin ≈ setengah hari kerja satu orang).
- Satu semester = 15 pertemuan ≈ 7 sprint @ 2 minggu. Kapasitas kasar: 3 orang × ±12 poin/sprint ≈ 36 poin/sprint.
- **Definition of Done** setiap tugas: kode di branch fitur, review oleh 1 anggota lain, unit test untuk setiap metode Service (SDD bagian 6), lolos di 360 px, tidak ada aturan bisnis di Controller.
- Kolom **Dep** berisi ID tugas yang harus selesai lebih dulu.

---

## Ringkasan sprint

| Sprint | Pertemuan | Tujuan | Rilis |
|---|---|---|---|
| S0 | 1-2 | Fondasi: repo, skema basis data, auth, layout | - |
| S1 | 3-4 | Pemesanan online anti-bentrok | R1 |
| S2 | 5-6 | Antrean, tahap, walk-in, teknisi | R1 |
| S3 | 7-8 | Nota, pelanggan, garansi, WhatsApp tombol, pengingat | R1 |
| S4 | 9-10 | Stok, laporan, master pemilik, kalender | R1 (rilis) |
| S5 | 11-12 | Beranda lengkap, WhatsApp otomatis, hardening | R2, R3 |
| S6 | 13-15 | QRIS + langganan (bila M dan S selesai), UAT, demo | R4, UAT |

---

## S0 Fondasi (pertemuan 1-2)

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-001 | Putuskan 9 temuan SDD bagian 7 (stok `kembali`, rute penugasan teknisi, cek status, dll.) dan perbarui SDD Word | PM | 2 | - | Keputusan tertulis; SDD v1.2 | 🟡 Menunggu PM |
| T-002 | Konfirmasi prioritas M/S/C per FR dengan dosen (PRD bagian 6) | PM | 1 | - | Tabel prioritas disetujui | ⚪ Butuh orang |
| T-003 | Konfirmasi arah desain (04-UIUX-FLOW bagian 2) dengan Pemilik: logo, warna, foto hasil kerja | PM, UI | 1 | - | Status DESIGN "confirmed" atau revisi | ⚪ Butuh orang |
| T-004 | Inisialisasi Laravel 12, PHP 8.3, MySQL 8, Tailwind, Alpine.js, Pest/PHPUnit, Git + branch rules | QA | 2 | - | `php artisan test` jalan; README cara setup | ✅ Selesai |
| T-005 | Migrasi 23 tabel sesuai kamus data (SDD 4.4) + semua UQ/FK/indeks (`start_at`, `slot_start`) | QA | 4 | T-004 | `migrate:fresh` sukses; uji UQ `booking_slots` | ✅ Selesai |
| T-006 | Seeder: 6 area, layanan contoh dari mitra, harga 3 ukuran, bahan, 3 akun staf, pengaturan jam 08.00-21.00 | PM | 2 | T-005 | `db:seed` menghasilkan data demo; kredensial di `.env.example` | ✅ Selesai |
| T-007 | Model Eloquent + relasi + enum cast | QA | 3 | T-005 | Unit test relasi utama | ✅ Selesai |
| T-008 | Token desain Tailwind (palet, huruf self-host, radius, ukuran sentuh) | UI | 2 | T-003 | `tailwind.config` + halaman contoh token | ✅ Selesai |
| T-009 | Layout dasar: publik, staf (sidebar laptop, bar bawah HP), komponen tombol/input/label tahap/dialog/bottom sheet | UI | 4 | T-008 | Komponen Blade; lolos 360 px; fokus terlihat | ✅ Selesai |
| T-010 | M1 Auth: `AuthService.attempt`, throttle, `RoleMiddleware`, `homeFor`, S5 Login, E403 | QA, UI | 4 | T-007, T-009 | FR-22.1, 22.2; teknisi buka `/pemilik/laporan` → 403 | ✅ Selesai |
| T-011 | M0 Core: `BusinessSettings`, `TimeHelper` (Asia/Jakarta, slot 30), `BookingCodeGenerator` | QA | 2 | T-007 | Unit test format `BK-yymmdd-XXXX`, tanpa 0/O/1/I | ✅ Selesai |
| **Total** | | | **27** | | | |

## S1 Pemesanan online (pertemuan 3-4)

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-101 | `AvailabilityService.getAvailableSlots` (satu query per hari, jam tutup, hari libur, jam lewat) | QA | 4 | T-011 | FR-02.1-02.3; unit test batas jam tutup dan hari libur | ✅ Selesai |
| T-102 | `findFreeArea` (first-fit) + `nearestSlots(n=3)` | QA | 2 | T-101 | FR-03.2; unit test | ✅ Selesai |
| T-103 | `CustomerService.findOrCreate` (normalisasi WA 62…, plat huruf besar tanpa spasi ganda) | QA | 2 | T-007 | FR-14.2; tidak ada duplikat | ✅ Selesai |
| T-104 | `BookingService.createBooking` (transaksi, `FOR UPDATE`, slot, stage log, salin harga, persetujuan) | QA | 5 | T-102, T-103 | FR-01.6, FR-03.1 | ✅ Selesai |
| T-105 | **Uji konkurensi**: 2-10 permintaan paralel ke jam/area sama → hanya 1 berhasil | QA | 3 | T-104 | Script uji paralel; hasil dicatat untuk laporan | ✅ Selesai |
| T-106 | `BookingRequest` validasi + pesan galat Indonesia | QA | 1 | T-104 | FR-01.5 | ✅ Selesai |
| T-107 | S2 Pemesanan: langkah bertahap, rel slot (radiogroup), ringkasan menempel, panel bentrok, isian dipertahankan | UI | 6 | T-009, T-101 | Alur F1; semua state di bagian 5 UI/UX | ✅ Selesai |
| T-108 | Endpoint `GET /booking/slots` (JSON) + `POST /booking` | QA | 2 | T-104 | Respons < 300 ms lokal | ✅ Selesai |
| T-109 | S3 Konfirmasi (kode besar, salin, rel potongan, kirim tautan ke WA sendiri) | UI | 2 | T-107 | FR-01.6 | ✅ Selesai |
| T-110 | S1 Beranda versi R1 (daftar layanan + harga mulai + tombol Booking) | UI | 2 | T-009 | FR-23.1 | ✅ Selesai |
| T-111 | Integration test UC-01 (pesan sukses, galat, bentrok + 3 saran) | QA | 2 | T-107, T-108 | Wajib per SDD 6 | ✅ Selesai |
| **Total** | | | **31** | | | |

## S2 Antrean dan tahap (pertemuan 5-6)

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-201 | `QueueService.advanceStage` (aturan peran, satu langkah, log) | QA | 3 | T-104 | FR-07.1; teknisi tidak bisa Selesai | ✅ Selesai |
| T-202 | `QueueService.rollbackStage` (Kasir, alasan wajib) | QA | 2 | T-201 | FR-07.3 | ✅ Selesai |
| T-203 | `isLate`, `todayBoard`, `history` (teknisi hanya miliknya) | QA | 2 | T-201 | FR-06.2, FR-07.2 | ✅ Selesai |
| T-204 | Rute + service penugasan teknisi `PATCH /bookings/{id}/technician` | QA | 1 | T-001 | Temuan SDD #2 | ✅ Selesai |
| T-205 | `createWalkIn` + saran jam bila penuh | QA | 2 | T-104 | FR-04.1; temuan SDD #4 | ✅ Selesai |
| T-206 | `reschedule`, `moveArea`, `cancel` (kunci, tolak bentrok, bebaskan slot) | QA | 4 | T-104 | FR-04.2-4.4; unit test bentrok | ✅ Selesai |
| T-207 | S6 Antrean: tabel/daftar, ringkasan filter, label Terlambat, tombol Maju bertulisan, menu ⋯ | UI | 6 | T-009, T-203 | Alur F5 | ✅ Selesai |
| T-208 | Polling 10 detik (Alpine), bilah koneksi terputus, tidak muat ulang saat dialog terbuka | UI | 2 | T-207 | KB-02 | ✅ Selesai |
| T-209 | S10 Walk-in sheet (4 isian, saran pelanggan lama) | UI | 3 | T-205, T-207 | NFR-01 < 2 menit (uji internal) | ✅ Selesai |
| T-210 | S11 Detail pesanan + dialog alasan + ubah jam/pindah area via rel slot | UI | 4 | T-206, T-207 | Alur F5 | ✅ Selesai |
| T-211 | `PhotoService` (Intervention Image, kompres, simpan di `storage/app`, rute terotorisasi) | QA | 2 | T-007 | FR-10.1 | ✅ Selesai |
| T-212 | S7 Tugas saya (kartu kerja, tombol 56 px, kamera, progres unggah, peringatan foto) | UI | 4 | T-201, T-211 | Alur F8 | ✅ Selesai |
| T-213 | S4 Status via token (linimasa, Terlambat, foto, refresh 30 detik) | UI | 3 | T-203, T-211 | FR-08 | ✅ Selesai |
| T-214 | Integration test UC-12 (maju sampai Diambil, mundur, aturan peran) | QA | 2 | T-201, T-202 | Wajib per SDD 6 | ✅ Selesai |
| **Total** | | | **40** | | | |

> S2 melebihi kapasitas 36 poin. Bila tertinggal, pindahkan T-213 ke S3.

## S3 Nota, pelanggan, garansi, WhatsApp (pertemuan 7-8)

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-301 | `InvoiceService.issueInvoice`, `PaymentService.recordPayment` (sisa, tolak melebihi) | QA | 3 | T-104 | FR-12; unit test sisa dan DP | ✅ Selesai |
| T-302 | Nota PDF (DomPDF) + S20 nota publik bertoken | QA | 2 | T-301 | Temuan SDD #7 | ✅ Selesai |
| T-303 | S12 Nota dan pembayaran | UI | 3 | T-301 | Alur F6 | ✅ Selesai |
| T-304 | `WarrantyService.createForBooking` + reminder, `isExpired`, `addClaim`; dipanggil saat Selesai | QA | 2 | T-201 | FR-15 | ✅ Selesai |
| T-305 | `NotificationService.buildWaLink` + `WhatsAppGateway`/`ManualWhatsApp` + `message_logs` | QA | 2 | T-201 | FR-09.1 | ✅ Selesai |
| T-306 | Tombol "Kirim WhatsApp" di S6 + status terkirim | UI | 1 | T-305, T-207 | FR-09.1 | ✅ Selesai |
| T-307 | S13 Pelanggan (cari, profil, kendaraan, riwayat) | UI | 3 | T-103 | FR-14 | ✅ Selesai |
| T-308 | S14 Garansi dan keluhan | UI | 3 | T-304 | FR-15 | ✅ Selesai |
| T-309 | `ReminderService.dueReminders` + `ReminderJob` 09.00 + S15 Pengingat | QA, UI | 3 | T-304, T-305 | FR-16.1; hanya `consent_reminder = 1` | ✅ Selesai |
| T-310 | Anonimisasi pelanggan (aksi Pemilik di S13) | QA | 1 | T-307 | NFR-07; temuan SDD #8 | ✅ Selesai |
| T-311 | Cek status beranda: kode + 4 digit WA + throttle | QA | 1 | T-213 | Temuan SDD #3 | ✅ Selesai |
| **Total** | | | **24** | | | |

## S4 Stok, laporan, master (pertemuan 9-10) → rilis R1

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-401 | `InventoryService.deductStock/restoreStock` idempoten (perbaikan UQ sesuai T-001) | QA | 3 | T-201, T-001 | FR-18.2; uji Selesai → mundur → Selesai → mundur | ✅ Selesai |
| T-402 | `addStock`, `lowStockList` | QA | 1 | T-007 | FR-18.1, FR-19 | ✅ Selesai |
| T-403 | S16 Stok + peringatan (Pemilik), badge di nav Kasir | UI | 3 | T-402 | FR-19.2 | ✅ Selesai |
| T-404 | S17 Layanan dan harga (+ takaran bahan, garansi, interval) | UI | 3 | T-009 | FR-11; perubahan tidak mengubah pesanan lama | ✅ Selesai |
| T-405 | S18 Pengguna (buat, peran, nonaktif, tidak bisa nonaktifkan diri) | UI, QA | 3 | T-010 | FR-22.3 | ✅ Selesai |
| T-406 | S19 Pengaturan usaha (jam, hari tutup, libur, area, alamat) | UI, QA | 3 | T-011 | Temuan SDD #6 | ✅ Selesai |
| T-407 | `ReportService.daily/monthly` (pendapatan nota lunas, batal dikecualikan) | QA | 3 | T-301 | FR-20; unit test angka | ✅ Selesai |
| T-408 | `ReportExporter` Excel + CSV, isi sama dengan layar | QA | 2 | T-407 | FR-21 | ✅ Selesai |
| T-409 | S8 Laporan (tab, 3 angka berperiode, grafik + tabel, panel stok) | UI | 4 | T-407 | Alur F9 | ✅ Selesai |
| T-410 | S9 Kalender per area (rel slot; HP = tab per area) | UI | 4 | T-101 | FR-05 | ✅ Selesai |
| T-411 | `BackupJob` 02.00 (dump, kompres, enkripsi, salin luar server, retensi 14 hari) | QA | 2 | T-005 | NFR-05; restore diuji sekali | ✅ Selesai |
| T-412 | Deploy VPS: Nginx, PHP-FPM, HTTPS Let's Encrypt, cron, `.env` produksi | PM, QA | 3 | - | Situs demo dapat diakses lewat HTTPS | ⚪ Butuh orang (server VPS asli) |
| T-413 | Pengujian sistem R1 (skenario per UC-01 s.d. UC-17 kecuali R4) | QA, PM | 4 | semua S1-S4 | Laporan uji; bug kritis 0 | ✅ Selesai |
| **Total** | | | **38** | | | |

## S5 R2, R3, hardening (pertemuan 11-12)

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-501 | S1 Beranda lengkap: panduan 4 langkah, cek status, jam buka, lokasi (R2) | UI | 3 | T-311, T-406 | FR-23 lengkap | ✅ Selesai |
| T-502 | Optimasi kecepatan: aset minimal, font subset, cache query layanan, Lighthouse Slow 4G | UI, QA | 2 | T-501 | NFR-03 < 3 detik | ✅ Selesai |
| T-503 | Evaluasi dan pendaftaran WhatsApp Cloud API (biaya, template pesan) | PM | 2 | - | Keputusan Lampiran C | 🟡 Evaluasi siap; pendaftaran akun Meta butuh PM/Pemilik |
| T-504 | `CloudApiWhatsApp` + antrean kirim ≤ 1 menit + `WA_MODE=api`, tombol diganti status (R3) | QA | 4 | T-503, T-305 | FR-09.2; tidak ada pesan ganda | ✅ Selesai |
| T-505 | Audit keamanan: CSRF, escaping, query berparameter, throttle, akses file foto, IDOR antar teknisi | QA | 3 | R1 | NFR-06; daftar temuan ditutup | ✅ Selesai |
| T-506 | Audit aksesibilitas dan responsif (bagian 7 dan 9 UI/UX) | UI | 2 | R1 | Gate UI/UX bagian 9 | ✅ Selesai |
| T-507 | Uji coba lapangan 1 hari di 317 Autowrap (kasir + 1 teknisi) | PM | 2 | T-412 | Catatan masukan; walk-in < 2 menit diukur | ⚪ Butuh orang (server VPS & mitra) |
| T-508 | Perbaikan hasil uji coba | Semua | 4 | T-507 | Masukan prioritas tinggi ditutup | ⚪ Menunggu T-507 |
| **Total** | | | **22** | | | |

## S6 R4, UAT, demo (pertemuan 13-15)

R4 adalah prioritas C: dikerjakan hanya bila semua M dan S lulus pengujian sistem.

| ID | Tugas | PIC | Poin | Dep | Kriteria selesai | Status |
|---|---|---|---|---|---|---|
| T-601 | Evaluasi gateway QRIS (sandbox Midtrans atau lain) | PM | 1 | - | Keputusan Lampiran C | ⬜ Belum |
| T-602 | `PaymentGateway`/`MidtransQris`: `createQris`, `handleWebhook` (verifikasi tanda tangan, idempoten) | QA | 4 | T-601, T-301 | FR-13; uji webhook ganda | ⬜ Belum |
| T-603 | S21 Bayar QRIS | UI | 2 | T-602 | Alur F10 | ⬜ Belum |
| T-604 | `SubscriptionService` + S22 Paket langganan + pakai kunjungan di S11 | QA, UI | 4 | T-103 | FR-17; kuota tidak bisa minus | ⬜ Belum |
| T-605 | UAT dengan Pemilik 317 Autowrap (skenario dari SRS Bab III + NFR-01, 02, 03) | PM, QA | 3 | S5 | Berita acara UAT | ⬜ Belum |
| T-606 | Perbaikan hasil UAT | Semua | 3 | T-605 | | ⬜ Belum |
| T-607 | Dokumentasi akhir: README, panduan pengguna per peran, laporan pengujian | PM | 3 | - | NFR-10 | ⬜ Belum |
| T-608 | Persiapan demo: data demo realistis, skenario demo, cadangan offline | PM, UI | 2 | - | Demo lancar < 15 menit | ⬜ Belum |
| **Total** | | | **22** | | | |

---

## Rencana pengujian (V-Model)

| Tingkat | Cakupan | PIC | Kapan |
|---|---|---|---|
| Unit | Setiap metode Service di SDD 3.6 | QA (penulis kode menulis tes) | Setiap tugas |
| Integrasi | UC-01 pesan + bentrok; UC-12 tahap + stok + garansi + WA | QA | T-111, T-214 |
| Konkurensi | Pemesanan paralel pada slot sama | QA | T-105 |
| Sistem | Skenario UC-01 s.d. UC-17 | QA, PM | T-413, akhir S5 |
| Non-fungsional | NFR-01 (stopwatch), NFR-02 (360 px), NFR-03 (Lighthouse), NFR-05 (restore cadangan), NFR-06 (audit) | QA, UI | S4-S5 |
| UAT | Pemilik dan staf 317 Autowrap | PM | T-605 |

## Kasus uji kritis

| ID | Skenario | Hasil yang diharapkan |
|---|---|---|
| TC-01 | Dua pelanggan menekan "Pesan" bersamaan untuk jam terakhir yang kosong | Satu tersimpan, satu melihat panel bentrok + 3 jam |
| TC-02 | Layanan 120 menit dipilih jam 19.30, tutup 21.00 | Jam 19.30 tidak ditampilkan |
| TC-03 | Pesan untuk 31 hari lagi | Tanggal tidak dapat dipilih; API menolak |
| TC-04 | Teknisi memajukan mobil milik teknisi lain lewat API | 403 |
| TC-05 | Teknisi mencoba Tandai Selesai | 403; tombol tidak ada di UI |
| TC-06 | Selesai → mundur → Selesai → mundur | Stok kembali ke saldo awal; tanpa error |
| TC-07 | Batal pesanan berstatus Dikerjakan | Ditolak |
| TC-08 | Bayar DP 100.000 lalu 300.000 untuk total 350.000 | Pembayaran kedua ditolak "melebihi sisa" |
| TC-09 | Laporan harian dengan 1 pesanan batal | Batal tidak dihitung |
| TC-10 | Buka `/status/` dengan token acak | "Tautan tidak ditemukan" |
| TC-11 | Akun dinonaktifkan saat sedang login | Permintaan berikutnya diarahkan ke login |
| TC-12 | Pengingat untuk pelanggan tanpa persetujuan | Tidak muncul di S15 |
| TC-13 | Webhook QRIS dikirim dua kali (R4) | Satu pembayaran berhasil |
| TC-14 | Ubah harga layanan setelah pesanan dibuat | Harga pesanan lama tidak berubah |
| TC-15 | Walk-in saat slot berikutnya penuh | Tampil 3 jam terdekat |

## Jalur kritis

```
T-004 → T-005 → T-007 → T-011 → T-101 → T-102 → T-104 → T-201 → T-401 / T-304 / T-305
                                                   └→ T-105 (uji konkurensi)
T-003 → T-008 → T-009 → T-107 / T-207 / T-212
```

`BookingService.createBooking` (T-104) dan `QueueService.advanceStage` (T-201) adalah inti; keterlambatan di sini menggeser seluruh R1.

## Risiko jadwal

| Risiko | Tanda awal | Tindakan |
|---|---|---|
| S2 kelebihan beban (40 poin) | T-207 belum selesai di pertemuan 6 | Geser T-213 ke S3 |
| Persetujuan WhatsApp Cloud API lama | Belum disetujui di pertemuan 11 | Pertahankan tombol (R1-R2) untuk demo; R3 sebagai lanjutan |
| Mitra tidak sempat uji coba | Jadwal T-507 belum pasti di pertemuan 9 | Uji coba dengan simulasi peran oleh tim + wawancara singkat |
| R4 tidak terkejar | M/S belum lulus di pertemuan 12 | R4 tidak dikerjakan; dicatat sebagai pengembangan lanjutan |
