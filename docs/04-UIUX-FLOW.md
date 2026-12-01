# UI/UX Flow: Sistem Penjadwalan 317 Autowrap

Disusun dengan proses anti-slop-web: arah desain dulu, lalu alur, lalu guardrail. Sumber: SRS v1.0 (Bab II, III, VI) dan SDD v1.1 (Bab V, mockup S1-S8).

**Status: proposed.** Palet, huruf, dan signature di bawah adalah usulan tim yang belum dikonfirmasi Pemilik 317 Autowrap atau UI/UX Designer (Noval). Ubah bagian 2 bila mitra punya logo atau warna merek.

---

## 1. Konteks produk

| Item | Isi |
|---|---|
| Produk | Pemesanan dan operasional salon/detailing mobil berbasis kapasitas area kerja |
| Pengguna | Pelanggan (tanpa akun, HP), Kasir (meja depan, awam teknologi), Teknisi (area kerja, HP, tangan kotor), Pemilik (laporan) |
| Lingkungan | Pelanggan: di rumah atau jalan, 4G. Kasir: meja depan, laptop/tablet, terang. Teknisi: bengkel, sarung tangan, cahaya tidak rata. Pemilik: kantor atau HP |
| Perangkat | Mobile-first, lebar minimum 360 px. Kasir juga di laptop ≥ 1024 px |
| Bahasa | Indonesia; tanggal `Sen, 7 Des 2026`; jam `14.30`; uang `Rp350.000` |

### Archetype per permukaan

| Permukaan | Archetype utama | Sekunder | Alasan |
|---|---|---|---|
| Publik (S1-S4) | APPLICATION | MARKETING (S1 saja) | Tugas utamanya memesan, bukan dibujuk. Beranda cukup memberi info dan satu ajakan |
| Kasir (S6, S9-S15) | OPERATIONS | APPLICATION | Memantau antrean di bawah tekanan waktu; status harus terbaca sekilas |
| Teknisi (S7) | APPLICATION | - | Satu tugas, sedikit tombol besar |
| Pemilik (S8, S16-S19) | DASHBOARD | APPLICATION | Ringkasan angka lalu pengaturan master |

### Dial

| Permukaan | VARIANCE | MOTION | DENSITY | CHARACTER |
|---|---:|---:|---:|---:|
| Publik | 3 | 2 | 3 | 6 |
| Kasir | 2 | 1 | 7 | 4 |
| Teknisi | 1 | 1 | 2 | 4 |
| Pemilik | 2 | 1 | 6 | 4 |

- **VARIANCE rendah di semua permukaan:** alur pemesanan dan antrean harus dapat diprediksi; anatomi sama di setiap layar adalah fitur.
- **MOTION 1-2:** hanya umpan balik status (slot terpilih, tahap berubah). Polling 10 detik tidak boleh membuat baris melompat.
- **DENSITY:** kasir melihat 15-30 mobil sekaligus (7); teknisi butuh target sentuh besar (2); pelanggan satu langkah per layar (3).
- **CHARACTER:** publik 6 agar terasa milik 317 Autowrap, bukan template booking; staf 4 karena konsistensi lebih penting.

---

## 2. Arah desain

### 2.1 Arah yang dipertimbangkan

**A. "Kartu kerja bengkel"** (direkomendasikan)
Ide: setiap pesanan adalah kartu kerja (job card) seperti yang ditempel di dasbor mobil di bengkel: plat besar, layanan, jam, area, cap tahap. Palet kertas netral dingin, hijau-petrol untuk aksi, kuning lakban (masking tape) hanya untuk satu penanda. Huruf sans humanis, plat nomor dan kode booking dalam mono. Komposisi grid ketat, pembatas garis alih-alih kartu bertumpuk.
Cocok: CHARACTER 4-6, DENSITY 3-7. Risiko: bisa terasa "kantoran" bila signature tidak dijalankan.

**B. "Kilap wrap"**
Ide: tema gelap mengilap seperti film wrap, aksen neon. Risiko tinggi: ini estetika generik "otomotif premium" yang dipakai ribuan template, tidak terbaca di bawah cahaya bengkel, dan kontras status buruk. Ditolak.

