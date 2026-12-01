# SDD: Sistem Penjadwalan dan Manajemen Operasional Berbasis Kapasitas

Versi Markdown dari `SDD_Kelompok_20_Capstone_Final (1).docx` (v1.1, 30 November 2026), kerangka adaptasi IEEE Std 1016-1998. Diagram UML (komponen, kelas, sekuens, aktivitas, state, deployment, paket, ERD, mockup S1-S8) tetap di dokumen Word. Bagian 7 berisi catatan review tim yang tidak ada di dokumen asli.

---

## 1. Pendahuluan

### 1.1 Tujuan dan pembaca

SDD menerjemahkan SRS v1.0 menjadi komponen, antarmuka, dan data yang siap diimplementasikan. Pembaca: tim pengembang (utama), QA (pengujian unit, integrasi, sistem), dosen pembimbing, Pemilik dan staf 317 Autowrap (Bab 2 dan 5).

### 1.2 Sasaran desain

| Sasaran | Sumber |
|---|---|
| Kapasitas area kerja ditegakkan oleh basis data | KB-01, NFR-05 |
| Staf dan pelanggan melihat informasi antrean yang sama | KB-02 |
| Administrasi harian ≤ 10 menit | KB-03 |
| Peringatan stok, garansi, pengingat | KB-04, KB-05, KB-07 |
| Tanpa langganan bulanan perangkat lunak; akses per peran | KB-08, KB-09 |

### 1.3 Metodologi

V-Model, desain berorientasi objek dengan UML (tanpa DFD).

| Tahap | Artefak | Pengujian pasangan |
|---|---|---|
| Kebutuhan | SRS v1.0 | UAT dengan Pemilik dan staf |
| Desain sistem | Arsitektur, use case, kelas, sekuens, aktivitas, state, deployment | Pengujian sistem |
| Desain rinci | Antarmuka layanan, komponen, data | Pengujian integrasi |
| Implementasi | Kode Laravel 12 | Pengujian unit |

### 1.4 Istilah tambahan

| Istilah | Arti |
|---|---|
| Slot | Satuan 30 menit pada satu area kerja, dasar cek kapasitas |
| Tautan khusus | URL berisi `tracking_token` 32 karakter acak |
| Idempoten | Dijalankan berulang, hasil akhir sama |
| RBAC | Pembatasan akses berdasarkan peran |
| PDL | Pseudocode untuk algoritma |

---

## 2. Gambaran umum sistem

### 2.1 Faktor pendorong desain

| Sumber SRS | Dampak pada desain |
|---|---|
| NFR-05, FR-03 | Slot 30 menit, `UNIQUE (work_area_id, slot_start)`, penguncian transaksi |
| NFR-02, NFR-03 | Server-rendered, mobile-first, tanpa SPA berat; indeks kolom jadwal |
| NFR-11 | Seluruh perangkat lunak open source (Laravel, MySQL, Nginx) |
| NFR-04, NFR-05 | Cron dump basis data harian, salinan di luar server |
| NFR-06, NFR-07 | HTTPS, hash, RBAC, CSRF, persetujuan data, anonimisasi |
| Rilis R1-R4 | Modul terpisah; WhatsApp otomatis (R3) dan QRIS (R4) ditambah tanpa mengubah inti |
| Tim 3 orang, 1 semester | Monolit modular, satu basis kode, satu basis data |

### 2.2 Rencana rilis

| Rilis | Cakupan | Kebutuhan |
|---|---|---|
| R1 | Inti + beranda daftar layanan + tombol WhatsApp | FR-01 s.d. FR-08, FR-09.1, FR-10 s.d. FR-12, FR-14 s.d. FR-16, FR-18 s.d. FR-22 |
| R2 | Beranda lengkap | FR-23 |
| R3 | WhatsApp otomatis | FR-09.2 |
| R4 | QRIS mandiri, paket langganan | FR-13, FR-17 |

### 2.3 Fitur pendukung

