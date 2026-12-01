# PRD: Sistem Penjadwalan dan Manajemen Operasional Berbasis Kapasitas

**Produk:** Sistem penjadwalan dan operasional salon/detailing mobil
**Mitra:** 317 Autowrap, Cimahi
**Tim:** Kelompok 20, Capstone Project S1 Teknik Informatika Unjani
**Versi:** 1.0 (diturunkan dari SRS v1.0 dan SDD v1.1)
**Tanggal:** 1 Desember 2026

| Peran | Nama |
|---|---|
| Project Manager dan System Analyst | Putra Michael Sitohang |
| UI/UX Designer dan Programmer | Noval Prama Sentana |
| Programmer dan QA / Test Engineer | Fairuz Fadlurrahman |
| Dosen Pembimbing | Puspita Nurul Sabrina, S.Kom., M.T |

---

## 1. Ringkasan

317 Autowrap melayani 5 sampai 15 mobil per hari dengan 4 sampai 6 area kerja. Jadwal dicatat manual, sehingga jadwal bentrok, antrean menumpuk, dan administrasi harian memakan 30 sampai 60 menit. Garansi juga masih dicatat di kertas.

Produk ini adalah aplikasi web mobile-first yang menghubungkan pemesanan, kapasitas area kerja, antrean, tahap pengerjaan, nota, garansi, stok bahan, dan laporan dalam satu alur. Pelanggan memesan tanpa akun; staf masuk sesuai peran.

## 2. Masalah

Hasil survei 317 Autowrap (15 Oktober 2026):

| No | Masalah | Dampak |
|---|---|---|
| P1 | Jadwal bentrok karena kapasitas area kerja tidak dicek saat menerima pesanan | Pelanggan menunggu, area kerja kelebihan beban |
| P2 | Antrean tidak terlihat di satu tempat | Kasir sulit menjawab "mobil saya kapan selesai?" |
| P3 | Administrasi harian 30 sampai 60 menit | Waktu kasir dan pemilik habis untuk rekap |
| P4 | Garansi dan keluhan dicatat manual | Klaim garansi sulit diverifikasi |
| P5 | Stok bahan (wax, polish, coating) tidak terpantau | Bahan habis saat dibutuhkan |
| P6 | Tidak ada pengingat perawatan | Pelanggan tidak kembali secara rutin |

## 3. Tujuan dan ukuran keberhasilan

| Kode | Tujuan bisnis | Ukuran keberhasilan |
|---|---|---|
| KB-01 | Tidak ada jadwal bentrok | 0 pesanan ganda pada area dan jam yang sama, termasuk saat pemesanan bersamaan |
| KB-02 | Antrean terpusat | Seluruh staf melihat perubahan tahap dalam 10 detik |
| KB-03 | Administrasi harian singkat | Rekap harian 10 menit atau kurang; walk-in tercatat kurang dari 2 menit |
| KB-04 | Peringatan stok cepat | Bahan di bawah batas minimum muncul di daftar peringatan saat itu juga |
| KB-05 | Garansi dan keluhan rapi | Setiap pesanan Selesai punya masa garansi tercatat otomatis |
| KB-06 | Pemesanan mudah dan pasti | Pelanggan memesan dari HP tanpa akun; beranda dan cek jam kosong kurang dari 3 detik di 4G |
| KB-07 | Perawatan berkala | Pengingat dikirim hanya ke pelanggan yang setuju, sesuai interval layanan |
| KB-08 | Biaya terjangkau | Tanpa langganan bulanan perangkat lunak |
| KB-09 | Akses data terbatas | Setiap peran hanya membuka halaman miliknya |

## 4. Pengguna

| Persona | Konteks | Kebutuhan utama | Halaman awal |
|---|---|---|---|
| **Pelanggan** | Pemilik mobil, membuka dari HP, tanpa akun | Tahu harga dan jam kosong, pesan cepat, tahu kapan mobil selesai | Beranda |
| **Kasir** | Staf di meja depan, tidak harus melek teknologi, HP/tablet/laptop | Satu layar antrean, catat walk-in cepat, nota tanpa kertas | Antrean hari ini |
| **Teknisi** | Di area kerja, tangan sering kotor, HP | Lihat tugas sendiri, majukan tahap, unggah foto dengan sedikit ketukan | Tugas saya |
| **Pemilik** | Pengambil keputusan, akses penuh | Laporan otomatis, peringatan stok, atur layanan dan harga | Laporan |

