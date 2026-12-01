<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->enum('car_size', ['kecil', 'sedang', 'besar']);
            $table->decimal('price', 12, 2);
            $table->timestamps();

            $table->unique(['service_id', 'car_size']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_prices');
    }
};