- Mobile-first, diuji 360 px.
- RBAC untuk Pemilik, Kasir, Teknisi; akses publik untuk pelanggan.
- Papan antrean diperbarui tiap 10 detik.
- Kode booking dan tautan khusus bertoken acak.
- Nota PDF; ekspor laporan Excel/CSV.
- Foto dikompresi di server.
- Cadangan harian otomatis di luar server.
- Persetujuan data dan anonimisasi (UU PDP).

### 2.4 Aktor

| Aktor | Jenis | Tanggung jawab |
|---|---|---|
| Pelanggan | Publik, tanpa akun | Memesan, memantau status, menerima WhatsApp |
| Kasir | Staf | Antrean, jadwal, walk-in, penugasan teknisi, nota, pembayaran, pelanggan, garansi |
| Teknisi | Staf | Tahap pesanan miliknya, foto |
| Pemilik | Staf | Layanan, harga, stok, pengguna, laporan, kalender |
| Layanan WhatsApp | Eksternal | wa.me (R1-R2), Cloud API (R3) |
| Gateway QRIS | Eksternal | Pembayaran dan webhook (R4) |

---

## 3. Desain aplikasi

### 3.1 Arsitektur

Monolit modular berlapis dengan pola MVC pada satu server. Aturan bisnis hanya di lapisan layanan, sehingga sama untuk halaman pelanggan, halaman staf, dan tugas terjadwal.

```
Browser (HP/tablet/laptop)
   │ HTTPS
   ▼
Presentasi: Route → Middleware (auth, role, CSRF, throttle) → FormRequest → Controller → Blade
   │
   ▼
Layanan: Availability, Booking, Queue, Inventory, Payment, Invoice, Notification,
         Customer, Warranty, Reminder, Subscription, Report, Auth
   │                                   │
   ▼                                   ▼
Data: Eloquent ORM ── MySQL 8      Gateway: WhatsAppGateway, PaymentGateway
      Storage (foto, PDF)
Penjadwal (cron): BackupJob, ReminderJob, pembersihan token
```

| Lapisan | Tanggung jawab |
|---|---|
| Klien | UI responsif empat peran; polling antrean |
| Presentasi | Routing, middleware, validasi, controller, view. Tanpa aturan bisnis |
| Layanan | Kapasitas, pesanan, transisi tahap, pembayaran, stok, laporan, notifikasi |
| Data | Model Eloquent, relasi, query berparameter |
| Penjadwal | Cadangan, pengingat, pembersihan |
| Penyimpanan | MySQL, `storage/app`, cadangan luar server |
| Pihak ketiga | WhatsApp, gateway QRIS (webhook) |

### 3.2 Teknologi

| Komponen | Pilihan |
|---|---|
| Bahasa, kerangka kerja | PHP 8.3, Laravel 12 |
| Basis data | MySQL 8 InnoDB |
| Antarmuka | Blade, Tailwind CSS, Alpine.js |
| Pembaruan antrean | Polling AJAX 10 detik (opsi SSE) |
| PDF dan laporan | DomPDF, PhpSpreadsheet |
| Foto | Intervention Image |
| Server | Linux VPS, Nginx, PHP-FPM, Let's Encrypt |
| WhatsApp | wa.me (R1-R2), WhatsApp Cloud API (R3), lewat `WhatsAppGateway` |
| QRIS | Gateway bersertifikat (mis. Midtrans) di R4, lewat `PaymentGateway` |

### 3.3 Model kelas (ringkas)

- `User` memiliki `role` bertipe enum (pemilik, kasir, teknisi); tidak ada subkelas per peran. Hak akses lewat `RoleMiddleware`.
- `Booking` berkomposisi dengan `BookingSlot`; beragregasi dengan `BookingStageLog`, `BookingPhoto`, `Invoice`, `Warranty`; berasosiasi dengan `Customer`, `Vehicle`, `Service`, `WorkArea`, `User` (teknisi).
- `Invoice` beragregasi dengan `Payment` (DP dan pelunasan).
- `WhatsAppGateway` direalisasikan `ManualWhatsApp` dan `CloudApiWhatsApp`; `PaymentGateway` direalisasikan `MidtransQris`.

### 3.4 State machine tahap pengerjaan

