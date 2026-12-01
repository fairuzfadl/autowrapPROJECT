<?php

namespace App\Models;

use App\Enums\CarSize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServicePrice extends Model
{
    protected $fillable = ['service_id', 'car_size', 'price'];

    protected function casts(): array
    {
        return [
            'car_size' => CarSize::class,
            'price' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Service, ServicePrice> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
