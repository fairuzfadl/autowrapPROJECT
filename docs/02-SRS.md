# SRS: Sistem Penjadwalan dan Manajemen Operasional Berbasis Kapasitas untuk Usaha Salon/Detailing Mobil

Versi Markdown dari `SRS_Kelompok_20_Capstone_Final (2).docx` (v1.0, November 2026). Isi kebutuhan sama dengan dokumen Word; diagram (use case, aktivitas) tetap di dokumen Word.

| Item | Isi |
|---|---|
| Mata kuliah | Capstone Project, S1 Teknik Informatika, Universitas Jenderal Achmad Yani |
| Kelompok | 20 |
| Mitra | 317 Autowrap, Cimahi |
| Standar | IEEE Std 830-1998, ISO/IEC/IEEE 29148 |
| Metode SDLC | V-Model |

---

## Bab I Pendahuluan

### 1.1 Tujuan

Dokumen ini mendefinisikan kebutuhan sistem yang menghubungkan pemesanan, kapasitas area kerja, antrean, dan status pengerjaan dalam satu alur, sehingga jadwal tidak bentrok, antrean tertata, dan administrasi berkurang. Dokumen menjadi pedoman analisis, perancangan, implementasi, dan pengujian.

Survei awal 317 Autowrap (15 Oktober 2026): antrean menumpuk, jadwal sering bentrok, administrasi harian 30 sampai 60 menit, garansi dicatat manual.

### 1.2 Pembaca

| Pembaca | Fokus |
|---|---|
| Tim Pengembang | Seluruh dokumen |
| QA / Test Engineer | Bab III, IV, Lampiran A |
| Pemilik dan staf 317 Autowrap | Bab II, III |
| Dosen Pembimbing | Kelengkapan dan kualitas kebutuhan |

### 1.3 Ruang lingkup

Aplikasi web yang dibuka lewat Chrome atau Safari tanpa instalasi, nyaman di HP. Mencakup pemesanan dengan cek jam kosong dan kapasitas, antrean dan tahap pengerjaan, nota dan pembayaran, riwayat pelanggan dan kendaraan, garansi, pengingat WhatsApp, stok bahan, laporan harian dan bulanan. Aplikasi didemokan, tidak diserahkan ke mitra.

**Tidak termasuk:** penggajian dan absensi, akuntansi lengkap, aplikasi native iOS/Android.

### 1.4 Referensi

- Spesifikasi Kebutuhan Sistem v1.0 (`02-kebutuhan-sistem.md`), revisi 23 Oktober 2026.
- `00-design-thinking.md`, `01-problem-space.md`, `03-user-stories.md`.
- Survei Google Form "Survei Kebutuhan Usaha Workshop / Salon Mobil", 317 Autowrap, 15 Oktober 2026.
- Project Charter Kelompok 20.
- IEEE Std 830-1998 dan ISO/IEC/IEEE 29148.
- UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.
- OMG UML 2.5.1 (Desember 2017); uml-diagrams.org.

### 1.5 Istilah

| Istilah | Arti |
|---|---|
| Area kerja | Tempat pengerjaan satu mobil pada satu waktu (slot di dokumen teknis). Ditentukan otomatis oleh sistem. |
| Booking / pesanan | Jadwal layanan untuk satu mobil dengan jam dan harga. |
| Kode booking | Kode unik pesanan, contoh `BK-261022-7K3P`. |
| Tahap pengerjaan | Menunggu, Dikerjakan, Pemeriksaan akhir (QC), Selesai, Diambil. |
| QC | Pemeriksaan kualitas oleh staf sebelum mobil dinyatakan Selesai. |
| Terlambat | Penanda otomatis bila belum Selesai melewati perkiraan selesai. Bukan tahap. |
| Tautan khusus | URL unik per pesanan untuk memantau status tanpa akun. |
| Walk-in | Pelanggan datang langsung tanpa memesan online. |
| DP | Uang muka. |
| QRIS | Standar kode QR pembayaran nasional. |
| Nota digital | Bukti bayar berbentuk PDF atau tautan. |
| UAT | User Acceptance Testing oleh Pemilik. |
| KB, KP, FR, NFR | Kebutuhan Bisnis, Kebutuhan Pengguna, Kebutuhan Fungsional, Kebutuhan Non-Fungsional. |
| M, S, C | MoSCoW: Must, Should, Could. |

