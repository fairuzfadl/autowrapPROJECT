<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings');
            $table->enum('type', ['sebelum', 'sesudah']);
            $table->string('file_path', 255);
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamp('created_at')->nullable(); // hanya created_at (SDD 4.4)
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_photos');
    }
};