```
              maju (Teknisi: milik sendiri)     maju (Kasir)        maju (Kasir)
 [buat] → MENUNGGU ──────────→ DIKERJAKAN ──────────→ QC ─────────→ SELESAI ─────────→ DIAMBIL
             │                    ↑     maju (Teknisi)    │  ↑                │
             │ batal (Kasir,      └──── mundur (Kasir,    │  └ mundur (Kasir, ┘
             │ alasan wajib)            alasan wajib) ────┘    alasan; stok dikembalikan)
             ▼
           BATAL (slot dibebaskan)

SELESAI entry: kurangi stok, buat garansi + pengingat, kirim/siapkan WhatsApp
SELESAI exit (mundur): kembalikan stok
Terlambat = turunan: stage ∈ {menunggu, dikerjakan, qc} ∧ now > end_at
```

Teknisi boleh Menunggu → Dikerjakan → QC. Selesai dan Diambil hanya Kasir. Mundur satu langkah hanya Kasir dengan alasan.

### 3.5 Modul

| Modul | Tanggung jawab | Kelas utama | FR |
|---|---|---|---|
| M0 Core | Pengaturan usaha, helper waktu, kode booking, token | BusinessSettings, BookingCodeGenerator, TimeHelper | NFR-09 |
| M1 Auth | Login, logout, RBAC, akun staf | AuthController, AuthService, RoleMiddleware, UserController | FR-22 |
| M2 Publik | Beranda, katalog, panduan, cek status, jam, lokasi | PublicController | FR-23 |
| M3 Pemesanan | Jam kosong, pesanan, walk-in, jadwal ulang, pindah area, batal, kalender | BookingController, BookingService, AvailabilityService, ScheduleController | FR-01 s.d. FR-05 |
| M4 Antrean | Papan antrean, tahap, riwayat, tautan khusus, foto | QueueController, QueueService, TrackingController, PhotoService | FR-06 s.d. FR-10 |
| M5 Layanan & Pembayaran | Master layanan, harga, nota, pembayaran, QRIS | ServiceController, PricingService, InvoiceService, PaymentService | FR-11 s.d. FR-13 |
| M6 Pelanggan | Pelanggan, kendaraan, garansi, pengingat, langganan | CustomerController, CustomerService, WarrantyService, ReminderService, SubscriptionService | FR-14 s.d. FR-17 |
| M7 Stok & Laporan | Stok, pengurangan otomatis, peringatan, laporan, ekspor | InventoryService, ReportService, ReportExporter | FR-18 s.d. FR-21 |
| M8 Notifikasi | Pesan WhatsApp dan log | NotificationService, WhatsAppGateway | FR-09, FR-16 |
| M9 Penjadwal | Cadangan, pengingat, pembersihan | BackupJob, ReminderJob | NFR-05, FR-16 |

### 3.6 Antarmuka layanan

