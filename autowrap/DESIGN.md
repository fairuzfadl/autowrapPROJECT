# Product Design Direction

Status: proposed
Owner: Pemilik 317 Autowrap (konfirmasi), UI/UX Designer (Noval); usulan tim Kelompok 20
Last updated: 2026-12-01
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
