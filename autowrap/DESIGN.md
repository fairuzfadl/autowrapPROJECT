# Product Design Direction

Status: proposed
Owner: Pemilik 317 Autowrap (konfirmasi), UI/UX Designer (Noval); usulan tim Kelompok 20
Last updated: 2026-12-08 (sprint S3: nota, garansi, pengingat, pelanggan, cek status)
Sources inspected: docs/04-UIUX-FLOW.md (bagian 1-3, 5-9, arah desain bagian 2 adalah sumber tunggal), SRS v1.0, SDD v1.1; package.json (Tailwind CSS v3.4, Vite 6, Laravel Vite plugin); scripts/palette.py report. Tidak ada logo atau warna merek dari mitra pada saat ini.

Dokumen ini merangkum 04-UIUX-FLOW.md bagian 2 untuk dipakai langsung oleh kode. Bila keduanya berbeda, 04-UIUX-FLOW.md yang berlaku sampai dokumen ini dikonfirmasi.

## 1. Product context

Product: Sistem pemesanan dan operasional salon/detailing mobil "317 Autowrap" berbasis kapasitas area kerja.
Audience: Pelanggan (tanpa akun, di HP), Kasir (meja depan, awam teknologi), Teknisi (bengkel, sarung tangan, HP), Pemilik (laporan dan pengaturan).
Primary tasks: Pelanggan memesan jam; kasir memantau antrean 15-30 mobil dan memajukan tahap; teknisi menandai pekerjaan dan mengunggah foto.
Environment: Pelanggan di rumah atau jalan dengan 4G; kasir di meja terang, laptop atau tablet; teknisi di bengkel dengan cahaya tidak rata.
Device priority: Mobile-first, lebar minimum 360 px. Kasir juga di laptop >= 1024 px.
Archetype: Publik APPLICATION (+ MARKETING untuk beranda); Kasir OPERATIONS (+ APPLICATION); Teknisi APPLICATION; Pemilik DASHBOARD (+ APPLICATION).

## 2. Design dials

| Permukaan | VARIANCE | MOTION | DENSITY | CHARACTER |
|---|---:|---:|---:|---:|
| Publik | 3 | 2 | 3 | 6 |
| Kasir | 2 | 1 | 7 | 4 |
| Teknisi | 1 | 1 | 2 | 4 |
| Pemilik | 2 | 1 | 6 | 4 |

VARIANCE: rendah di semua permukaan | alur pemesanan dan antrean harus dapat diprediksi; anatomi yang sama di setiap layar adalah fitur.
MOTION: 1-2 | hanya umpan balik status (slot terpilih, tahap berubah, sheet masuk). Polling tidak boleh membuat baris melompat.
DENSITY: 2 (teknisi) sampai 7 (kasir) | kasir melihat banyak mobil sekaligus; teknisi butuh target sentuh besar; pelanggan satu langkah per layar.
CHARACTER: 6 publik, 4 staf | publik harus terasa milik 317 Autowrap, bukan template booking; staf mengutamakan konsistensi.

## 3. Design intent

Direction: "Kartu kerja bengkel" (arah A di 04-UIUX-FLOW 2.1). Setiap pesanan adalah kartu kerja seperti yang ditempel di dasbor mobil di bengkel: plat besar, layanan, jam, area, cap tahap. Arah B "Kilap wrap" (gelap, neon) ditolak karena generik dan kontras status buruk; arah C "Sistem polos" menjadi cadangan bila waktu habis.
Domain material: kartu kerja bengkel, plat nomor, lakban masking (kuning), cat dinding petrol dan lap mikrofiber.

The interface should feel:
- Pasti: jam dan harga tidak berubah-ubah.
- Cekatan, seperti meja kasir yang rapi.
- Jujur soal kapasitas ("Penuh" ditulis jelas).

The interface should NOT feel:
- Promosi berlebihan ("solusi terbaik").
- Dasbor SaaS generik.
- Otomotif mewah gelap dengan neon.

## 4. Signature element

