<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_slots', function (Blueprint $table) {
            $table->id();
            // Komposisi: slot ikut terhapus bersama pesanan (SDD 4.5 butir 5).
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('work_area_id')->constrained('work_areas');
            $table->dateTime('slot_start');
            $table->timestamps();

            // Penegak kapasitas: satu area, satu slot, satu pesanan (NFR-05).
            $table->unique(['work_area_id', 'slot_start']);
            $table->index('slot_start');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_slots');
    }
};