**C. "Sistem polos"**
Ide: tampilan bawaan Tailwind/komponen standar tanpa merek. Aman untuk staf, tetapi beranda dan pemesanan tidak terasa milik usaha mitra. Dipakai sebagai cadangan bila waktu habis.

**Pilihan: A.** Berasal dari benda nyata di bengkel (kartu kerja, plat, lakban), menghasilkan hierarki jelas untuk antrean, dan ringan untuk 4G.

### 2.2 Terasa seperti / tidak seperti

| Terasa | Tidak terasa |
|---|---|
| Pasti: jam dan harga tidak berubah-ubah | Promosi berlebihan, "solusi terbaik" |
| Cekatan, seperti meja kasir yang rapi | Dasbor SaaS generik |
| Jujur soal kapasitas ("Penuh" ditulis jelas) | Otomotif mewah gelap dengan neon |

### 2.3 Signature: rel slot

Satu elemen yang muncul di seluruh produk: **rel slot**, yaitu deretan blok 30 menit per area kerja. Ini bukan dekorasi; ini model kapasitas sistem (SDD 4.1) yang diperlihatkan apa adanya.

| Layar | Bentuk rel slot |
|---|---|
| S2 Pemesanan | Kisi jam: blok kosong dapat dipilih, blok "Penuh" diarsir garis miring + teks |
| S3 Konfirmasi | Blok jam terpilih ditampilkan sebagai potongan rel (mis. 4 blok = 2 jam) |
| S4 Status | Rel waktu pesanan dengan penanda "sekarang" |
| S6 Antrean | Mini-rel di setiap baris: posisi pesanan di jam hari ini |
| S9 Kalender | Rel penuh per area (A1-A6), sumbu jam 08.00-21.00 |

Aturan: arsir untuk "Penuh/terisi" selalu sama; warna tidak pernah satu-satunya pembeda.

### 2.4 Palet

Dihasilkan dengan `scripts/palette.py --primary "#14535c" --accent "#e0a526" --neutral-tint primary`. Hijau-petrol dari warna cat dinding bengkel dan lap mikrofiber; kuning dari lakban masking yang dipakai saat poles/wrap.

| Token | Nilai | Peran |
|---|---|---|
| `surface-page` | `#f4fcfd` | Latar halaman |
| `surface-raised` | `#ffffff` | Kartu kerja, panel |
| `border` | `#e0e8e9` | Garis pembatas |
| `text-primary` | `#14191a` | Teks utama (17:1) |
| `text-secondary` | `#4f5556` | Teks sekunder (7,3:1) |
| `action-primary` | `#295e66` (primary-700) | Tombol utama, tautan, fokus. Label putih ≥ 7:1 |
| `action-primary-hover` | `#1b484f` | Hover/tekan |
| `accent` (lakban) | `#e0b975` latar + teks `#3f2b00` | Hanya: label kode booking dan slot terpilih |

**Warna status tahap** (selalu disertai ikon + teks):

| Tahap | Warna | Ikon | Catatan |
|---|---|---|---|
| Menunggu | netral `#4f5556` | jam | |
| Dikerjakan | biru `#1d4ed8` | kunci pas | |
| Pemeriksaan akhir (QC) | ungu `#6d28d9` | kaca pembesar | Bukan kuning, agar tidak tertukar dengan aksen |
| Selesai | hijau `#15803d` | centang | |
| Diambil | netral garis luar | mobil keluar | Diredupkan |
| Batal | netral, dicoret | silang | Disembunyikan dari papan secara bawaan |
| **Terlambat** (penanda) | merah `#b91c1c` | segitiga | Label terpisah dari tahap; baris diberi garis kiri merah |

Tema: terang saja. Alasan: bengkel terang dan layar kasir di siang hari; tema gelap menambah biaya uji tanpa kebutuhan dari SRS. Kontras token di atas sudah dicek (laporan skrip: semua pasangan PASS).

### 2.5 Tipografi

| Peran | Huruf | Alasan |
|---|---|---|
| UI dan isi | **Plus Jakarta Sans** (self-host, subset Latin, 400/600/700) | Dirancang di Indonesia, angka jelas, mendukung tabular figures |
| Plat, kode booking, jam di tabel | **JetBrains Mono** (500) | Plat `D 1234 ABC` dan kode `BK-261207-7K3P` mudah dibaca dan disalin; tidak tertukar 0/O |
| Cadangan | `system-ui, sans-serif` | Bila font gagal dimuat |

