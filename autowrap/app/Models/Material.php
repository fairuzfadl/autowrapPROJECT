<?php

namespace App\Models;

use App\Support\Quantity;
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

    /**
     * Saldo di bawah batas minimum (FR-19.2: `stock_qty < min_stock`). Dihitung dari bilangan bulat
     * satuan-per-seratus, bukan float, agar sama persis dengan kueri `whereColumn('stock_qty', '<', 'min_stock')`.
     */
    public function isLowStock(): bool
    {
        return Quantity::units($this->stock_qty) < Quantity::units($this->min_stock);
    }

    /**
     * Saldo minus: bahan terpakai lebih banyak daripada yang tercatat (Selesai tidak diblokir saat stok kurang).
     */
    public function isOverdrawn(): bool
    {
        return Quantity::units($this->stock_qty) < 0;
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
