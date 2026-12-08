<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan pesan WhatsApp (FR-09, FR-16). Satu baris per pesan yang disiapkan atau dikirim; baris
 * `siap` menjadi `terkirim` saat Kasir menekan tombol kirim (NotificationService::markSentManually).
 */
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
            'status' => MessageStatus::class,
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
