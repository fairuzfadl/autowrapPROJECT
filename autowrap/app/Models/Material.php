<?php

namespace App\Models;

use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory;

    protected $fillable = ['name', 'unit', 'stock_qty', 'min_stock'];

    protected function casts(): array
    {
        return [
            'stock_qty' => 'decimal:2',
            'min_stock' => 'decimal:2',
        ];
    }

    /** @return BelongsToMany<Service> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'service_materials')
            ->using(ServiceMaterial::class)
            ->withPivot('qty_per_service')
            ->withTimestamps();
    }

    /** @return HasMany<StockMovement> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