---

## Bab II Deskripsi Umum

### 2.1 Organisasi

317 Autowrap, Cimahi: 5 sampai 15 mobil per hari, 4 sampai 6 area kerja, 4 sampai 8 karyawan bergaji tetap, berjalan 3 sampai 5 tahun (survei 1 responden).

### 2.2 Perspektif produk

Aplikasi web mandiri. Berinteraksi dengan WhatsApp (pesan) dan QRIS (pembayaran). Dikembangkan dengan V-Model.

Cara kerja:
1. Pelanggan membuka website dari HP, memilih layanan, ukuran mobil, dan jam kosong, lalu memesan.
2. Kasir melihat semua pesanan hari itu di layar antrean, mencatat kedatangan, menugaskan teknisi.
3. Teknisi membuka tugasnya di HP dan memperbarui tahap.
4. Pelanggan melihat tahap mobilnya lewat tautan khusus dan menerima WhatsApp saat selesai.
5. Kasir membuat nota dan mencatat pembayaran. Pemilik melihat laporan dan peringatan stok.

Rilis: R1 inti (beranda berisi daftar layanan, WhatsApp tombol), R2 beranda lengkap (FR-23), R3 WhatsApp otomatis (FR-09.2), R4 QRIS mandiri dan langganan (FR-13, FR-17).

### 2.3 Kelas pengguna

| Pengguna | Tugas | Cara masuk | Halaman awal | Karakteristik |
|---|---|---|---|---|
| Pelanggan | Memesan, melihat tahap, menerima nota dan pengingat | Tanpa akun | Beranda | Masyarakat umum, akses dari HP |
| Kasir | Pesanan, antrean, pembayaran, pelanggan, garansi | Email + kata sandi dari Pemilik | Antrean hari ini | Tidak harus melek teknologi; HP, tablet, laptop |
| Teknisi | Tugas, tahap, foto | Email + kata sandi dari Pemilik | Tugas saya | Di area kerja, memakai HP |
| Pemilik | Layanan, harga, area, pengguna, laporan, stok | Email + kata sandi | Laporan | Hak akses penuh |

### 2.4 Lingkungan operasi

- HP, tablet, atau laptop; Chrome atau Safari terbaru.
- Hosting dengan domain sendiri; basis data dipilih saat perancangan.
- Internet di lokasi stabil.
- Pihak ketiga: WhatsApp dan QRIS.
- Jam operasional awal 08.00-21.00 setiap hari, diatur Pemilik.

### 2.5 Batasan desain dan implementasi

- Tanpa langganan bulanan perangkat lunak; biaya bulanan hanya hosting, domain, dan pesan WhatsApp.
- Aplikasi web, bukan native.
- Pemesanan maksimal 30 hari ke depan; layanan selesai paling lambat jam tutup.
- Pelanggan tidak membatalkan atau menjadwal ulang sendiri.
- WhatsApp otomatis baru di R3; R1-R2 lewat tombol.
- QRIS mandiri di R4.
- Data pelanggan sesuai UU PDP.
- Tim 3 orang, 1 semester (15 pertemuan).

### 2.6 Asumsi, ketergantungan, risiko

**Asumsi:** internet stabil; pengguna nyaman memakai HP; Pemilik mengatur jam buka, hari libur, layanan, harga, garansi, interval pengingat; kebutuhan dari 1 usaha dipakai apa adanya.

**Ketergantungan:** WhatsApp, QRIS, hosting, domain, kesediaan mitra untuk uji coba dan UAT.

| Risiko | Keputusan |
|---|---|
| Survei hanya 1 responden | Pengaturan fleksibel (jam buka, garansi, interval pengingat) |
| WhatsApp resmi berbiaya | Tombol WhatsApp terformat di R1-R2, otomatis di R3 |
| Durasi riil berubah-ubah | Pemilik mengatur estimasi durasi per layanan |

---

## Bab III Kebutuhan Fungsional

23 kelompok (FR-01 sampai FR-23) yang dijabarkan menjadi 56 kebutuhan tunggal. Ditulis dengan pola SPOK.

### 3.1.1 Pemesanan dan penjadwalan

