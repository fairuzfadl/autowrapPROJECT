<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R4 (prioritas C).
 */
class CustomerSubscription extends Model
{
    protected $fillable = [
        'customer_id',
        'package_id',
        'remaining_visits',
        'start_date',
        'end_date',
    ];

    protected function casts(): array
    {
        return [
            'remaining_visits' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /** @return BelongsTo<Customer, CustomerSubscription> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<SubscriptionPackage, CustomerSubscription> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackage::class, 'package_id');
    }
}