Skala: rasio 1,2. Isi 16 px (tidak pernah < 16 px pada input agar Safari tidak zoom). Tabel kasir 14 px. Kode booking di S3: 28 px mono. Angka laporan: tabular.

### 2.6 Bahasa komponen

| Elemen | Aturan |
|---|---|
| Radius | Input dan tombol 6 px; kartu kerja 8 px; pill hanya untuk label tahap |
| Bayangan | Tidak ada, kecuali dialog dan bottom sheet |
| Kartu | Hanya untuk objek yang memang kartu: kartu kerja teknisi, kartu layanan beranda. Antrean kasir memakai tabel |
| Tombol | Satu tombol primer per layar. Destruktif (Batal pesanan, Nonaktifkan akun) berwarna merah garis luar + dialog konfirmasi |
| Target sentuh | ≥ 44 px; teknisi ≥ 56 px |
| Input | Label di atas, galat di bawah isian, isian lain tidak dihapus |
| Dialog | Hanya untuk alasan wajib (mundur, batal) dan konfirmasi destruktif. Formulir walk-in memakai bottom sheet di HP, panel samping di laptop |

### 2.7 Gerak

- Hanya: pilih slot (latar berubah 120 ms), tahap berubah (label berkedip latar sekali 600 ms), bottom sheet masuk (200 ms).
- `prefers-reduced-motion`: semua diganti perubahan instan.
- Polling: data diganti di tempat; urutan baris tidak boleh melompat saat pengguna sedang membuka menu baris.
- CSS saja; tidak ada pustaka animasi.

### 2.8 Larangan proyek

- Tidak ada testimoni, rating bintang, atau angka "1000+ pelanggan puas" yang tidak berasal dari data nyata mitra.
- Tidak ada carousel otomatis di beranda.
- Tidak ada teks gradien, latar blob, atau kaca buram.
- Tidak ada emoji di UI staf.
- Tidak ada status yang hanya dibedakan warna.
- Tidak ada foto stok mobil mewah; pakai foto hasil kerja 317 Autowrap atau tanpa foto.

---

## 3. Inventaris layar

S1-S8 berasal dari SDD. S9 ke atas ditambahkan karena FR-nya ada tetapi layarnya belum dimockup.

| Kode | Layar | Peran | Rute | FR | Rilis |
|---|---|---|---|---|---|
| S1 | Beranda | Publik | `/` | FR-23 | R1 (daftar), R2 |
| S2 | Pemesanan | Publik | `/booking` | FR-01-03 | R1 |
| S3 | Konfirmasi | Publik | `/booking/{kode}/konfirmasi` | FR-01.6 | R1 |
| S4 | Status pengerjaan | Publik | `/status/{token}` | FR-08 | R1 |
| S5 | Login staf | Staf | `/login` | FR-22.1 | R1 |
| S6 | Antrean hari ini | Kasir | `/kasir/antrean` | FR-04, 06, 07, 09.1 | R1 |
| S7 | Tugas saya | Teknisi | `/teknisi/tugas` | FR-07, 10 | R1 |
| S8 | Laporan | Pemilik | `/pemilik/laporan` | FR-19.2, 20, 21 | R1 |
| S9 | Kalender per area | Kasir, Pemilik | `/kalender` | FR-05 | R1 |
| S10 | Walk-in (sheet) | Kasir | dari S6 | FR-04.1 | R1 |
| S11 | Detail pesanan | Kasir | dari S6 | FR-04.2-4.4, 07.2, 07.3 | R1 |
| S12 | Nota dan pembayaran | Kasir | dari S11 | FR-12 | R1 |
| S13 | Pelanggan | Kasir | `/pelanggan` | FR-14 | R1 |
| S14 | Garansi dan keluhan | Kasir | `/garansi` | FR-15 | R1 |
| S15 | Pengingat perawatan | Kasir | `/pengingat` | FR-16 | R1 |
| S16 | Stok bahan + peringatan | Pemilik (Kasir lihat) | `/pemilik/stok`, `/peringatan-stok` | FR-18, 19 | R1 |
| S17 | Layanan dan harga | Pemilik | `/pemilik/layanan` | FR-11 | R1 |
| S18 | Pengguna | Pemilik | `/pemilik/pengguna` | FR-22.3 | R1 |
| S19 | Pengaturan usaha | Pemilik | `/pemilik/pengaturan` | SRS 2.6, FR-02.3, 23.4 | R1 |
| S20 | Nota publik | Publik | `/nota/{token}` | FR-12.1 | R1 |
| S21 | Bayar QRIS | Publik | `/pay/{kode}` | FR-13 | R4 |
| S22 | Paket langganan | Publik, Kasir | `/langganan` | FR-17 | R4 |
| E403 | Akses ditolak | Staf | - | FR-22.2 | R1 |