Data: kode booking, layanan, ukuran mobil (Kecil, Sedang, Besar/SUV), tanggal, jam mulai, perkiraan selesai, area kerja, nama, nomor WhatsApp, plat nomor, harga, status, alasan pembatalan.

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-01.1 | Pelanggan | Pelanggan memesan layanan melalui halaman pemesanan tanpa membuat akun. |
| FR-01.2 | Pelanggan | Pelanggan memilih jenis layanan dan ukuran mobil. |
| FR-01.3 | Pelanggan | Pelanggan mengisi nama, nomor WhatsApp, dan nomor polisi. |
| FR-01.4 | Pelanggan | Pelanggan melihat harga dan estimasi durasi sebelum mengirim pesanan. |
| FR-01.5 | Pelanggan | Pelanggan menerima pesan kesalahan bila isian wajib belum lengkap. |
| FR-01.6 | Pelanggan | Pelanggan melihat kode booking, jam, dan harga di halaman konfirmasi hanya setelah sistem memvalidasi kapasitas dan menyimpan pesanan secara permanen. |
| FR-02.1 | Pelanggan | Pelanggan memilih tanggal dan jam yang masih kosong dari daftar jam. |
| FR-02.2 | Pelanggan | Pelanggan melihat label "Penuh" pada jam yang terisi berdasarkan kapasitas area kerja. |
| FR-02.3 | Pelanggan | Pelanggan menerima penolakan bila layanan selesai melewati jam tutup. |
| FR-03.1 | Pelanggan & Kasir | Hanya pesanan pertama yang tervalidasi pada area dan waktu yang sama yang dikonfirmasi, sehingga jadwal tidak bentrok saat pemesanan bersamaan. |
| FR-03.2 | Pelanggan & Kasir | Pelanggan melihat rekomendasi jam kosong terdekat bila jam pilihannya terisi. |
| FR-04.1 | Kasir | Kasir mencatat pesanan walk-in di halaman antrean, dengan validasi kapasitas yang sama seperti pemesanan online. |
| FR-04.2 | Kasir | Kasir mengubah jam pesanan; sistem menolak perubahan yang bentrok. |
| FR-04.3 | Kasir | Kasir memindahkan area kerja pesanan; sistem menolak pemindahan ke area yang bentrok. |
| FR-04.4 | Kasir | Kasir membatalkan pesanan berstatus Menunggu beserta alasannya. |
| FR-05.1 | Kasir & Pemilik | Kasir dan Pemilik melihat jadwal harian di kalender visual per area kerja. |
| FR-05.2 | Kasir & Pemilik | Kalender membedakan slot kosong dan terisi dengan jelas. |

### 3.1.2 Antrean dan tahap pengerjaan

Data: tahap, waktu dan nama pengubah, alasan mundur, teknisi, tanda Terlambat, tautan khusus, foto sebelum dan sesudah.

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-06.1 | Kasir | Kasir memantau urutan kendaraan, area kerja, teknisi, dan estimasi selesai di papan antrean harian. |
| FR-06.2 | Kasir | Kasir melihat label "Terlambat" pada kendaraan yang melewati estimasi selesai. |
| FR-07.1 | Teknisi & Kasir | Tahap maju satu per satu. Teknisi hanya memajukan kendaraan miliknya sampai QC; Selesai dan Diambil hanya oleh Kasir. |
| FR-07.2 | Teknisi & Kasir | Riwayat tahap menampilkan waktu, pengubah, dan alasan mundur. Teknisi hanya melihat riwayat kendaraan miliknya. |
| FR-07.3 | Kasir | Kasir memundurkan tahap satu langkah dengan alasan wajib (termasuk QC tidak lolos kembali ke Dikerjakan); sistem mencatat waktu, pengubah, dan alasan. |
| FR-08.1 | Pelanggan | Pelanggan melacak tahap lewat tautan khusus tanpa akun. |
| FR-08.2 | Pelanggan | Pelanggan melihat foto pengerjaan lewat tautan khusus. |
| FR-09.1 | Kasir & Pelanggan | Kasir mengirim WhatsApp berisi tautan khusus lewat tombol kirim cepat setelah menandai Selesai (R1-R2 saja). |
| FR-09.2 | Pelanggan | Pelanggan menerima WhatsApp otomatis paling lambat 1 menit setelah Selesai (R3, menggantikan FR-09.1). |
| FR-10.1 | Teknisi | Teknisi mengunggah foto sebelum dan sesudah pengerjaan di halaman Tugas saya. |

