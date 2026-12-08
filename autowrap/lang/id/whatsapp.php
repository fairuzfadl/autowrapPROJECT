<?php

/*
|--------------------------------------------------------------------------
| Templat pesan WhatsApp (FR-09, FR-16, 04-UIUX-FLOW bagian 8)
|--------------------------------------------------------------------------
|
| Dirender NotificationService. Teks singkat, tanpa emoji dan tanpa klaim yang tidak bisa dibuktikan.
|
| Isian umum: :name (nama depan pelanggan), :business (nama usaha), :plate (plat nomor), :link (tautan).
| selesai   : :link = tautan status /status/{token} (foto hasil ada di sana)
| pengingat : :service = nama layanan terakhir, :interval = waktu sejak layanan ("3 bulan"),
|             :link = halaman pemesanan
| nota      : :number = nomor nota, :link = tautan nota publik /nota/{token}
|
*/

return [
    'selesai' => 'Halo :name, mobil :plate sudah selesai dan siap diambil. Lihat foto hasil: :link - :business',
    'pengingat' => 'Halo :name, sudah :interval sejak :service terakhir untuk :plate. Pesan jadwal perawatan: :link - :business',
    'nota' => 'Halo :name, berikut nota :number untuk :plate: :link - :business',
];
