<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sengaja tanpa trait SoftDeletes: `deleted_at` terisi saat anonimisasi (NFR-07), tetapi
 * baris tetap ikut agregat laporan dan relasi pesanan.
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'whatsapp',
        'consent_data',
        'consent_reminder',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'consent_data' => 'boolean',
            'consent_reminder' => 'boolean',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return HasMany<Vehicle> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** @return HasMany<Booking> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<CustomerSubscription> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(CustomerSubscription::class);
    }

    /** @return HasMany<MessageLog> */
    public function messageLogs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }
}