### 3.1.3 Layanan, harga, pembayaran

Data: nama layanan, durasi, harga per ukuran, nota (kode booking, plat, layanan, ukuran, total), pembayaran (metode, jumlah, sisa).

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-11.1 | Pemilik | Pemilik mengatur daftar layanan. |
| FR-11.2 | Pemilik | Pemilik mengatur estimasi durasi tiap layanan. |
| FR-11.3 | Pemilik | Pemilik mengatur harga tiap layanan per ukuran kendaraan. |
| FR-12.1 | Kasir | Kasir menerbitkan nota digital. |
| FR-12.2 | Kasir | Kasir mencatat pembayaran manual (tunai, QRIS, transfer, DP). |
| FR-13.1 | Pelanggan | Pelanggan membayar DP atau pelunasan dengan QRIS (R4). |
| FR-13.2 | Pelanggan | Status pembayaran terbarui otomatis setelah QRIS berhasil (R4). |

### 3.1.4 Pelanggan, garansi, pengingat

Data: nama, WhatsApp, plat, jenis mobil, riwayat layanan, masa garansi, keluhan dan statusnya, persetujuan pengingat, paket langganan.

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-14.1 | Kasir | Kasir mencari pelanggan berdasarkan plat atau nomor WhatsApp. |
| FR-14.2 | Kasir | Kasir mengelola pelanggan dan kendaraan; sistem membuat data pelanggan otomatis dari setiap pesanan baru bila belum ada. |
| FR-14.3 | Kasir | Kasir melihat riwayat layanan pelanggan. |
| FR-15.1 | Kasir | Kasir mencatat masa garansi setiap pesanan. |
| FR-15.2 | Kasir | Kasir mencatat keluhan dan status penanganannya. |
| FR-16.1 | Kasir & Pelanggan | Kasir mengirim pengingat perawatan WhatsApp sesuai interval yang Pemilik tetapkan. |
| FR-17.1 | Pelanggan | Pelanggan berlangganan paket cuci dengan kuota dan masa berlaku (R4). |
| FR-17.2 | Kasir | Kasir mengelola paket langganan: kuota, sisa kunjungan, masa berlaku (R4). |

### 3.1.5 Stok dan laporan

Data: bahan (wax, polish, coating), stok masuk, takaran per layanan, stok terpakai, batas minimum, laporan harian dan bulanan.

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-18.1 | Pemilik | Pemilik mencatat penambahan stok bahan. |
| FR-18.2 | Pemilik | Stok berkurang otomatis sesuai takaran satu kali per pesanan saat Selesai, dan bertambah kembali bila Kasir memundurkan dari Selesai, sehingga tidak pernah ganda. |
| FR-19.1 | Pemilik | Pemilik menetapkan batas minimum stok. |
| FR-19.2 | Pemilik & Kasir | Pemilik dan Kasir memantau daftar peringatan stok menipis. |
| FR-20.1 | Pemilik | Pemilik melihat laporan harian dan bulanan: pendapatan, jumlah kendaraan, layanan terlaris. |
| FR-20.2 | Pemilik | Sistem menyusun laporan otomatis dari data transaksi tanpa input manual. |
| FR-21.1 | Pemilik | Pemilik mengunduh laporan dalam format Excel atau CSV. |

### 3.1.6 Pengguna

Data: email, kata sandi (tidak dapat dibaca), peran (Pemilik, Kasir, Teknisi), status aktif.

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-22.1 | Semua staf | Staf masuk dengan email dan kata sandi. |
| FR-22.2 | Semua staf | Staf mengakses fitur sesuai batasan peran. |
| FR-22.3 | Pemilik | Pemilik mengelola akun staf dan perannya. |

### 3.1.7 Halaman publik

Data: layanan dengan durasi dan harga mulai, cara memesan, cek status, jam buka, lokasi.

| Kode | Pengguna | Kebutuhan |
|---|---|---|
| FR-23.1 | Pelanggan | Pelanggan melihat katalog layanan dengan durasi dan harga mulai. |
| FR-23.2 | Pelanggan | Pelanggan melihat panduan pemesanan. |
| FR-23.3 | Pelanggan | Pelanggan memeriksa status booking. |
| FR-23.4 | Pelanggan | Pelanggan melihat jam operasional dan lokasi. |

