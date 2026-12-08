<?php

namespace App\Exceptions;

/**
 * Perubahan master data ditolak karena aturan bisnis (FR-11, FR-18, FR-22.3, SRS 2.6): mis. menonaktifkan akun
 * sendiri, menonaktifkan Pemilik aktif terakhir, mematikan area kerja yang masih dipakai pesanan mendatang,
 * mengubah jam buka sampai pesanan mendatang berada di luar jam, atau menghapus bahan yang sudah punya riwayat.
 *
 * Turunan BookingRuleViolation (409, pesan Indonesia siap tampil), sehingga controller yang sudah menangkap
 * BookingRuleViolation (RespondsToDomainFailures::guarded) otomatis menampilkannya sebagai pesan galat di
 * halaman asal, bukan 500. Pesannya selalu menyebut apa yang harus dilakukan Pemilik lebih dulu.
 *
 * Isian yang tidak valid (kosong, terlalu panjang, format salah) BUKAN ini, melainkan ValidationException
 * dengan kunci galat = nama isian.
 */
class MasterDataRuleViolation extends BookingRuleViolation {}