| Kelas | Metode | Keterangan |
|---|---|---|
| AvailabilityService | `getAvailableSlots(serviceId, carSize, date): Slot[]` | Jam mulai + status kosong/Penuh |
| | `nearestSlots(serviceId, carSize, start, n=3): Slot[]` | Jam kosong terdekat |
| | `findFreeArea(startAt, endAt, excludeBookingId?): WorkArea?` | First-fit |
| BookingService | `createBooking(dto, source, actor?): Booking` | Transaksi: kunci, pilih area, simpan pesanan + slot |
| | `createWalkIn(dto, cashier): Booking` | Jam dibulatkan ke slot berikutnya |
| | `reschedule(booking, newStart, actor): Booking` | Tolak bila bentrok |
| | `moveArea(booking, newAreaId, actor): Booking` | Tolak bila bentrok |
| | `cancel(booking, reason, actor): void` | Hanya Menunggu; bebaskan slot |
| QueueService | `advanceStage(booking, actor): Booking` | Maju satu tahap sesuai peran |
| | `rollbackStage(booking, reason, actor): Booking` | Mundur (Kasir), alasan wajib |
| | `isLate(booking, now): bool` | Belum Selesai dan lewat `end_at` |
| | `history(booking, actor): StageLog[]` | Teknisi hanya miliknya |
| InventoryService | `deductStock(booking)`, `restoreStock(booking)` | Idempoten per pesanan |
| | `addStock(materialId, qty, actor)`, `lowStockList(): Material[]` | |
| PaymentService | `issueInvoice(booking, actor): Invoice` | Satu nota per pesanan |
| | `recordPayment(invoice, method, amount, actor): Payment` | Hitung sisa |
| | `createQris(invoice, amount)`, `handleWebhook(payload)` | R4, verifikasi tanda tangan |
| NotificationService | `buildWaLink(customer, template, vars): string` | R1-R2 |
| | `sendWhatsApp(customer, template, vars): MessageLog` | R3 |
| CustomerService | `findOrCreate(name, whatsapp, plate): Customer` | Otomatis di setiap pesanan |
| | `anonymize(customer): void` | Permintaan hapus data |
| WarrantyService | `createForBooking(booking)`, `addClaim(warranty, text)` | |
| ReminderService | `dueReminders(today): Reminder[]` | Sesuai interval dan persetujuan |
| SubscriptionService | `subscribe(customer, package)`, `consumeVisit(subscription)` | R4 |
| ReportService | `daily(date)`, `monthly(year, month): Report` | |
| ReportExporter | `toXlsx(report)`, `toCsv(report): File` | |
| AuthService | `attempt(email, password): User?` | Hash + pembatasan percobaan |

### 3.7 Rute HTTP

| Metode dan rute | Peran | FR |
|---|---|---|
| `GET /` | Publik | FR-23 |
| `GET /booking`, `GET /booking/slots`, `POST /booking` | Publik | FR-01, FR-02, FR-03 |
| `GET /booking/{kode}/konfirmasi` | Publik (token sesi) | FR-01.6 |
| `GET /status/{tracking_token}` | Publik (token) | FR-08 |
| `GET /pay/{kode}`, `POST /webhook/qris` | Publik, Gateway | FR-13 (R4) |
| `POST /login`, `POST /logout` | Staf | FR-22.1 |
| `GET /kasir/antrean`, `PATCH /bookings/{id}/stage` | Kasir, Teknisi | FR-06, FR-07 |
| `POST /kasir/walk-in`, `PATCH /bookings/{id}/schedule`, `/area`, `/cancel` | Kasir | FR-04 |
| `GET /kalender` | Kasir, Pemilik | FR-05 |
| `GET /teknisi/tugas`, `POST /bookings/{id}/photos` | Teknisi | FR-10 |
| `POST /bookings/{id}/invoice`, `POST /invoices/{id}/payments` | Kasir | FR-12 |
| `GET /pelanggan`, `/garansi`, `/langganan` | Kasir | FR-14 s.d. FR-17 |
| `resource /pemilik/layanan`, `/pemilik/stok`, `/pemilik/pengguna` | Pemilik | FR-11, FR-18, FR-19, FR-22.3 |
| `GET /pemilik/laporan`, `GET /pemilik/laporan/unduh` | Pemilik | FR-20, FR-21 |
| `GET /peringatan-stok` | Pemilik, Kasir | FR-19.2 |

### 3.8 Algoritma inti (PDL)

Konstanta: `SLOT_MIN = 30`, `MAX_ADVANCE_DAYS = 30`, `OPEN/CLOSE` dari `business_settings`.

**AuthService**
```
attempt(email, password):
  IF tooManyAttempts(email, ip) RETURN null
  user = users WHERE email AND is_active = 1
  IF user null OR NOT verifyHash(password) → recordFailedAttempt; RETURN null
  regenerateSession(); RETURN user

RoleMiddleware.handle(req, roles):
  IF no user → redirect /login
  IF user.role ∉ roles → 403
homeFor(role): kasir → /kasir/antrean; teknisi → /teknisi/tugas; pemilik → /pemilik/laporan
```

**AvailabilityService.getAvailableSlots** (O(jam × area))
```
IF date < today OR date > today+30 OR isClosedDay(date) RETURN []
need = CEIL(durasi / 30)
taken = booking_slots WHERE DATE(slot_start) = date      -- satu query
FOR t = OPEN TO CLOSE - durasi STEP 30:
  free = ∃ area aktif dengan need slot berurutan kosong mulai t
  IF date = today AND t <= now → free = false
  result += {jam: t, status: free ? 'kosong' : 'Penuh'}
```