### 3.2 Use case

Relasi: UC-01 «include» UC-02; UC-06 «extend» UC-10 (metode QRIS); UC-05 «extend» UC-12 (saat tahap menjadi Selesai). Diagram: Gambar 3.1 di dokumen Word.

| ID | Use case | Aktor | FR |
|---|---|---|---|
| UC-01 | Memesan Layanan | Pelanggan | FR-01, FR-03 |
| UC-02 | Memilih Jam Kosong | Pelanggan | FR-02, FR-03 |
| UC-03 | Melihat Beranda | Pelanggan | FR-23 |
| UC-04 | Melihat Status Pengerjaan | Pelanggan | FR-08, FR-10 |
| UC-05 | Menerima Pesan WhatsApp | Pelanggan; Kasir | FR-09, FR-16 |
| UC-06 | Membayar via QRIS (R4) | Pelanggan | FR-13 |
| UC-07 | Berlangganan Paket (R4) | Pelanggan; Kasir | FR-17 |
| UC-08 | Mengelola Pesanan | Kasir | FR-04 |
| UC-09 | Melihat Antrean dan Jadwal | Kasir; Pemilik | FR-05, FR-06 |
| UC-10 | Membuat Nota dan Mencatat Pembayaran | Kasir | FR-12 |
| UC-11 | Mengelola Pelanggan dan Garansi | Kasir | FR-14, FR-15 |
| UC-12 | Memperbarui Tahap Pengerjaan | Teknisi; Kasir | FR-07 |
| UC-13 | Mengunggah Foto Pengerjaan | Teknisi | FR-10 |
| UC-14 | Mengelola Layanan dan Harga | Pemilik | FR-11 |
| UC-15 | Mengelola Stok Bahan | Pemilik; Kasir | FR-18, FR-19 |
| UC-16 | Melihat dan Mengunduh Laporan | Pemilik | FR-20, FR-21 |
| UC-17 | Mengelola Pengguna dan Hak Akses | Semua staf | FR-22 |

### 3.3 Skenario use case

Format: **A** = aksi aktor, **S** = respon sistem.

**UC-01 Memesan Layanan**
1. A: Pelanggan membuka beranda, menekan "Booking sekarang".
2. S: Menampilkan halaman pemesanan dengan pilihan layanan.
3. A: Memilih layanan dan ukuran mobil.
4. S: Menampilkan harga dan perkiraan durasi.
5. A: Memilih tanggal dan jam (UC-02), mengisi nama, WhatsApp, plat, menyetujui penggunaan data, menekan "Pesan".
6. S: Memeriksa isian dan kapasitas, menyimpan pesanan, menampilkan konfirmasi (kode booking, jam, harga).

Alternatif: isian kosong/salah → pesan kesalahan tanpa menghapus isian lain. Jam baru saja terisi → pemberitahuan dan tiga jam kosong terdekat, isian tetap.

**UC-02 Memilih Jam Kosong**
1. A: Memilih tanggal.
2. S: Menghitung jam kosong dari durasi layanan dan jumlah area, memberi label "Penuh".
3. A: Memilih jam kosong.
4. S: Menyimpan pilihan, lanjut ke data pelanggan.

Alternatif: jam "Penuh" tidak dapat dipilih; layanan yang melewati jam tutup tidak dapat dipesan.

**UC-03 Melihat Beranda**
1. A: Membuka alamat website.
2. S: Menampilkan layanan (durasi, harga mulai), cara memesan, cek status, jam buka, lokasi, tombol "Booking sekarang".
3. A: Menekan "Booking sekarang". 4. S: Membuka halaman pemesanan.

**UC-04 Melihat Status Pengerjaan**
1. A: Membuka tautan khusus. 2. S: Menampilkan tahap dan perkiraan selesai.
3. A: Membuka bagian foto. 4. S: Menampilkan foto sebelum dan sesudah.

Alternatif: tautan hanya membuka pesanan miliknya sendiri.

