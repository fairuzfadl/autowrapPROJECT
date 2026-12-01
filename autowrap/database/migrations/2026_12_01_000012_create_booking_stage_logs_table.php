<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_stage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings');
            $table->enum('from_stage', ['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'batal'])->nullable();
            $table->enum('to_stage', ['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'batal']);
            // Nullable: pesanan online dibuat pelanggan tanpa akun, jadi tidak ada pengguna pelaku.
            $table->foreignId('changed_by')->nullable()->constrained('users');
            $table->string('reason', 255)->nullable();
            $table->timestamp('changed_at')->useCurrent(); // tabel ini tidak memakai created_at/updated_at
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_stage_logs');
    }
};