**BookingService.createBooking**
```
service, price (salin dari service_prices); startAt; endAt = startAt + durasi
validasi: dalam 30 hari, endAt <= CLOSE, bukan hari tutup
IF online AND NOT consent → gagal
BEGIN
  SELECT work_areas WHERE is_active ORDER BY id FOR UPDATE   -- kunci ≤ 6 baris
  area = findFreeArea(startAt, endAt); IF null → ROLLBACK, SlotTaken
  customer = findOrCreate(...)
  INSERT bookings(code, token(32), stage='menunggu', ...)
  INSERT booking_slots per 30 menit
  INSERT booking_stage_logs(null → menunggu)
COMMIT
CATCH DuplicateKey | SlotTaken → SlotTaken(nearestSlots(...))     -- UNIQUE = jaring pengaman
```
`reschedule` dan `moveArea` memakai kunci yang sama; `reschedule` hanya untuk Menunggu. `cancel` menghapus slot, stage = batal, alasan wajib.

**BookingCodeGenerator**: `BK-yyMMdd-XXXX`, 4 karakter acak tanpa 0/O/1/I, ulang bila sudah ada.

**QueueService.advanceStage**
```
URUTAN = [menunggu, dikerjakan, qc, selesai, diambil]
next = URUTAN[idx+1]; IF null → error
IF teknisi: harus technician_id = actor.id, next ∈ {dikerjakan, qc}
BEGIN
  UPDATE stage; INSERT stage_log
  IF next = selesai: deductStock; createForBooking (garansi + pengingat)
COMMIT
IF next = selesai: notifyFinished (di luar transaksi)
```
`rollbackStage`: hanya Kasir, alasan wajib; bila dari Selesai → `restoreStock`.

**InventoryService**
```
deductStock: per service_material → INSERT stock_movements(keluar) [UNIQUE(booking, material, type)];
             duplikat → lewati; ELSE stock_qty -= qty
restoreStock: per movement keluar → INSERT kembali; stock_qty += qty; DELETE movement keluar
lowStockList: materials WHERE stock_qty < min_stock
```

**PaymentService**
```
issueInvoice: firstOrCreate(booking_id, nomor, total = booking.price)
recordPayment: amount > 0; method ∈ {tunai, qris, transfer, dp};
               paid + amount <= total; INSERT; RETURN sisa
handleWebhook (R4): verifikasi tanda tangan; menunggu + settlement → berhasil (idempoten)
```

**NotificationService**
```
notifyFinished: pesan {plat, url /status/token}
  WA_MODE = api (R3) → gateway.send, INSERT message_logs(api)
  else (R1-R2) → wa.me/{nomor}?text=... untuk tombol Kasir
dueReminders: reminders due_date <= today, status menunggu, consent_reminder = 1
```

**Warranty, Customer, Subscription**
```
createForBooking: warranty_days > 0 → warranties(today, today+days);
                  reminder_interval_days > 0 → reminders(today + interval)
isExpired: today > end_date → "Kedaluwarsa"
findOrCreate: cari whatsapp ternormalisasi, plat ternormalisasi; buat bila belum ada
anonymize: name='Dihapus', whatsapp='x'+id, deleted_at=now
consumeVisit (R4): remaining > 0 AND today <= end_date; remaining -= 1
```

**ReportService**
```
daily: pendapatan = SUM payments berhasil per paid_at;
       mobil = COUNT bookings selesai/diambil per start_at; terlaris = layanan terbanyak
monthly: agregasi harian satu bulan
```

**Tugas terjadwal**
```
BackupJob 02:00: mysqldump --single-transaction → kompres → enkripsi → salin ke luar server;
                 hapus > 14 hari; gagal → email pemilik
ReminderJob 09:00: tandai "siap kirim" untuk Kasir (R1-R2) / kirim otomatis (R3)
```

### 3.9 Rasionale desain