**UC-05 Menerima Pesan WhatsApp**
1. A (Kasir): Menandai Selesai.
2. S: Menyiapkan pesan (plat, tautan khusus); R1-R2 menampilkan tombol kirim, R3 mengirim otomatis ≤ 1 menit.
3. A (Kasir, R1-R2): Menekan tombol kirim.
4. S: Membuka WhatsApp dengan draf terisi; pelanggan menerima pesan.

Alternatif: pada tanggal pengingat, Kasir mengirim pengingat (jenis layanan, ajakan memesan) hanya ke pelanggan yang setuju.

**UC-06 Membayar via QRIS (R4)**
1. A: Memilih bayar DP atau pelunasan via QRIS. 2. S: Menampilkan QRIS dan jumlah.
3. A: Memindai dan membayar. 4. S: Menerima konfirmasi, mengubah status pembayaran otomatis.

**UC-07 Berlangganan Paket (R4)**
1. A: Memilih paket. 2. S: Mencatat langganan, kuota, masa berlaku.
3. A: Memakai paket; Kasir mencatat pemakaian. 4. S: Mengurangi sisa kunjungan.

Alternatif: paket habis atau kedaluwarsa tidak dapat dipakai.

**UC-08 Mengelola Pesanan**
1. A: Kasir membuka "Antrean hari ini", memilih tambah atau pesanan yang ada.
2. S: Menampilkan formulir baru atau rincian.
3. A: Mengisi layanan, ukuran, plat, WhatsApp (baru), atau ubah jam, pindah area, batal.
4. S: Mencegah bentrok, menyimpan, menampilkan ke seluruh staf tanpa muat ulang.

Alternatif: batal hanya untuk Menunggu, alasan wajib; jam yang dibatalkan dibuka kembali. Pemindahan ke area bentrok ditolak.

**UC-09 Melihat Antrean dan Jadwal**
1. A: Kasir membuka "Antrean hari ini".
2. S: Menampilkan urutan mobil, area, teknisi, estimasi selesai, tanda "Terlambat".
3. A: Memilih tampilan kalender harian.
4. S: Menampilkan kalender per area kerja, kosong dan terisi dibedakan.

**UC-10 Membuat Nota dan Mencatat Pembayaran**
1. A: Kasir membuka pesanan yang akan dibayar. 2. S: Menampilkan rincian dan total.
3. A: Memilih metode dan nominal. 4. S: Mencatat, menghitung sisa, membuat nota.
5. A: Membagikan nota. 6. S: Menyediakan nota PDF atau tautan.

**UC-11 Mengelola Pelanggan dan Garansi**
1. A: Mencari dengan plat atau WhatsApp.
2. S: Menampilkan profil, mobil, riwayat, tanpa duplikasi pelanggan.
3. A: Mengubah data, melihat garansi, mencatat keluhan.
4. S: Menyimpan, menghitung garansi sejak Selesai sesuai durasi dari Pemilik, mencatat keluhan dan statusnya.

Alternatif: garansi lewat masa berlaku diberi tanda "Kedaluwarsa".

**UC-12 Memperbarui Tahap Pengerjaan**
1. A: Teknisi membuka "Tugas saya". 2. S: Menampilkan mobil miliknya.
3. A: Memajukan tahap Menunggu → Dikerjakan → QC.
4. S: Maju satu langkah, mencatat waktu dan pengubah, memperbarui antrean seluruh staf.
5. A: Kasir memeriksa, menandai Selesai, lalu Diambil.
6. S: Mencatat Selesai atau Diambil dengan waktu dan pengubah.

Alternatif: hanya maju satu langkah; teknisi hanya sampai QC untuk mobil miliknya. Hanya Kasir yang mundur satu tahap dengan alasan; QC gagal kembali ke Dikerjakan.

**UC-13 Mengunggah Foto Pengerjaan**
1. A: Teknisi memilih mobil, mengunggah foto sebelum. 2. S: Menyimpan foto.
3. A: Mengunggah foto sesudah. 4. S: Menyimpan; Kasir dan Pelanggan dapat melihat.

Alternatif: foto boleh dilewati, tetapi sistem memperingatkan bila foto sesudah belum ada.

**UC-14 Mengelola Layanan dan Harga**
1. A: Pemilik membuka pengaturan layanan. 2. S: Menampilkan layanan, durasi, harga Kecil/Sedang/Besar.
3. A: Menambah atau mengubah. 4. S: Menyimpan; harga baru tampil di pemesanan.