Rute S15, S19, S20 belum ada di SDD (lihat 03-SDD.md bagian 7).

### Navigasi staf

| Peran | HP (bar bawah, maks 4 + "Lainnya") | Laptop (sidebar) |
|---|---|---|
| Kasir | Antrean · Kalender · Pelanggan · Lainnya (Garansi, Pengingat, Stok menipis) | Sama, semua terbuka |
| Teknisi | Tidak ada bar; hanya Tugas saya + menu akun | Sama |
| Pemilik | Laporan · Kalender · Stok · Lainnya (Layanan, Pengguna, Pengaturan) | Sama |

Badge angka pada "Stok" / "Lainnya" bila ada bahan di bawah minimum.

---

## 4. Alur pengguna

### F1. Pelanggan memesan (UC-01, UC-02)

```
S1 Beranda ──[Booking sekarang]──▶ S2 Pemesanan
  Langkah 1  Layanan + ukuran mobil ─▶ harga & durasi tampil
  Langkah 2  Tanggal ─▶ rel slot (kosong / Penuh)
  Langkah 3  Pilih jam
  Langkah 4  Nama, WhatsApp, plat, ☐ persetujuan ─▶ [Pesan]
        │
        ├─ galat isian ─▶ tetap di langkah 4, galat di bawah kolom
        ├─ jam baru terisi orang lain ─▶ panel bentrok + 3 jam terdekat ─▶ kembali ke langkah 4
        └─ tersimpan ─▶ S3 Konfirmasi ─[Lihat status]─▶ S4
```

**S2 sebagai satu halaman bertahap** (bukan wizard multi-URL): bagian di bawah terbuka setelah bagian atas terisi, sehingga tombol kembali browser tidak menghapus isian. Di HP, ringkasan pesanan menempel di bawah (layanan · jam · Rp) dengan tombol "Pesan".

| Langkah | Perilaku | Status yang wajib ada |
|---|---|---|
| 1 Layanan | Daftar radio berisi nama, durasi, "mulai Rp…". Ukuran: 3 tombol segmen Kecil / Sedang / Besar (SUV) | Kosong: "Belum ada layanan aktif. Hubungi kami di WhatsApp." |
| 2 Tanggal | Strip 7 hari bergulir + "Pilih tanggal lain" (maks 30 hari). Hari tutup/libur dinonaktifkan dengan teks "Tutup" | Memuat: kerangka rel slot |
| 3 Jam | Rel slot. Jam yang membuat layanan lewat jam tutup **tidak ditampilkan**. Jam lewat hari ini tidak tampil | Semua penuh: "Tanggal ini sudah penuh. Jam kosong terdekat: Sel 8 Des 09.00." + tombol |
| 4 Data | Nama · Nomor WhatsApp (`inputmode="tel"`, awalan +62 tampil) · Plat (`autocapitalize`, contoh `D 1234 ABC`) · Persetujuan | Tombol "Pesan" aktif setelah persetujuan dicentang; teks di bawahnya menjelaskan kenapa nonaktif |
| Kirim | Tombol menjadi "Menyimpan…", tidak bisa ditekan dua kali | Gagal jaringan: "Pesanan belum terkirim. Periksa koneksi, lalu tekan Pesan lagi." Isian tetap |

**Panel bentrok (FR-03.2):**
> **Jam 10.00 baru saja diambil pelanggan lain.**
> Pilih salah satu jam kosong terdekat. Data Anda tetap tersimpan di formulir.
> [ 09.30 ] [ 11.00 ] [ 11.30 ]

