<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('whatsapp', 20)->unique(); // format 62..., ternormalisasi
            $table->boolean('consent_data')->default(false);
            $table->boolean('consent_reminder')->default(false);
            // Diisi saat anonimisasi (NFR-07). Sengaja bukan SoftDeletes: baris anonim tetap
            // ikut agregat laporan dan relasi pesanan.
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
