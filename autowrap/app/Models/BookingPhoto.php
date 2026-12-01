<?php

namespace App\Models;

use App\Enums\PhotoType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingPhoto extends Model
{
    /** Tabel ini hanya punya created_at (SDD 4.4). */
    public const UPDATED_AT = null;

    protected $fillable = ['booking_id', 'type', 'file_path', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'type' => PhotoType::class,
        ];
    }

    /** @return BelongsTo<Booking, BookingPhoto> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, BookingPhoto> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
