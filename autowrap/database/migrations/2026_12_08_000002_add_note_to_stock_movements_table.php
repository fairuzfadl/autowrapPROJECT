<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan pada jejak stok (T-402, FR-18.1): stok masuk dicatat dengan keterangan bebas ("Beli di toko X",
 * "Stok awal") dan pelaku (`created_by`, sudah ada). Kolom opsional; baris `keluar` dan `kembali` dari pesanan
 * tidak memerlukannya.
 *
 * Aman terhadap kolom tergenerasi `active_out_key`: ia hanya bergantung pada type, reversed_at, booking_id, material_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('note', 255)->nullable()->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
