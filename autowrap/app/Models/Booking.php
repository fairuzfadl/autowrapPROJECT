<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\Stage;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model tipis: aturan bisnis (kapasitas, transisi tahap, stok) ada di Service (SDD 6).
 */
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected $fillable = [
        'booking_code',
        'tracking_token',
        'customer_id',
        'vehicle_id',
        'service_id',
        'work_area_id',
        'technician_id',
        'car_size',
        'source',
        'price',
        'start_at',
        'end_at',
        'stage',
        'cancel_reason',
        'created_by',
    ];

    /**
     * Nilai awal atribut baru.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'stage' => 'menunggu',
    ];

    /**
     * `tracking_token` tidak ikut serialisasi (JSON/array) agar tidak bocor lewat respons API.
     * Tautan khusus pelanggan dibangun sengaja di NotificationService.
     *
     * @var list<string>
     */
    protected $hidden = [
        'tracking_token',
    ];

    protected function casts(): array
    {
        return [
            'car_size' => CarSize::class,
            'source' => BookingSource::class,
            'stage' => Stage::class,
            'price' => 'decimal:2',
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    /**
     * Pesanan yang masih berjalan (Menunggu, Dikerjakan, QC) dan jadwalnya mulai hari ini atau sesudahnya
     * (hari ini dihitung sejak 00:00 Asia/Jakarta, jadi pekerjaan yang sedang berlangsung ikut terhitung).
     *
     * Dasar aturan master data (S0 keputusan master): area kerja, jam buka, hari tutup, tanggal libur, dan
     * penugasan teknisi tidak boleh diubah sampai merusak pesanan semacam ini.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function scopeUpcomingOpen(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $today = CarbonImmutable::instance($now ?? now())->setTimezone(TimeHelper::TIMEZONE)->startOfDay();

        return $query
            ->whereIn('stage', array_map(
                static fn (Stage $stage): string => $stage->value,
                array_values(array_filter(Stage::cases(), static fn (Stage $stage): bool => $stage->isOpen())),
            ))
            ->where('start_at', '>=', $today->format('Y-m-d H:i:s'));
    }

    /** @return BelongsTo<Customer, Booking> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Vehicle, Booking> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Service, Booking> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<WorkArea, Booking> */
    public function workArea(): BelongsTo
    {
        return $this->belongsTo(WorkArea::class);
    }

    /** @return BelongsTo<User, Booking> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /** @return BelongsTo<User, Booking> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<BookingSlot> */
    public function slots(): HasMany
    {
        return $this->hasMany(BookingSlot::class);
    }

    /** @return HasMany<BookingStageLog> */
    public function stageLogs(): HasMany
    {
        return $this->hasMany(BookingStageLog::class);
    }

    /** @return HasMany<BookingPhoto> */
    public function photos(): HasMany
    {
        return $this->hasMany(BookingPhoto::class);
    }

    /** @return HasMany<Reminder> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** @return HasMany<StockMovement> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return HasMany<MessageLog> */
    public function messageLogs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }

    /** @return HasOne<Invoice> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** @return HasOne<Warranty> */
    public function warranty(): HasOne
    {
        return $this->hasOne(Warranty::class);
    }
}