**Teks persetujuan (NFR-07):**
> ☐ Saya setuju 317 Autowrap memakai nama, nomor WhatsApp, dan plat nomor saya untuk melayani pesanan ini.
> ☐ Kirimi saya pengingat perawatan lewat WhatsApp. *(opsional)*

### F2. Konfirmasi dan memantau (S3, S4, UC-04)

S3 hanya tampil setelah pesanan tersimpan (FR-01.6). Isi berurutan:
1. "Pesanan tersimpan" + kode booking besar (mono, latar lakban) + tombol "Salin kode".
2. Rel slot potongan: `Sen, 7 Des · 10.00-12.00 · Coating (Sedang)`.
3. Plat, harga, "Bayar di tempat" (R1-R3).
4. Tombol primer "Lihat status pesanan" → S4. Tombol sekunder "Simpan tautan ke WhatsApp saya" (wa.me ke nomor sendiri berisi tautan status).
5. Catatan: "Ingin ubah jadwal atau batal? Hubungi kasir di WhatsApp 08xx." (pelanggan tidak bisa mengubah sendiri, SRS 2.5).

S4 Status:
- Kepala: plat (mono), layanan, "Perkiraan selesai 12.00".
- Linimasa 5 tahap vertikal; tahap berjalan ditebalkan dengan teks "Sedang berlangsung"; tahap lewat menampilkan jam.
- Penanda Terlambat: "Pengerjaan melewati perkiraan. Kasir akan menghubungi Anda." (tanpa menyalahkan).
- Foto: dua kolom Sebelum / Sesudah; bila belum ada: "Foto akan muncul setelah teknisi mengunggahnya."
- Halaman diperbarui setiap 30 detik saat terbuka; teks "Diperbarui 10.42".
- Token tidak valid: "Tautan tidak ditemukan. Periksa kembali tautan dari WhatsApp, atau cek dengan kode booking di beranda."

### F3. Cek status dari beranda (FR-23.3)

S1 → kolom "Kode booking" + "4 digit terakhir nomor WhatsApp" → S4. Dua isian agar kode tidak bisa ditebak (lihat SDD catatan 3). Galat: "Kode atau nomor tidak cocok." (tidak menyebut mana yang salah). Dibatasi 5 percobaan per menit.

### F4. Login staf (S5, UC-17)

Email, kata sandi (tombol tampilkan), "Masuk". Sukses → halaman awal per peran. Galat: "Email atau kata sandi salah." Terlalu banyak percobaan: "Terlalu banyak percobaan. Coba lagi dalam 1 menit." Akun nonaktif mendapat pesan yang sama dengan kata sandi salah. Tidak ada "Daftar" atau "Lupa kata sandi" mandiri; teks kecil: "Lupa kata sandi? Minta Pemilik mengatur ulang."

E403: "Halaman ini khusus Pemilik." + tombol "Kembali ke Tugas saya" (sesuai peran).

### F5. Kasir: hari kerja (S6, UC-08, UC-09, UC-12)

**S6 Antrean hari ini** (laptop = tabel, HP = daftar baris ringkas):

```
┌ Antrean hari ini · Sen 7 Des ──────────── [+ Walk-in] [Kalender] ┐
│ Menunggu 4 · Dikerjakan 3 · QC 1 · Selesai 2 · Terlambat 1     │
├─────┬──────────────┬────┬─────────┬────────┬─────────────┬──────┤
│ Jam │ Plat · Layanan│Area│ Teknisi │Estimasi│ Tahap       │ Aksi │
│10.00│ D 1234 ABC   │ A2 │ Dedi    │ 12.00  │▲Terlambat   │[Maju]│
│     │ Coating      │    │         │        │ Dikerjakan  │ ⋯    │
```

