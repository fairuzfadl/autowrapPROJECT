<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Tabel pivot `service_materials` dengan PK komposit (service_id, material_id).
 * Eloquent tidak mendukung PK komposit untuk update/delete lewat model; kelola baris
 * lewat relasi Service::materials() (attach/sync/updateExistingPivot).
 */
class ServiceMaterial extends Pivot
{
    protected $table = 'service_materials';

    public $incrementing = false;

    protected $fillable = ['service_id', 'material_id', 'qty_per_service'];

    protected function casts(): array
    {
        return [
            'qty_per_service' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Service, ServiceMaterial> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Material, ServiceMaterial> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
