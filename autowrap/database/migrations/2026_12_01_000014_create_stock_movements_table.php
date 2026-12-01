<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            // Catatan MySQL: kolom dasar generated column (booking_id, material_id) tidak boleh
            // punya FK dengan CASCADE/SET NULL, jadi FK di bawah sengaja memakai default (RESTRICT).
            $table->foreignId('material_id')->constrained('materials');
            $table->enum('type', ['masuk', 'keluar', 'kembali']);
            $table->decimal('qty', 12, 2);
            $table->foreignId('booking_id')->nullable()->constrained('bookings');
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamp('created_at')->nullable(); // hanya created_at (SDD 4.4)

            // Keputusan S0 #1: tanpa UQ tiga kolom. Baris `keluar` yang dibatalkan (restoreStock)
            // diberi reversed_at; hanya satu baris `keluar` aktif per (pesanan, bahan).
            $table->dateTime('reversed_at')->nullable();
            $table->string('active_out_key', 50)
                ->nullable()
                ->storedAs(
                    "CASE WHEN `type` = 'keluar' AND `reversed_at` IS NULL AND `booking_id` IS NOT NULL "
                    ."THEN CONCAT(`booking_id`, '-', `material_id`) ELSE NULL END"
                )
                ->unique();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
