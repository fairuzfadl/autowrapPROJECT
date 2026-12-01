<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageLog extends Model
{
    protected $fillable = [
        'customer_id',
        'booking_id',
        'type',
        'channel',
        'status',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
            'channel' => MessageChannel::class,
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, MessageLog> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Booking, MessageLog> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
