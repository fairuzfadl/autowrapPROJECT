<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarrantyClaim extends Model
{
    protected $fillable = ['warranty_id', 'complaint', 'status', 'handling_note'];

    protected $attributes = [
        'status' => 'baru',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClaimStatus::class,
        ];
    }

    /** @return BelongsTo<Warranty, WarrantyClaim> */
    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }
}
