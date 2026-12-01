<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings');
            $table->string('invoice_number', 30)->unique();
            $table->decimal('total', 12, 2);
            $table->foreignId('issued_by')->constrained('users');
            $table->dateTime('issued_at');
            $table->string('pdf_path', 255)->nullable();
            // Keputusan S0 #7: tautan nota publik GET /nota/{token}.
            $table->char('public_token', 32)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
