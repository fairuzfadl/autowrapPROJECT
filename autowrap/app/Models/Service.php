<?php

namespace App\Models;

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