Alternatif: perubahan hanya berlaku untuk pesanan baru.

**UC-15 Mengelola Stok Bahan**
1. A: Pemilik mencatat stok masuk. 2. S: Menambah stok.
3. A: Mengatur batas minimum dan takaran per layanan.
4. S: Mengurangi stok saat Selesai; bahan di bawah minimum muncul di daftar peringatan.

Alternatif: stok dikembalikan bila Kasir memundurkan dari Selesai; pengurangan hanya sekali per pesanan.

**UC-16 Melihat dan Mengunduh Laporan**
1. A: Pemilik membuka Laporan, memilih harian atau bulanan.
2. S: Menampilkan pendapatan, jumlah mobil, layanan terlaris.
3. A: Menekan unduh (Excel/CSV). 4. S: Menghasilkan berkas dengan isi sama seperti layar.

Alternatif: pendapatan dari nota lunas saja, pesanan batal dikecualikan.

**UC-17 Mengelola Pengguna dan Hak Akses**
1. A: Staf mengisi email dan kata sandi.
2. S: Memverifikasi, mengarahkan ke halaman awal sesuai peran.
3. A: Pemilik membuat akun, menentukan peran, atau menonaktifkan akun.
4. S: Menyimpan, memblokir akun nonaktif, membatasi akses per peran.

Alternatif: staf belum masuk diarahkan ke login. Teknisi yang membuka URL laporan ditolak dengan pesan "halaman khusus pemilik".

### 3.4 Diagram aktivitas

Gambar 3.2 (UC-01/UC-02) dan Gambar 3.3 (UC-12) ada di dokumen Word. Gambar 3.3 mencakup aksi otomatis saat Selesai: pengurangan stok, pencatatan garansi, dan pesan WhatsApp.

---

## Bab IV Kebutuhan Non-Fungsional

### 4.1 Performa

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-03 | Kecepatan | Beranda dan cek jam kosong < 3 detik pada 4G. |
| NFR-04 | Ketersediaan | ≥ 99% jam operasional (08.00-21.00); henti ≤ 8 menit per hari. |
| NFR-09 | Kapasitas | Lancar untuk 6 area kerja dan 30 pesanan per hari; siap dikembangkan untuk cabang. |

### 4.2 Keamanan

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-05 | Akurasi dan keamanan data | Tidak ada dua pesanan pada area dan jam sama; cadangan otomatis harian. |
| NFR-06 | Keamanan | Hanya pengguna berhak melihat dan mengubah data; HTTPS; kata sandi tidak dapat dibaca; batas per peran; tahan serangan lewat kolom isian. |
| NFR-07 | Privasi | Data hanya untuk melayani pesanan; persetujuan sebelum disimpan; dihapus atas permintaan; patuh UU PDP. |

### 4.3 Atribut kualitas

| ID | Atribut | Kebutuhan |
|---|---|---|
| NFR-01 | Usability | Staf awam mencatat walk-in (4 isian) < 2 menit tanpa pelatihan. |
| NFR-02 | Kesesuaian perangkat | Nyaman di HP 360 px, tablet, laptop; Chrome/Safari terbaru; tanpa gulir samping. |
| NFR-08 | Interoperabilitas | WhatsApp dan QRIS. |
| NFR-10 | Maintainability | Kode rapi dan terdokumentasi. |
| NFR-11 | Biaya | Tanpa langganan bulanan perangkat lunak. |
| NFR-12 | Testability | Diuji tim dan diterima Pemilik sebelum dipakai. |

---

## Bab V Kebutuhan Data

### 5.1 Input