| Isu | Pilihan | Alternatif ditolak |
|---|---|---|
| Arsitektur | Monolit modular MVC | Microservices: terlalu mahal dan rumit untuk 30 pesanan/hari |
| Platform | Web responsif | Native: di luar lingkup SRS |
| Rendering | Blade + Alpine.js | SPA: bundel besar, risiko > 3 detik di 4G |
| Anti-bentrok | Slot 30 menit + `FOR UPDATE` + UNIQUE | Cek di aplikasi saja: race condition; optimistic lock: sering gagal |
| Area kerja | First-fit otomatis | Pelanggan memilih area: langkah tambahan |
| Terlambat | Dihitung saat baca | Kolom tersimpan: butuh job, bisa tidak sinkron |
| Stok | `stock_movements` + UNIQUE | Ubah kolom langsung: bisa ganda |
| Pembaruan layar | Polling 10 detik | WebSocket: proses server tambahan |
| WhatsApp | Antarmuka gateway, dua implementasi | Cloud API sejak R1: perlu persetujuan dan biaya |
| Akses pelanggan | Token acak 32 karakter | Akun pelanggan: menghambat pemesanan |
| Privasi | Persetujuan + anonimisasi | Simpan tanpa persetujuan: melanggar UU PDP |

### 3.10 Deployment

| Simpul | Komponen |
|---|---|
| Perangkat pengguna | Chrome/Safari, HTTPS |
| Server aplikasi (VPS Linux) | Nginx, PHP-FPM, Laravel 12, cron, Let's Encrypt |
| Basis data | MySQL 8 InnoDB, koneksi lokal |
| Penyimpanan | `storage/app` + cadangan luar server |
| Pihak ketiga | WhatsApp, gateway QRIS (webhook) |

---

## 4. Desain data

### 4.1 Prinsip

- **Kapasitas:** setiap pesanan menempati `ceil(durasi/30)` slot berurutan di satu area; `UNIQUE (work_area_id, slot_start)`.
- **Harga:** disalin ke `bookings.price` saat pesan.
- **Tahap:** `bookings.stage` + riwayat `booking_stage_logs`.
- **Stok:** saldo di `materials.stock_qty`, jejak di `stock_movements`.
- **Waktu:** zona Asia/Jakarta; jam buka 08.00-21.00 di `business_settings`.
- **Kata sandi:** bcrypt.
- **Privasi:** `consent_data`; anonimisasi menjaga agregat transaksi.

| Penyimpanan | Isi | Perlindungan |
|---|---|---|
| MySQL 8 | 23 tabel | Akun berhak terbatas, koneksi lokal, cadangan harian |
| `storage/app` | Foto, PDF nota | Di luar direktori publik, rute terotorisasi |
| Cadangan | Dump terkompresi + terenkripsi 02.00, retensi 14 hari | Salinan luar server |
| Log | Kesalahan dan keamanan | Tanpa kata sandi dan data pribadi lengkap |

### 4.2 Relasi

| Induk | Anak | Kardinalitas | FK |
|---|---|---|---|
| customers | vehicles, bookings, customer_subscriptions, message_logs | 1:N | customer_id |
| vehicles | bookings | 1:N | vehicle_id |
| services | bookings, service_prices | 1:N | service_id |
| services ↔ materials | service_materials | N:M | service_id, material_id |
| work_areas | bookings, booking_slots | 1:N | work_area_id |
| users | bookings | 1:N | technician_id, created_by |
| bookings | booking_slots (komposisi), booking_stage_logs, booking_photos, reminders | 1:N | booking_id |
| bookings | invoices, warranties | 1:1 | booking_id (UQ) |
| invoices | payments | 1:N | invoice_id |
| warranties | warranty_claims | 1:N | warranty_id |
| bookings | stock_movements, message_logs | 1:N opsional | booking_id |
| materials | stock_movements | 1:N | material_id |
| subscription_packages | customer_subscriptions | 1:N | package_id |

### 4.3 Enum

