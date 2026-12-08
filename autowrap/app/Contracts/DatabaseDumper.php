<?php

namespace App\Contracts;

use App\Exceptions\BackupFailed;

/**
 * Pembuat dan pemulih dump basis data (T-411). BackupService hanya bergantung pada antarmuka ini sehingga
 * seluruh jalur cadangan (mampat, enkripsi, penyimpanan, retensi, verifikasi) dapat diuji dengan dumper palsu,
 * sedangkan MysqldumpDumper memakai mysqldump/mysql sungguhan di produksi.
 *
 * Berbasis BERKAS (bukan aliran) karena mysqldump di Windows harus menulis lewat --result-file agar baris baru
 * tidak berubah menjadi CRLF, dan agar dump besar tidak lewat memori PHP.
 */
interface DatabaseDumper
{
    /**
     * Nama basis data aktif aplikasi (yang dicadangkan, dan yang ditimpa bila dipulihkan tanpa nama lain).
     */
    public function database(): string;

    /**
     * Tulis dump SQL teks biasa (konsisten, satu transaksi) ke $file. Harus menyertakan baris penutup
     * "-- Dump completed on ..." milik mysqldump karena BackupService memakainya sebagai bukti dump utuh.
     *
     * @throws BackupFailed
     */
    public function dump(string $file): void;

    /**
     * Muat dump SQL dari $file ke basis data $database. Dengan $create = true basis data dibuat bila belum ada.
     * Tabel bernama sama ditimpa (dump memuat DROP TABLE IF EXISTS).
     *
     * @throws BackupFailed
     */
    public function restore(string $file, string $database, bool $create = false): void;
}
