<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('booking_id')->nullable()->constrained('bookings');
            $table->enum('type', ['selesai', 'pengingat']);
            $table->enum('channel', ['tautan', 'api']);
            $table->string('status', 30); // mis. terkirim, gagal; nilai bebas, tidak ada enum di SDD 4.3
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
    }
};
