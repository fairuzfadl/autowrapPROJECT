<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_materials', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materials');
            $table->decimal('qty_per_service', 12, 2);
            $table->timestamps();

            $table->primary(['service_id', 'material_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_materials');
    }
};
