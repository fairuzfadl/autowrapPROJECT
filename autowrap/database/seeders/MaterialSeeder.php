<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Models\Material;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;

class MaterialSeeder extends Seeder
{
    /**
     * Bahan, stok awal, dan takaran per layanan: angka contoh, ganti dengan data mitra.
     * Dijalankan setelah ServiceSeeder.
     */
    public function run(): void
    {
        $materials = [
            // nama => [satuan, stok awal, stok minimum]
            'Wax' => ['gram', 2000, 500],
            'Polish compound' => ['ml', 5000, 1000],
            'Coating ceramic' => ['ml', 600, 150],
            'Sabun shampoo' => ['ml', 20000, 5000],
        ];

        // Pelaku catatan stok awal: Pemilik pertama (UserSeeder berjalan lebih dulu).
        $owner = User::query()->where('role', Role::Pemilik->value)->orderBy('id')->first();

        $models = [];
        foreach ($materials as $name => [$unit, $stock, $min]) {
            // stok awal hanya diisi saat baris dibuat; menjalankan ulang tidak mereset saldo.
            $material = Material::query()->firstOrCreate(
                ['name' => $name],
                ['unit' => $unit, 'stock_qty' => $stock, 'min_stock' => $min],
            );
            $models[$name] = $material;

            // Saldo awal dicatat sebagai stok masuk berlabel data demo, supaya jejak stok (S16) konsisten dengan
            // saldo: jumlah seluruh catatan = stok. Hanya saat bahan baru dibuat, jadi dijalankan ulang tidak menggandakan.
            if ($material->wasRecentlyCreated && $stock > 0) {
                StockMovement::query()->create([
                    'material_id' => $material->id,
                    'type' => StockMovementType::Masuk,
                    'qty' => $stock,
                    'created_by' => $owner?->id,
                    'note' => 'Stok awal (data demo)',
                ]);
            }
        }

        // Takaran per layanan (qty_per_service, dalam satuan bahan).
        $recipes = [
            'Cuci + Wax' => ['Wax' => 30, 'Sabun shampoo' => 100],
            'Poles Body' => ['Polish compound' => 80, 'Sabun shampoo' => 100],
            'Coating Ceramic' => ['Coating ceramic' => 50, 'Sabun shampoo' => 100],
            'Interior Detailing' => ['Sabun shampoo' => 50],
            'Cuci Mesin' => ['Sabun shampoo' => 50],
        ];

        foreach ($recipes as $serviceName => $items) {
            $service = Service::query()->where('name', $serviceName)->first();
            if ($service === null) {
                continue;
            }

            $sync = [];
            foreach ($items as $materialName => $qty) {
                $sync[$models[$materialName]->id] = ['qty_per_service' => $qty];
            }

            $service->materials()->sync($sync);
        }
    }
}