Signature: Rel slot, deretan blok 30 menit per area kerja yang memperlihatkan model kapasitas sistem apa adanya.
Layer: data
Why it belongs to this product: SDD 4.1 memodelkan kapasitas sebagai slot 30 menit per area; rel slot adalah model itu, bukan dekorasi.
Sustained in: S2 (kisi jam), S3 (potongan rel), S4 (rel waktu dengan penanda "sekarang"), S6 (mini-rel per baris), S9 (rel penuh per area A1-A6).
Aturan: arsir untuk "Penuh/terisi" selalu sama (utilitas `.hatch-full`); warna tidak pernah satu-satunya pembeda. Komponen rel slot belum dibangun di T-009; hanya token dan arsirnya.

## 5. Palette

Derivation: hijau-petrol dari warna cat dinding bengkel dan lap mikrofiber; kuning dari lakban masking. Netral dingin bernuansa petrol. Dihasilkan dengan `scripts/palette.py --primary "#14535c" --accent "#e0a526" --neutral-tint primary`.

Primary: petrol `#295e66` (primary-700), skala 50-950 di tailwind.config.js | tombol utama, tautan, fokus. Label putih 7,27:1.
Neutral: `#f4fcfd` latar, `#ffffff` panel, `#e0e8e9` garis, `#14191a` teks, `#4f5556` teks sekunder, `#9ca3a4` hanya teks nonaktif | permukaan, teks, pembatas.
Tambahan: `border-control` `#6e7475` | batas input dan kontrol (4,7:1); `border` `#e0e8e9` hanya pembatas dekoratif. Token ini ditambahkan karena batas input wajib 3:1 (WCAG 1.4.11).
Accent: lakban `#e0b975` dengan teks `#3f2b00` (7,3:1) | hanya kode booking dan slot terpilih.
Semantic colors: bahaya/terlambat `#b91c1c`, sukses/selesai `#15803d`, peringatan `#92400e` pada `#fef3c7`, info petrol | hanya status, selalu dengan ikon dan teks.

Warna tahap (teks dan ikon pada latar tint; kontras diperiksa):

| Tahap | Warna | Latar | Ikon |
|---|---|---|---|
| Menunggu | `#4f5556` | `#eef5f6` | jam |
| Dikerjakan | `#1d4ed8` | `#eff6ff` | kunci pas |
| Pemeriksaan akhir (QC) | `#6d28d9` | `#f5f3ff` | kaca pembesar |
| Selesai | `#15803d` | `#f0fdf4` | centang |
| Diambil | netral `#4f5556`, garis luar | transparan | mobil |
| Batal | netral, dicoret | transparan | silang |
| Terlambat (penanda terpisah) | `#b91c1c` | `#fef2f2` | segitiga |

Data colors: belum ada grafik di T-008/T-009 (S8 nanti; wajib disertai tabel data).
Theme behavior: terang saja; bengkel terang dan layar kasir di siang hari, tema gelap menambah biaya uji tanpa kebutuhan SRS. `color-scheme: light`.
Contrast verified: semua pasangan teks >= 4,5:1 dan non-teks >= 3:1 (stage, alert, tombol, fokus, batas input). Lihat laporan T-008 untuk rasio.

## 6. Typography

Display: Plus Jakarta Sans 700 | dirancang di Indonesia, angka jelas.
Body: Plus Jakarta Sans 400/600 | UI dan isi.
Mono: JetBrains Mono 500 | plat nomor, kode booking, jam di tabel; tidak tertukar 0/O.
Hierarchy: rasio 1,2 dari 16 px: 12,8 / 16 / 19,2 / 23 / 27,7 / 33 / 40 px (`text-xs` sampai `text-4xl`). Tabel kasir 14 px (`text-table`). Kode booking 27,7 px mono (`text-2xl`). Input tidak pernah < 16 px.
Measure: 60-72ch untuk teks panjang (`max-w-prose`).
Numerals: tabular figures (`tnum` atau `tabular-nums`) untuk harga, jam, hitungan, angka laporan.
Loading: self-hosted lewat @fontsource (subset Latin; 400/600/700 dan JetBrains 500), `font-display: swap`, cadangan `system-ui, sans-serif`.

## 7. Layout principles

