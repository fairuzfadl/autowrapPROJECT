<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->char('booking_code', 14)->unique(); // BK-yymmdd-XXXX
            $table->char('tracking_token', 32)->unique();
            $table->foreignId('customer_id')->constrained('customers');
            $table->foreignId('vehicle_id')->constrained('vehicles');
            $table->foreignId('service_id')->constrained('services');
            $table->foreignId('work_area_id')->constrained('work_areas');
            $table->foreignId('technician_id')->nullable()->constrained('users');
            $table->enum('car_size', ['kecil', 'sedang', 'besar']);
            $table->enum('source', ['online', 'walkin']);
            $table->decimal('price', 12, 2); // salinan harga saat pesan
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->enum('stage', ['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'batal'])
                ->default('menunggu');
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index('start_at');
            $table->index('stage');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
