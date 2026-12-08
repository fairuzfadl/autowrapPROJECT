<?php

namespace App\Models;

use App\Support\Rupiah;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'duration_minutes',
        'warranty_days',
        'reminder_interval_days',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'warranty_days' => 'integer',
            'reminder_interval_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<ServicePrice> */
    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    /**
     * Harga per ukuran mobil sebagai rupiah bulat, mis. ['kecil' => 85000, 'sedang' => 100000, 'besar' => 120000].
     * Ukuran yang belum punya harga tidak muncul. Memakai relasi `prices` (dimuat bila belum).
     *
     * @return array<string, int>
     */
    public function priceMap(): array
    {
        $map = [];

        foreach ($this->prices as $price) {
            $map[$price->car_size->value] = Rupiah::fromDecimal($price->price);
        }

        return $map;
    }

    /** @return HasMany<Booking> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Bahan per layanan; takaran ada di pivot `qty_per_service`.
     *
     * @return BelongsToMany<Material>
     */
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'service_materials')
            ->using(ServiceMaterial::class)
            ->withPivot('qty_per_service')
            ->withTimestamps();
    }
}