## 5. Lingkup

### 5.1 Masuk lingkup

1. Pemesanan online tanpa akun dengan pengecekan jam kosong berbasis kapasitas area kerja.
2. Pencegahan bentrok jadwal, termasuk saat dua pelanggan memesan bersamaan.
3. Walk-in, ubah jadwal, pindah area kerja, dan pembatalan oleh Kasir.
4. Papan antrean harian dan kalender per area kerja.
5. Tahap pengerjaan: Menunggu, Dikerjakan, Pemeriksaan akhir (QC), Selesai, Diambil, dengan riwayat.
6. Tautan khusus untuk pelanggan memantau status dan foto.
7. Pesan WhatsApp mobil selesai dan pengingat perawatan.
8. Master layanan, durasi, dan harga per ukuran mobil.
9. Nota digital dan pencatatan pembayaran (tunai, QRIS, transfer, uang muka).
10. Data pelanggan dan kendaraan, garansi, keluhan.
11. Stok bahan dengan pengurangan otomatis dan peringatan minimum.
12. Laporan harian dan bulanan dengan unduhan Excel/CSV.
13. Akun staf dan pembatasan akses per peran.
14. Beranda publik.
15. (R4) Pembayaran QRIS mandiri dan paket langganan.

### 5.2 Di luar lingkup

- Penggajian dan absensi karyawan.
- Akuntansi lengkap.
- Aplikasi native iOS atau Android.
- Pembatalan atau jadwal ulang oleh pelanggan sendiri (dilakukan Kasir).
- Penyerahan aplikasi ke mitra untuk produksi (aplikasi didemokan).

## 6. Fitur dan prioritas

Prioritas memakai MoSCoW: **M** wajib, **S** sebaiknya ada, **C** tambahan setelah M dan S selesai.

| FR | Fitur | Aktor | Prioritas | Rilis |
|---|---|---|---|---|
| FR-01 | Pemesanan layanan tanpa akun | Pelanggan | M | R1 |
| FR-02 | Pilih jam kosong dan label "Penuh" | Pelanggan | M | R1 |
| FR-03 | Anti-bentrok dan rekomendasi 3 jam terdekat | Pelanggan, Kasir | M | R1 |
| FR-04 | Walk-in, ubah jadwal, pindah area, batal | Kasir | M | R1 |
| FR-05 | Kalender harian per area kerja | Kasir, Pemilik | S | R1 |
| FR-06 | Papan antrean dan label Terlambat | Kasir | M | R1 |
| FR-07 | Tahap pengerjaan maju/mundur dan riwayat | Teknisi, Kasir | M | R1 |
| FR-08 | Tautan khusus status pengerjaan | Pelanggan | S | R1 |
| FR-09 | WhatsApp mobil selesai (tombol R1-R2, otomatis R3) | Kasir, Pelanggan | S | R1, R3 |
| FR-10 | Foto sebelum dan sesudah | Teknisi | S | R1 |
| FR-11 | Master layanan, durasi, harga | Pemilik | M | R1 |
| FR-12 | Nota digital dan pembayaran manual | Kasir | S | R1 |
| FR-13 | Pembayaran QRIS mandiri | Pelanggan | C | R4 |
| FR-14 | Data pelanggan dan kendaraan | Kasir | S | R1 |
| FR-15 | Garansi dan keluhan | Kasir | S | R1 |
| FR-16 | Pengingat perawatan WhatsApp | Kasir | S | R1 |
| FR-17 | Paket langganan | Pelanggan, Kasir | C | R4 |
| FR-18 | Stok bahan dan pengurangan otomatis | Pemilik | S | R1 |
| FR-19 | Batas minimum dan peringatan stok | Pemilik, Kasir | S | R1 |
| FR-20 | Laporan harian dan bulanan | Pemilik | S | R1 |
| FR-21 | Unduh laporan Excel/CSV | Pemilik | S | R1 |
| FR-22 | Login dan hak akses per peran | Semua staf | M | R1 |
| FR-23 | Beranda publik | Pelanggan | S | R1 (daftar layanan), R2 (lengkap) |

> SRS menyebut 8 kelompok M, 13 S, dan 2 C, tetapi tidak menuliskan prioritas per FR. Kolom prioritas di atas adalah tafsiran tim dari rencana rilis dan perlu dikonfirmasi PM sebelum dipakai untuk penilaian.

## 7. Rencana rilis