App shell: publik = header sederhana + satu kolom; staf = sidebar >= 1024 px, bar bawah < 1024 px (maks 4 item termasuk "Lainnya"), teknisi tanpa bar.
Grid: intrinsik; Tailwind spacing default.
Content widths: publik 640 px (tablet), 1024 px dua kolom untuk S2; staf mengisi sisa lebar.
Density strategy: kasir tabel padat 14 px; teknisi target 56 px; pelanggan satu langkah per layar.
Navigation: sesuai 04-UIUX-FLOW 3 "Navigasi staf"; `aria-current="page"` pada item aktif; badge angka pada Stok bila ada bahan di bawah minimum.
Navigation S3: Kasir = Antrean, Kalender, Pelanggan di bar utama; Garansi, Pengingat, Stok menipis di "Lainnya". Pemilik = Pelanggan di "Lainnya" (hanya Pemilik boleh menghapus data pribadi, dan aksinya ada di profil pelanggan); Pemilik dan Teknisi tidak punya Garansi atau Pengingat. Badge angka: Stok merah (butuh perhatian), Pengingat warna aksi (hitungan tugas hari ini, bukan alarm); "Lainnya" menjumlahkan isinya dan merah bila ada yang merah. Hanya Kasir yang menghitung pengingat (satu query COUNT per halaman).
Tanpa skrip (S3): "Lainnya" dan menu akun adalah menu Alpine, jadi keduanya `data-js-only`. `<nav aria-label="Menu lainnya" class="nojs-menu">` di bawah bilah atas memuat tujuan "Lainnya" (dengan badge dan `aria-current`) dan "Keluar" sebagai tautan dan formulir biasa; app.css menampilkannya hanya pada `@media (scripting: none) and (max-width: 1023.98px)` (bilah samping sudah memuat semuanya di atas itu). Browser yang belum mengenal fitur media `scripting` (sebelum Chrome 120, Firefox 113, Safari 17) tetap memakai menu Alpine seperti sebelumnya.
Halaman token publik (S4 status, S20 nota): satu kolom, `noindex`, header privasi (`Cache-Control: no-store`, `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex`) pada halaman, PDF, dan 404. Token tidak dikenal, salah bentuk, atau huruf besar-kecil terbalik dijawab satu 404 ramah yang sama.
Privasi S20 (keputusan): nota publik hanya memuat yang juga tertulis di PDF: nama pelanggan, plat, rincian, pembayaran. Tanpa nomor WhatsApp, nama staf pencatat, id internal, atau token pelacakan; `ReceiptPresenter::forPublic` tidak pernah membentuk kolom itu, jadi tidak ada yang "disembunyikan" di tampilan. Angka halaman dan PDF dari sumber yang sama.
S1 Beranda (mockup SDD Gambar 5.1): `<x-layouts.public :bare="true">` dengan pita selebar layar (atas, Layanan Kami, Cara Memesan, Cek Status + Jam Buka dan Lokasi), kontainer 1024 px. Navigasi header (slot `nav`) hanya di beranda dan hanya >= 1024 px; di HP tautan "Cek status pesanan" ada di bagian atas. Pengganti "Foto banner" mockup: potongan rel slot berisi jam mulai yang belum lewat untuk layanan terpendek pada hari buka terdekat (data sama dengan S2), karena belum ada foto hasil kerja dan foto stok dilarang (bagian 12). Bila foto hasil kerja tersedia, foto boleh menggantikan atau mendampinginya. Tanda nama `.brand-mark` (kotak petrol dengan selembar lakban) bukan logo resmi; ganti dengan logo mitra bila ada.
Penyelarasan mockup SDD 5.2-5.7: header publik memuat Beranda, Booking, Cek Status (`current`, garis lakban di bawah item aktif, mulai sm); S5 login dua panel (panel petrol-900 + formulir), tanpa header; S2 layanan dan ukuran berupa tombol pilihan, tanggal dan jam mulai berdampingan, persetujuan di kolom kanan di atas "Pesan sekarang"; S3 pita berhasil + kode besar + rincian; S4 deret tahap mendatar mulai md (vertikal di HP); S6 ringkasan tahap berupa kartu angka, kepala tabel petrol-900, tombol "Mundur" per baris membuka dialog alasan yang sama dengan menu; S7 kartu kerja tiga kolom mulai xl dengan catatan kaki foto dan tahap Selesai.
Responsive collapse: 360-767 satu kolom, 768-1023 satu kolom maks 640 px (publik), >= 1024 sidebar. Lebar minimum 360 px tanpa gulir horizontal.