| Nama | Nilai |
|---|---|
| car_size | kecil, sedang, besar |
| stage | menunggu, dikerjakan, qc, selesai, diambil, batal |
| role | pemilik, kasir, teknisi |
| payments.method | tunai, qris, transfer, dp |
| payments.status | menunggu, berhasil, gagal |
| reminders.status | menunggu, terkirim, dilewati |
| warranty_claims.status | baru, diproses, selesai |
| stock_movements.type | masuk, keluar, kembali |
| booking_photos.type | sebelum, sesudah |
| message_logs.type / channel | selesai, pengingat / tautan, api |

Semua tabel punya `created_at` dan `updated_at` kecuali dinyatakan lain.

### 4.4 Kamus data

**bookings**: `id` PK · `booking_code` CHAR(14) UQ · `tracking_token` CHAR(32) UQ · `customer_id` FK · `vehicle_id` FK · `service_id` FK · `work_area_id` FK · `technician_id` FK NULL · `car_size` ENUM · `source` ENUM(online, walkin) · `price` DECIMAL(12,2) · `start_at`, `end_at` DATETIME · `stage` ENUM · `cancel_reason` VARCHAR(255) NULL · `created_by` FK NULL

**booking_slots**: `id` PK · `booking_id` FK (CASCADE) · `work_area_id` FK · `slot_start` DATETIME · **UQ (work_area_id, slot_start)**

**booking_stage_logs**: `id` · `booking_id` · `from_stage` NULL · `to_stage` · `changed_by` FK · `reason` NULL · `changed_at`

**booking_photos**: `id` · `booking_id` · `type` ENUM · `file_path` · `uploaded_by` FK · `created_at`

**business_settings**: `key` VARCHAR(60) PK · `value` VARCHAR(255) (open_time, close_time, max_advance_days, slot_minutes, ...)

**holidays**: `id` · `date` DATE UQ · `note`

**customers**: `id` · `name` · `whatsapp` VARCHAR(20) UQ (format 62...) · `consent_data` · `consent_reminder` · `deleted_at` NULL

**vehicles**: `id` · `customer_id` FK · `plate_number` VARCHAR(12) UQ ternormalisasi · `car_model` NULL

**services**: `id` · `name` · `duration_minutes` · `warranty_days` · `reminder_interval_days` NULL · `is_active`

**service_prices**: `id` · `service_id` · `car_size` · `price` · **UQ (service_id, car_size)**

**service_materials**: PK (`service_id`, `material_id`) · `qty_per_service`

**materials**: `id` · `name` · `unit` · `stock_qty` · `min_stock`

**stock_movements**: `id` · `material_id` · `type` · `qty` · `booking_id` NULL · `created_by` NULL · `created_at` · **UQ (booking_id, material_id, type)**

**invoices**: `id` · `booking_id` UQ · `invoice_number` UQ · `total` · `issued_by` · `issued_at` · `pdf_path` NULL

**payments**: `id` · `invoice_id` · `method` · `amount` · `status` · `gateway_ref` NULL · `paid_at` NULL · `recorded_by` NULL

**warranties**: `id` · `booking_id` UQ · `start_date` · `end_date`

**warranty_claims**: `id` · `warranty_id` · `complaint` TEXT · `status` · `handling_note` NULL

**reminders**: `id` · `booking_id` · `due_date` · `status` · `sent_at` NULL · `sent_by` NULL

**message_logs**: `id` · `customer_id` · `booking_id` NULL · `type` · `channel` · `status` · `sent_at`

**subscription_packages** (R4): `id` · `name` · `visit_quota` · `validity_days` · `price`

**customer_subscriptions** (R4): `id` · `customer_id` · `package_id` · `remaining_visits` · `start_date` · `end_date`

**users**: `id` · `name` · `email` UQ · `password_hash` (bcrypt) · `role` · `is_active`

**work_areas**: `id` · `name` (A1, A2, ...) · `is_active`

### 4.5 Integritas

1. Semua tabel InnoDB dengan PK dan FK.
2. `UNIQUE (work_area_id, slot_start)` mencegah bentrok.
3. Satu nota dan satu garansi per pesanan (UQ `booking_id`).
4. UQ di `stock_movements` mencegah pengurangan ganda.
5. Slot ikut terhapus bersama pesanan.
6. Pembuatan pesanan, perubahan tahap, dan stok berjalan dalam transaksi.

