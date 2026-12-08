<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak stok. `active_out_key` adalah kolom STORED GENERATED (jangan diisi dari aplikasi):
 * berisi "{booking_id}-{material_id}" hanya untuk baris `keluar` yang belum di-reverse,
 * dan UNIQUE sehingga pengurangan stok ganda ditolak basis data (keputusan S0 #1).
 */
class StockMovement extends Model
{
    /** Tabel ini hanya punya created_at (SDD 4.4). */
    public const UPDATED_AT = null;

    protected $fillable = [
        'material_id',
        'type',
        'qty',
        'booking_id',
        'created_by',
        'note',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'qty' => 'decimal:2',
            'reversed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Material, StockMovement> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** @return BelongsTo<Booking, StockMovement> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, StockMovement> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