## 8. Component language

Radius: input dan tombol 6 px (`rounded-control`), kartu 8 px (`rounded-card`), pill hanya untuk label tahap (`rounded-pill`).
Borders: garis 1 px menggantikan bayangan; batas input memakai `border-control`.
Shadows: tidak ada, kecuali dialog dan bottom sheet (`shadow-float`).
Cards: hanya untuk objek yang memang kartu (kartu kerja teknisi, kartu layanan). Antrean kasir memakai tabel.
Inputs: label di atas, bantuan di bawah label, galat di bawah isian dengan ikon + teks, isian lain tidak dihapus; tinggi 44 px (56 px teknisi).
Tables: semantik `<table>`; teks 14 px; gulir internal berlabel di layar sempit.
Buttons: satu primer per layar; destruktif = merah garis luar + dialog konfirmasi; 44 px (56 px teknisi).
Menus: tombol dengan `aria-expanded`; Esc menutup dan mengembalikan fokus.
Modals: `<dialog>` native hanya untuk alasan wajib dan konfirmasi destruktif; formulir walk-in = bottom sheet di HP, panel samping >= 1024 px.
Component library: custom (Blade anonymous components + Tailwind v3); token memakai CSS custom properties.
Effect components: none.
Label status (S3): `<x-status-label tone icon>` untuk status selain tahap (Aktif/Kedaluwarsa, status keluhan, "Terlambat N hari"); `<x-invoice-status>` membungkusnya untuk Lunas/Dibayar sebagian/Belum dibayar. Ikon + teks, `rounded-control` (pil tetap hanya untuk tahap), nada netral/sukses/peringatan/bahaya/info memakai pasangan warna `<x-alert>`.
Textarea (S3): `<x-textarea>` setara `<x-input>`; prop `restore="false"` (juga di `<x-select>`) untuk halaman dengan banyak formulir bernama sama (S14): galat dan isian lama hanya jatuh di formulir yang dikirim (`_form`), baris yang dikirim terbuka (`_garansi`), pencarian dan filter ikut kembali (`q`, `saring`).
Daftar dengan tindakan per baris (S14): `<details>` per baris ("Catat keluhan" atau "Keluhan (n)"), jalan tanpa JS; pesan hasil tampil di dalam barisnya, bukan di atas halaman. Jangkar `#garansi-{id}` memakai `scroll-mt-12 lg:scroll-mt-0` agar baris tidak tertutup bilah atas di HP. Filter berupa tombol `aria-pressed` dalam formulir GET.
Kirim WhatsApp: pada baris Selesai (S6) adalah formulir POST yang dibuka di tab baru (server mencatat Terkirim lalu mengalihkan ke wa.me; tanpa `loadingText`, karena itu menjeda polling papan). Di S15 tautan wa.me dan "Tandai terkirim" dua langkah terpisah: Kasir yang mengirim, jadi tanda terkirim baru dipasang saat ditekan. Nama tombol menyebut tab baru dan tujuannya untuk pembaca layar.
Konfirmasi destruktif (S13 "Hapus data pribadi", hanya Pemilik): `<dialog role="alertdialog">` menyebut akibatnya satu per satu dan "Tindakan ini tidak dapat dibatalkan."; pemicu dan tombol konfirmasi sama-sama merah garis luar, "Batal" di sisi lain. Tanpa JS dialog tampil sebagai bagian halaman (`data-nojs-show`).
Ikon tambahan: download, send, file-text, contact (set dan gaya garis yang sama). `<x-booking-code :copy="false">` untuk halaman yang tidak boleh menyalin kode; tombol salin dan pesan statusnya `data-js-only`, kodenya sendiri tetap tampil tanpa JS.
Fokus ke galat: `forms.js` memfokuskan `[aria-invalid="true"]` pertama saat `DOMContentLoaded` dan sekali lagi setelah `load`, hanya bila belum ada elemen yang berfokus. Setelah pengalihan ke jangkar (`#cek-status`, `#garansi-{id}`), browser melepas fokus elemen yang tidak bisa difokus tepat setelah `DOMContentLoaded`, jadi pemasangan pertama saja tidak cukup.
Istilah baku (CP-10): Nota (bukan faktur), Keluhan (bukan klaim; hanya teks nota untuk pelanggan, yang sama dengan PDF, menyebut "klaim garansi"), Pengingat, Garansi, Pelanggan, Hapus data pribadi, Tandai terkirim, Lewati, Cek status. Satu kata untuk satu aksi.

