<?php

namespace App\Models;

use App\Enums\Stage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingStageLog extends Model
{
    /** Tabel ini memakai `changed_at`, bukan created_at/updated_at. */
    public $timestamps = false;

    protected $fillable = [
        'booking_id',
        'from_stage',
        'to_stage',
        'changed_by',
        'reason',
        'changed_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            $log->changed_at ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'from_stage' => Stage::class,
            'to_stage' => Stage::class,
            'changed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, BookingStageLog> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, BookingStageLog> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