| Data | Isian | Pengisi | Rujukan |
|---|---|---|---|
| Pemesanan online | Layanan, ukuran, tanggal, jam, nama, WhatsApp, plat, persetujuan data | Pelanggan | FR-01, NFR-07 |
| Walk-in | Layanan, ukuran, plat, WhatsApp | Kasir | FR-04, NFR-01 |
| Perubahan pesanan | Jam baru, area baru, alasan batal | Kasir | FR-04 |
| Tahap | Tahap baru, alasan mundur, penugasan teknisi | Teknisi, Kasir | FR-07 |
| Foto | Sebelum dan sesudah | Teknisi | FR-10 |
| Pengaturan usaha | Layanan, durasi, harga per ukuran, jumlah area, jam buka, hari tutup, tanggal libur, garansi, interval pengingat | Pemilik | FR-02, FR-11, FR-15, FR-16, FR-23 |
| Pembayaran | Metode, jumlah | Kasir | FR-12 |
| Pelanggan dan mobil | Nama, WhatsApp, plat, jenis mobil, persetujuan pengingat | Kasir | FR-14, FR-16 |
| Garansi dan keluhan | Masa garansi, isi keluhan, status | Kasir | FR-15 |
| Paket langganan | Jenis, kuota, masa berlaku | Kasir | FR-17 |
| Bahan | Stok masuk, takaran per layanan, batas minimum | Pemilik | FR-18, FR-19 |
| Akun staf | Email, kata sandi, peran, status | Pemilik; semua staf | FR-22 |

### 5.2 Output

| Keluaran | Isi | Penerima | Rujukan |
|---|---|---|---|
| Konfirmasi booking | Kode, jam, harga | Pelanggan | FR-01 |
| Daftar jam | Jam kosong dan "Penuh" | Pelanggan, Kasir | FR-02, FR-03 |
| Antrean hari ini | Urutan, area, teknisi, estimasi, "Terlambat" | Kasir | FR-06 |
| Kalender harian | Pesanan per area | Kasir, Pemilik | FR-05 |
| Status pesanan | Tahap, estimasi, foto | Pelanggan | FR-08, FR-10 |
| Pesan WhatsApp | Mobil selesai, pengingat | Pelanggan | FR-09, FR-16 |
| Nota digital | Kode, plat, layanan, ukuran, total, pembayaran, sisa | Pelanggan, Kasir | FR-12 |
| Tanda garansi | Masa berlaku, "Kedaluwarsa" | Kasir | FR-15 |
| Peringatan stok | Bahan di bawah minimum | Pemilik, Kasir | FR-19 |
| Laporan | Pendapatan, jumlah mobil, layanan terlaris; Excel/CSV | Pemilik | FR-20, FR-21 |
| Beranda | Layanan, cara memesan, cek status, jam buka, lokasi | Pelanggan | FR-23 |

---

## Bab VI Antarmuka Eksternal

**Pengguna:** halaman awal per peran (Beranda, Antrean hari ini, Tugas saya, Laporan); responsif diuji di 360 px; pesan kesalahan tanpa menghapus isian lain.

**Perangkat keras:** HP, tablet, laptop; HP teknisi dapat mengunggah foto.

**Perangkat lunak:** Chrome atau Safari terbaru, OS bebas. Basis data, kerangka kerja, penyedia WhatsApp dan QRIS dipilih saat perancangan (lihat SDD).

**Komunikasi:** HTTPS untuk semua akses; WhatsApp lewat tombol (R1-R2) dan otomatis (R3); QRIS (R4); perubahan pesanan tampil ke staf tanpa muat ulang.

---

## Lampiran A Keterlacakan

| KB | Kebutuhan bisnis | KP | FR dan NFR |
|---|---|---|---|
| KB-01 | Mencegah jadwal bentrok | KP-02, KP-06 | FR-02, FR-03, FR-04, NFR-05 |
| KB-02 | Antrean terpusat | KP-03, KP-05, KP-09, KP-10 | FR-05 s.d. FR-10, NFR-03, NFR-09 |
| KB-03 | Rekap administrasi ≤ 10 menit | KP-07, KP-13 | FR-12, FR-14, FR-20, FR-21, NFR-01 |
| KB-04 | Peringatan stok cepat | KP-12 | FR-18, FR-19 |
| KB-05 | Garansi dan keluhan rapi | KP-08 | FR-15 |
| KB-06 | Pemesanan mudah dan pasti | KP-01, KP-11 | FR-01, FR-11, FR-23, NFR-02, NFR-04 |
| KB-07 | Perawatan berkala | KP-04 | FR-13, FR-16, FR-17, NFR-08 |
| KB-08 | Biaya terjangkau | - | NFR-10, NFR-11 |
| KB-09 | Akses terbatas sesuai wewenang | KP-14 | FR-22, NFR-05, NFR-06, NFR-07 |

NFR-12 berlaku untuk seluruh kebutuhan.