- Urut menurut jam mulai. Baris Terlambat: garis kiri merah + label "Terlambat" (FR-06.2).
- Ringkasan per tahap dapat diklik sebagai filter.
- Tombol "Maju" menulis tahap berikutnya ("Tandai QC", "Tandai Selesai", "Tandai Diambil") agar jelas akibatnya.
- Menu ⋯ : Tugaskan teknisi · Ubah jam · Pindah area · Mundur tahap · Batalkan · Nota · Riwayat tahap.
- Teknisi belum ditugaskan: sel berisi tombol "Tugaskan" (bukan kosong).
- Setelah "Tandai Selesai": baris menampilkan tombol **"Kirim WhatsApp"** (R1-R2); setelah ditekan berubah menjadi "Terkirim 10.42 · Kirim ulang". Di R3 tombol diganti teks "WhatsApp terkirim otomatis 10.42" atau "Gagal kirim · Coba lagi".
- Peringatan foto: tahap Selesai pada pesanan tanpa foto sesudah menampilkan dialog: "Foto sesudah belum diunggah. Tetap tandai Selesai?" (UC-13).
- Polling 10 detik; "Diperbarui 10.42". Bila polling gagal 3 kali: bilah kuning "Koneksi terputus. Data mungkin tidak terbaru." Tidak memuat ulang saat dialog terbuka.
- Kosong: "Belum ada pesanan hari ini." + [Walk-in].

**S10 Walk-in** (target < 2 menit, NFR-01): 4 isian: Layanan · Ukuran · Plat · WhatsApp. Plat dan WhatsApp mencari pelanggan lama saat diketik ("Pelanggan lama: Budi, Avanza"). Jam otomatis = slot 30 menit berikutnya; ditampilkan dengan tautan "Ubah jam". Bila penuh: 3 jam kosong terdekat, sama seperti S2. Simpan → baris baru di S6 tersorot sekali.

**Dialog alasan wajib** (mundur tahap, batal):
- Judul menyebut akibat: "Kembalikan D 1234 ABC ke Dikerjakan?"
- Pilihan cepat: "QC tidak lolos", "Salah tekan", "Lainnya" + kolom teks. Untuk batal: "Tidak datang", "Dibatalkan pelanggan", "Lainnya".
- Tombol konfirmasi nonaktif sampai alasan terisi; galat: "Tulis alasan agar tercatat di riwayat."
- Mundur dari Selesai: catatan "Stok bahan untuk pesanan ini akan dikembalikan."

**Ubah jam / Pindah area**: memakai rel slot (S9) pada tanggal tersebut. Bentrok: "Area A3 sudah terisi 10.00-11.30. Pilih area atau jam lain." Hanya Menunggu yang bisa diubah jamnya.

### F6. Kasir: nota dan pembayaran (S12, UC-10)

1. S11 → "Buat nota". Rincian: kode, plat, layanan, ukuran, total.
2. Metode: Tunai · QRIS (mesin kasir) · Transfer · DP. Nominal terisi otomatis dengan sisa tagihan.
3. Simpan → "Sisa Rp0 · Lunas" atau "Sisa Rp150.000".
4. Bagikan: "Kirim nota ke WhatsApp" (tautan S20) · "Unduh PDF".
- Nominal melebihi sisa: "Nominal melebihi sisa tagihan Rp150.000."
- Nota sudah ada: tombol berubah menjadi "Lihat nota".

### F7. Kasir: pelanggan, garansi, pengingat (S13-S15, UC-11, UC-05)

- **S13**: satu kolom cari (plat atau WhatsApp). Hasil: nama, kendaraan, riwayat (tanggal, layanan, harga), garansi aktif. Tidak ada tombol "Tambah pelanggan" utama, karena pelanggan dibuat otomatis dari pesanan (FR-14.2); tersedia di menu sekunder.
- **S14**: daftar garansi: plat, layanan, berlaku sampai, label "Aktif" atau "Kedaluwarsa" (ikon + teks). "Catat keluhan" → isi keluhan → status Baru / Diproses / Selesai + catatan penanganan.
- **S15**: daftar "Siap kirim hari ini" dari ReminderJob. Setiap baris: pelanggan, layanan terakhir, tombol "Kirim WhatsApp" (draf terisi) dan "Lewati". Hanya pelanggan yang setuju pengingat.

### F8. Teknisi (S7, UC-12, UC-13)

```
┌ Halo, Dedi · 3 tugas hari ini ┐
│ ┌ D 1234 ABC ──────── A2 ┐   │
│ │ Coating · Sedang       │   │
│ │ 10.00-12.00            │   │
│ │ ● Dikerjakan           │   │
│ │ [Foto sebelum ✓]       │   │
│ │ [Foto sesudah]         │   │
│ │ [ Tandai QC          ] │   │  ← tombol 56 px, lebar penuh
│ └────────────────────────┘   │
```