## 9. Motion

Purpose: umpan balik status saja.
Timing: pilih slot 120 ms; tahap berubah berkedip latar sekali 600 ms; bottom sheet masuk 200 ms.
Allowed animation: ketiganya di atas; spinner tombol saat menyimpan.
Ambient animation: none.
Reduced-motion behavior: `--dur-*` menjadi 0 ms, semua menjadi perubahan instan.
Implementation tier: CSS saja.
Animation library: none.

## 10. Data visualization

Belum dibangun (S8). Aturan dari 04-UIUX-FLOW 7: grafik disertai tabel data; angka menyebut periodenya; tanpa angka nol palsu atau persentase naik/turun.

## 11. Required states

Loading: kerangka yang ukurannya sama dengan isi (`<x-skeleton>`), statis.
Empty: `<x-empty-state>` dengan kalimat tindakan ("Belum ada pesanan hari ini." + Walk-in).
Error: teks galat di bawah kolom, isian tetap; kegagalan jaringan menyebut cara memulihkan.
Partial data: bilah peringatan "Koneksi terputus. Data mungkin tidak terbaru."
Offline: sama dengan partial data untuk S6; S2 menyimpan isian.
Permission denied: halaman E403 dengan tombol kembali sesuai peran.
Success: `<x-alert variant="success">` atau label tahap berubah.
Disabled: tombol nonaktif selalu disertai alasan tertulis di dekatnya, bukan hanya tooltip.
Pembatasan (E429): halaman "Terlalu banyak percobaan" menyebut jeda dari `Retry-After` (detik) dan tombol kembali ke cek status; isian yang sudah diketik tidak dibuka lagi. Cek status dibatasi 5 percobaan per menit per IP, termasuk percobaan yang benar.
Cek status gagal (T-311): satu kalimat untuk semua sebab ("Kode atau nomor tidak cocok."), kedua isian ditandai tidak valid dan merujuk ke satu pesan, isian tetap terisi, alamat tujuan tidak memuat kode atau digit; isian kosong dijawab terpisah karena tidak membuka data apa pun.
Pembayaran dan nota (S12): melebihi sisa = galat di bawah kolom jumlah dengan isian tetap; Lunas menyembunyikan formulir; Batal memblokir pembayaran dengan alasan tertulis; menerbitkan nota dua kali tidak menggandakan.
Daftar kosong S3: Pelanggan ("Belum ada pelanggan" dan "Tidak ada pelanggan yang cocok" dengan jalan keluar), Garansi ("Belum ada garansi"), Pengingat ("Tidak ada pengingat yang siap dikirim"). Daftar dibatasi (25 pelanggan, 100 garansi) dengan keterangan "Menampilkan N ... Persempit pencarian".

## 12. Explicit project bans

- Tidak ada testimoni, rating bintang, atau angka "1000+ pelanggan puas" yang tidak berasal dari data nyata mitra.
- Tidak ada carousel otomatis di beranda.
- Tidak ada teks gradien, latar blob, atau kaca buram.
- Tidak ada emoji di UI.
- Tidak ada status yang hanya dibedakan warna.
- Tidak ada foto stok mobil mewah; pakai foto hasil kerja 317 Autowrap atau tanpa foto.
- Tidak ada tema gelap (lihat bagian 5).

## 13. Allowed exceptions

Tidak ada waiver yang dicatat.
