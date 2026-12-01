<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * R4 (prioritas C).
 */
class SubscriptionPackage extends Model
{
    protected $fillable = ['name', 'visit_quota', 'validity_days', 'price'];

    protected function casts(): array
    {
        return [
            'visit_quota' => 'integer',
            'validity_days' => 'integer',
            'price' => 'decimal:2',
        ];
    }

    /** @return HasMany<CustomerSubscription> */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(CustomerSubscription::class, 'package_id');
    }
}