---

## 5. Desain antarmuka (ringkas)

Mobile-first 360 px, tombol minimal 44 px, satu tujuan utama per halaman, bahasa Indonesia, format Rp dengan titik ribuan. Rincian alur dan arah visual ada di [04-UIUX-FLOW.md](04-UIUX-FLOW.md).

| Kode | Layar | FR |
|---|---|---|
| S1 | Beranda | FR-23 |
| S2 | Pemesanan | FR-01 s.d. FR-03 |
| S3 | Konfirmasi | FR-01.6 |
| S4 | Status pengerjaan | FR-08 |
| S5 | Login staf | FR-22.1 |
| S6 | Antrean hari ini (Kasir) | FR-04, FR-06, FR-07, FR-09.1 |
| S7 | Tugas saya (Teknisi) | FR-07, FR-10 |
| S8 | Laporan (Pemilik) | FR-19.2, FR-20, FR-21 |

---

## 6. Konvensi pengembangan

- Struktur Laravel; tiap modul punya Controller, Service, Model, Request, View.
- Aturan bisnis hanya di Service. Controller hanya validasi, panggil Service, kembalikan view.
- Setiap metode di 3.6 wajib punya unit test; UC-01 dan UC-12 wajib punya integration test.
- Penamaan: kelas PascalCase, metode camelCase, tabel/kolom snake_case, rute halaman pengguna berbahasa Indonesia.

---

## 7. Catatan review tim (tidak ada di dokumen Word)

Temuan saat menyusun ulang SDD. Perlu diputuskan sebelum atau selama R1.

| No | Temuan | Dampak | Usulan |
|---|---|---|---|
| 1 | `restoreStock` menyisipkan baris `kembali`, padahal ada `UQ (booking_id, material_id, type)`. Pesanan yang dimundurkan dari Selesai **dua kali** akan gagal di insert kedua. | Kasir tidak bisa memundurkan tahap kedua kalinya (error 500) | Keluarkan `type` dari UQ dan pakai kolom `reversed_at` pada baris `keluar`, atau hapus baris `kembali` lama sebelum insert |
| 2 | Tidak ada rute untuk **menugaskan teknisi** (`technician_id`), padahal FR-07 dan S7 bergantung padanya. | Teknisi tidak punya tugas | Tambah `PATCH /bookings/{id}/technician` (Kasir) |
| 3 | Cek status di beranda (FR-23.3) memakai **kode booking**, yang hanya 4 karakter acak per hari (~1 juta kombinasi, tanggal mudah ditebak). | Orang lain bisa menebak kode dan melihat status pesanan | Minta kode + 4 digit terakhir nomor WhatsApp, lalu arahkan ke `/status/{token}`; batasi laju |
| 4 | `createWalkIn` membulatkan jam ke slot berikutnya; bila penuh, tidak ada alur alternatif. | Walk-in gagal tanpa saran | Tampilkan `nearestSlots` seperti pemesanan online |
| 5 | SRS FR-21 menyebut Excel/CSV, SDD 2.5.4 dan 6.1 menyebut PDF dan Excel. | Cakupan ekspor tidak jelas | Tetapkan Excel + CSV (sesuai SRS); PDF hanya untuk nota |
| 6 | Pengaturan usaha (jam buka, hari libur, jumlah area kerja) tidak punya rute dan layar. | Pemilik tidak bisa mengubah jam buka (asumsi SRS 2.6) | Tambah `resource /pemilik/pengaturan` dan `/pemilik/area` |
| 7 | Rute nota PDF / tautan nota untuk pelanggan belum ada. | UC-10 langkah 6 belum terpetakan | Tambah `GET /nota/{token}` publik bertoken |
| 8 | Fitur anonimisasi (NFR-07) tidak punya rute. | Permintaan hapus data tidak bisa dilayani | Tambah aksi "Hapus data pribadi" di detail pelanggan (Pemilik) |
| 9 | Rujukan "Bagian 5.11" di matriks NFR-05 tidak ada. | Salah rujuk | Ganti menjadi Bagian 3.10.11 |
