<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu slot 30 menit pada satu area kerja. UNIQUE (work_area_id, slot_start) menjaga kapasitas.
 */
class BookingSlot extends Model
{
    protected $fillable = ['booking_id', 'work_area_id', 'slot_start'];

    protected function casts(): array
    {
        return [
            'slot_start' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, BookingSlot> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<WorkArea, BookingSlot> */
    public function workArea(): BelongsTo
    {
        return $this->belongsTo(WorkArea::class);
    }
}
