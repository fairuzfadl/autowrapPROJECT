# Evaluasi dan Persiapan WhatsApp Cloud API (T-503, R3)

Dokumen ini memenuhi **T-503** (SDD Lampiran C — Keputusan Terbuka) sebagai bahan keputusan PM & Pemilik 317 Autowrap sebelum mengaktifkan mode otomatis `WA_MODE=api` (FR-09.2).

---

## 1. Perbandingan Opsi Pengiriman

| Kriteria | Meta WhatsApp Cloud API (Resmi) | Gateway Tidak Resmi (unofficial) | Mode Manual `wa.me` (R1–R2) |
|---|---|---|---|
| **Status & Kepatuhan** | Resmi dari Meta; risiko blokir nomor rendah | Melanggar ToS WhatsApp; rawan banned | Resmi (aplikasi WhatsApp kasir) |
| **Biaya Langganan Bulanan** | **Rp0** (bayar per pesan/template *utility* saja) | Rp100.000–Rp300.000/bulan | **Rp0** |
| **Estimasi Biaya 317 Autowrap** *(15 mobil/hari ≈ 450 pesan/bulan)* | Kategori *Utility* Indonesia (~USD 0,02/pesan ≈ Rp320) → **±Rp144.000/bulan** | Tetap per bulan | Rp0 |
| **Kesesuaian NFR-11** | Sesuai (tanpa langganan perangkat lunak; biaya pesan hanya saat R3 aktif) | Menambah biaya langganan rutin | Sesuai |
| **Kesesuaian FR-09.2** | Otomatis ≤ 1 menit via `CloudApiWhatsApp` + `SendFinishedWhatsAppJob` | Otomatis tapi tidak stabil | Manual (klik tombol kasir) |

**Rekomendasi:** Memakai **Meta WhatsApp Cloud API (Resmi)** karena tanpa biaya langganan tetap, stabil, dan sudah diimplementasikan lewat antarmuka `WhatsAppGateway` (`App\Services\WhatsApp\CloudApiWhatsApp`).

---

## 2. Daftar Template Pesan yang Didaftarkan di Meta Business Manager

| Kunci di Aplikasi | Nama Template Meta | Kategori | Bahasa | Isi Template |
|---|---|---|---|---|
| `selesai` | `mobil_selesai` | Utility | `id` | `Halo {{1}}, mobil {{2}} sudah selesai dan siap diambil. Lihat foto hasil: {{3}} - {{4}}` |
| `pengingat` | `pengingat_perawatan` | Utility | `id` | `Halo {{1}}, sudah {{2}} sejak {{3}} terakhir untuk {{4}}. Pesan jadwal perawatan: {{5}} - {{6}}` |

---

## 3. Langkah Aktivasi R3 di Server (`.env`)

1. Daftar akun **Meta for Developers** dan verifikasi nomor bisnis 317 Autowrap di WhatsApp Business Platform.
2. Ajukan persetujuan template `mobil_selesai` dan `pengingat_perawatan` (kategori *Utility*).
3. Isi kredensial di `.env` produksi:
   ```env
   WA_MODE=api
   WA_CLOUD_BASE_URL=https://graph.facebook.com/v21.0
   WA_CLOUD_PHONE_NUMBER_ID=<isi_phone_number_id>
   WA_CLOUD_ACCESS_TOKEN=<isi_permanent_system_user_token>
   WA_CLOUD_USE_TEMPLATE=true
   ```
4. Jalankan queue worker (`php artisan queue:work --tries=3`) agar `SendFinishedWhatsAppJob` mengirim dalam hitungan detik (≤ 1 menit) dan tidak pernah mengirim pesan ganda.
5. Di layar **S6 Antrean Hari Ini**, tombol manual *"Kirim WhatsApp"* otomatis diganti menjadi status *"WhatsApp terkirim otomatis HH.MM"* (atau *"Gagal kirim · Coba lagi"* bila gagal).
