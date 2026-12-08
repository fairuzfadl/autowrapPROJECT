<?php

namespace App\Models;

use Database\Factories\WorkAreaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkArea extends Model
{
    /** @use HasFactory<WorkAreaFactory> */
    use HasFactory;

    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Booking> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<BookingSlot> */
    public function slots(): HasMany
    {
        return $this->hasMany(BookingSlot::class);
    }
}