| Rilis | Isi | Kriteria selesai |
|---|---|---|
| **R1 Inti** | Pemesanan, kapasitas, antrean, tahap, tautan status, foto, nota, pelanggan, garansi, pengingat (tombol), stok, laporan, pengguna, beranda daftar layanan, tombol WhatsApp | Alur pesan sampai Diambil berjalan ujung ke ujung; uji konkurensi lolos |
| **R2 Beranda lengkap** | Panduan memesan, cek status, jam buka, lokasi | FR-23 lengkap; beranda < 3 detik di 4G |
| **R3 WhatsApp otomatis** | Cloud API menggantikan tombol | Pesan terkirim ≤ 1 menit setelah Selesai; tidak ada pesan ganda |
| **R4 Tambahan** | QRIS mandiri, paket langganan | Webhook idempoten; kuota langganan tidak bisa minus |

## 8. Kebutuhan non-fungsional utama

| NFR | Target |
|---|---|
| NFR-01 Usability | Walk-in 4 isian, selesai < 2 menit tanpa pelatihan |
| NFR-02 Perangkat | Nyaman di lebar 360 px, tanpa gulir horizontal, Chrome/Safari terbaru |
| NFR-03 Kecepatan | Beranda dan cek jam kosong < 3 detik di 4G |
| NFR-04 Ketersediaan | ≥ 99% jam operasional (08.00-21.00), henti ≤ 8 menit/hari |
| NFR-05 Akurasi data | Tidak ada 2 pesanan pada area dan jam sama; cadangan harian otomatis |
| NFR-06 Keamanan | HTTPS, hash kata sandi, RBAC, tahan serangan formulir |
| NFR-07 Privasi | Persetujuan data, hapus atas permintaan, patuh UU PDP No. 27/2022 |
| NFR-08 Interoperabilitas | WhatsApp dan QRIS |
| NFR-09 Kapasitas | 6 area kerja, 30 pesanan/hari, siap untuk cabang |
| NFR-10 Maintainability | Kode modular dan terdokumentasi |
| NFR-11 Biaya | Tanpa langganan bulanan perangkat lunak |
| NFR-12 Testability | Diuji tim dan diterima Pemilik (UAT) |

## 9. Batasan

- Pemesanan paling jauh 30 hari ke depan; layanan harus selesai sebelum jam tutup.
- Jam operasional awal 08.00-21.00, dapat diubah Pemilik.
- Area kerja ditentukan otomatis; pelanggan tidak memilih area.
- Tim 3 orang, 1 semester (15 pertemuan).
- Teknologi: PHP 8.3, Laravel 12, MySQL 8, Blade + Tailwind + Alpine.js, VPS Linux.

## 10. Asumsi, ketergantungan, risiko

| Jenis | Isi | Mitigasi |
|---|---|---|
| Asumsi | Internet di lokasi usaha stabil | Halaman ringan, polling 10 detik |
| Asumsi | Kebutuhan dari 1 responden mewakili mitra | Jam buka, garansi, interval pengingat, durasi dapat diatur Pemilik |
| Ketergantungan | WhatsApp, QRIS, hosting, domain | Antarmuka gateway agar penyedia bisa diganti |
| Ketergantungan | 317 Autowrap bersedia uji coba dan UAT | Jadwalkan UAT sejak awal |
| Risiko | WhatsApp resmi butuh biaya dan persetujuan | Tombol wa.me di R1-R2 |
| Risiko | Durasi riil berbeda dari estimasi | Pemilik mengubah durasi per layanan |

## 11. Keputusan terbuka

| Isu | Penentu | Waktu |
|---|---|---|
| Penyedia gateway QRIS (Midtrans atau lain) | Tim + Pemilik, berdasarkan biaya per transaksi | Awal R4 |
| Penyedia WhatsApp resmi | Tim, berdasarkan biaya per percakapan | Awal R3 |
| Panjang slot 30 menit | Hasil UAT | Setelah R1 |
| DP pada pesanan online | Pemilik | R1 tercatat Kasir di tempat; QRIS di R4 |

## 12. Dokumen terkait

- [02-SRS.md](02-SRS.md): spesifikasi kebutuhan lengkap.
- [03-SDD.md](03-SDD.md): desain arsitektur, komponen, dan data.
- [04-UIUX-FLOW.md](04-UIUX-FLOW.md): arah desain dan alur layar.
- [05-TASK-BREAKDOWN.md](05-TASK-BREAKDOWN.md): pembagian pekerjaan per rilis.