- Hanya mobil yang ditugaskan; urut jam. Kartu yang sudah QC berpindah ke bawah dengan teks "Menunggu pemeriksaan kasir".
- Foto: membuka kamera (`capture="environment"`), kompres di server, progres unggah terlihat. Gagal: "Foto gagal diunggah. Coba lagi." dengan foto tetap di antrean unggah.
- "Tandai QC" tanpa foto sesudah: peringatan, tetap boleh lanjut.
- Tidak ada tombol Selesai, Diambil, atau mundur (FR-07.1).
- Kosong: "Belum ada tugas. Kasir akan menugaskan mobil kepada Anda."

### F9. Pemilik (S8, S16-S19, UC-14-16)

**S8 Laporan:**
1. Tab Harian / Bulanan + pemilih tanggal/bulan.
2. Tiga angka: Pendapatan (nota lunas, batal dikecualikan), Jumlah mobil (Selesai + Diambil), Layanan terlaris. Setiap angka menyebut periodenya ("7 Des 2026").
3. Grafik batang pendapatan per hari (bulanan) dengan label langsung; tabel rincian di bawahnya sebagai alternatif grafik.
4. Panel "Stok menipis" bila ada.
5. Tombol "Unduh Excel" dan "Unduh CSV".
- Kosong: "Belum ada transaksi pada periode ini." Tidak ada angka nol palsu dengan persentase naik/turun.

**S16 Stok**: tabel bahan (nama, saldo + satuan, batas minimum, status). "Catat stok masuk" (bahan, jumlah). Bahan di bawah minimum: ikon + "Menipis". Takaran per layanan diatur di S17.

**S17 Layanan dan harga**: daftar layanan; edit: nama, durasi (menit, kelipatan 30 disarankan), harga Kecil/Sedang/Besar, lama garansi (hari), interval pengingat (hari), takaran bahan, aktif/nonaktif. Catatan tetap: "Perubahan hanya berlaku untuk pesanan baru."

**S18 Pengguna**: daftar staf (nama, email, peran, status). Buat akun: nama, email, peran, kata sandi awal. Nonaktifkan: dialog "Nonaktifkan akun Dedi? Dedi tidak bisa masuk lagi sampai diaktifkan." Pemilik tidak bisa menonaktifkan akunnya sendiri.

**S19 Pengaturan**: jam buka/tutup, hari tutup mingguan, tanggal libur, jumlah dan nama area kerja, alamat dan tautan peta, nomor WhatsApp usaha.

### F10. R4: QRIS dan langganan (S21, S22)

- S21: jumlah besar, kode QR, batas waktu, status "Menunggu pembayaran" yang diperbarui otomatis; sukses → "Pembayaran diterima Rp350.000" + tautan nota. Kedaluwarsa: "Kode QR kedaluwarsa. Buat kode baru."
- S22: daftar paket (nama, kuota, masa berlaku, harga). Di S11/S12 kasir melihat "Paket: sisa 3 kunjungan, berlaku sampai 10 Jan" dan tombol "Pakai 1 kunjungan". Habis atau kedaluwarsa: tombol nonaktif dengan alasan tertulis.

---

## 5. Matriks state per layar

| Layar | Memuat | Kosong | Galat | Tanpa izin | Sukses |
|---|---|---|---|---|---|
| S2 | Kerangka rel slot | Tanggal penuh + jam terdekat | Galat per kolom, isian tetap | - | Pindah ke S3 |
| S4 | Kerangka linimasa | Foto belum ada | Token tidak ditemukan | - | - |
| S6 | Kerangka 5 baris | Belum ada pesanan | Bilah koneksi terputus | Teknisi → E403 | Baris tersorot |
| S7 | Kerangka kartu | Belum ada tugas | Unggah foto gagal | Mobil orang lain → pesan | Label tahap berubah |
| S8 | Kerangka angka | Tidak ada transaksi | Gagal memuat + coba lagi | Non-pemilik → E403 | Unduhan mulai |
| S12 | - | - | Nominal melebihi sisa | - | Lunas / sisa |

Tombol nonaktif selalu disertai alasan yang terlihat (bukan hanya tooltip).

---

## 6. Responsif

| Lebar | Publik | Kasir S6 | Pemilik S8 |
|---|---|---|---|
| 360-767 | Satu kolom; ringkasan menempel di bawah | Daftar baris 2 tingkat (plat+tahap / jam·area·teknisi), aksi di menu ⋯ | Angka bertumpuk, grafik lebar penuh dengan gulir internal |
| 768-1023 | Satu kolom, lebar maks 640 px | Tabel tanpa kolom Teknisi (pindah ke baris kedua) | Dua kolom angka |
| ≥ 1024 | S2 dua kolom: formulir + ringkasan menempel | Tabel penuh + sidebar | Tiga angka sebaris |

S9 Kalender di HP: satu area per layar dengan tab A1-A6, bukan tabel 6 kolom yang digulir ke samping. Tidak ada gulir horizontal halaman pada 360 px (NFR-02).

---

## 7. Aksesibilitas (WCAG 2.2 AA)

- Semua kontrol adalah `<button>`, `<a>`, `<input>`, `<label>` asli. Rel slot = grup radio (`role="radiogroup"`), slot Penuh `disabled` dengan teks "Penuh" terbaca.
- Fokus terlihat (cincin `action-primary` 2 px + offset).
- Status tahap dan Terlambat: ikon + teks, tidak pernah warna saja.
- Galat formulir: `aria-describedby` ke pesan galat; fokus pindah ke isian galat pertama.
- Pembaruan polling diumumkan lewat `aria-live="polite"` hanya untuk perubahan tahap, bukan setiap 10 detik.
- Dialog: `<dialog>` dengan fokus terperangkap dan Esc untuk menutup.
- Grafik S8 disertai tabel data.
- Target sentuh ≥ 44 px (teknisi 56 px).

---

## 8. Panduan teks (microcopy)

| Situasi | Tulis | Hindari |
|---|---|---|
| Tombol beranda | "Booking sekarang" | "Mulai perjalanan perawatan mobil Anda" |
| Jam penuh | "Penuh" | "Tidak tersedia :(" |
| Konfirmasi | "Pesanan tersimpan" | "Yay! Booking berhasil!" |
| Galat WhatsApp | "Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890." | "Input tidak valid" |
| Galat plat | "Isi plat nomor, contoh D 1234 ABC." | "Field wajib diisi" |
| Beranda kosong layanan | "Daftar layanan sedang diperbarui. Hubungi kami di WhatsApp." | Kartu layanan contoh/palsu |
| Pesan WhatsApp selesai | "Halo Budi, mobil D 1234 ABC sudah selesai dan siap diambil. Lihat foto hasil: {tautan} - 317 Autowrap" | Pesan panjang penuh emoji |
| Pengingat | "Halo Budi, sudah 3 bulan sejak Coating terakhir untuk D 1234 ABC. Pesan jadwal perawatan: {tautan}" | |

Beranda tidak memuat klaim yang tidak bisa dibuktikan ("terbaik di Cimahi", "terpercaya"). Gunakan fakta yang Pemilik isi: layanan, durasi, harga mulai, jam buka, alamat.

---

## 9. Pengecekan sebelum rilis (delivery gate ringkas)

| Gate | Cara cek |
|---|---|
| Arah desain dipakai konsisten (token, huruf, radius) | Tinjau S2, S6, S7 berdampingan |
| Rel slot tampil dengan arsir yang sama di S2, S6, S9 | Visual |
| Semua state di bagian 5 dibangun | Daftar periksa QA |
| 360 px tanpa gulir horizontal | Chrome DevTools + HP nyata |
| Keyboard saja: pesan dari S1 sampai S3 | Manual |
| Kontras token lulus | `scripts/palette.py` (sudah PASS) + cek warna status |
| Status tidak bergantung warna | Uji tampilan grayscale |
| Walk-in < 2 menit oleh staf mitra | Uji dengan kasir 317 Autowrap saat UAT |
| Beranda dan cek jam < 3 detik di 4G | Lighthouse throttling "Slow 4G" |
| Tidak ada teks hype, angka palsu, atau foto stok | Tinjau teks |

Status akhir per rilis diisi: `SHIP`, `SHIP AS PROTOTYPE`, atau `DO NOT SHIP`.
