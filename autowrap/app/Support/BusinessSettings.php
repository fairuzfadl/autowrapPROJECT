<?php

namespace App\Support;

use App\Models\BusinessSetting;
use App\Models\Holiday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan usaha M0 Core: pembaca bertipe dengan nilai bawaan, di-cache.
 * Ambil lewat container: app(BusinessSettings::class). Terdaftar sebagai singleton
 * di App\Providers\CoreServiceProvider.
 *
 * Nilai tersimpan di `business_settings` (key/value string). Cache berisi seluruh tabel
 * dalam satu entri dan dibuang setiap `set()`.
 */
class BusinessSettings
{
    public const CACHE_KEY = 'business_settings.all';

    public const CACHE_TTL_SECONDS = 3600;

    /** Nilai bawaan bila baris belum ada di basis data. */
    public const DEFAULTS = [
        'open_time' => '08:00',
        'close_time' => '21:00',
        'slot_minutes' => '30',
        'max_advance_days' => '30',
        'closed_weekdays' => '',
        'business_name' => '317 Autowrap',
        'address' => '',
        'map_url' => '',
        'whatsapp' => '',
    ];

    /**
     * Nilai mentah (string) untuk $key; $default bila kunci tidak ada.
     */
    public function get(string $key, ?string $default = null): ?string
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    /**
     * Jam buka, format "H:i" (bawaan 08:00).
     */
    public function openTime(): string
    {
        return $this->time('open_time');
    }

    /**
     * Jam tutup, format "H:i" (bawaan 21:00).
     */
    public function closeTime(): string
    {
        return $this->time('close_time');
    }

    /**
     * Panjang slot dalam menit (bawaan 30). Perhatian: sistem memakai TimeHelper::SLOT_MINUTES
     * untuk menghitung slot; nilai ini tersedia untuk tampilan dan validasi.
     */
    public function slotMinutes(): int
    {
        return $this->positiveInt('slot_minutes');
    }

    /**
     * Pesanan hanya boleh sampai sekian hari ke depan (bawaan 30).
     */
    public function maxAdvanceDays(): int
    {
        return $this->positiveInt('max_advance_days');
    }

    /**
     * Hari tutup mingguan, nomor hari gaya Carbon: 0 = Minggu ... 6 = Sabtu.
     * Disimpan sebagai teks "0,6". Nilai tidak valid diabaikan.
     *
     * @return list<int>
     */
    public function closedWeekdays(): array
    {
        $raw = (string) $this->get('closed_weekdays', '');

        $days = [];
        foreach (explode(',', $raw) as $part) {
            $part = trim($part);
            if ($part !== '' && ctype_digit($part) && (int) $part >= 0 && (int) $part <= 6) {
                $days[] = (int) $part;
            }
        }

        return array_values(array_unique($days));
    }

    public function businessName(): string
    {
        return (string) $this->get('business_name');
    }

    public function address(): string
    {
        return (string) $this->get('address');
    }

    /**
     * Tautan peta lokasi usaha (http/https; kosong bila belum diisi).
     */
    public function mapUrl(): string
    {
        return (string) $this->get('map_url');
    }

    /**
     * Nomor WhatsApp usaha (format 62...).
     */
    public function whatsapp(): string
    {
        return (string) $this->get('whatsapp');
    }

    /**
     * Apakah $date hari tutup: hari tutup mingguan atau terdaftar di tabel `holidays`.
     * Tanggal dibaca dalam zona Asia/Jakarta.
     */
    public function isClosedDay(CarbonInterface $date): bool
    {
        $local = CarbonImmutable::instance($date)->setTimezone(TimeHelper::TIMEZONE);

        if (in_array($local->dayOfWeek, $this->closedWeekdays(), true)) {
            return true;
        }

        return Holiday::query()->whereDate('date', $local->toDateString())->exists();
    }

    /**
     * Waktu buka pada tanggal $date (Asia/Jakarta).
     */
    public function openAt(CarbonInterface $date): CarbonImmutable
    {
        return $this->combine($date, $this->openTime());
    }

    /**
     * Waktu tutup pada tanggal $date (Asia/Jakarta).
     */
    public function closeAt(CarbonInterface $date): CarbonImmutable
    {
        return $this->combine($date, $this->closeTime());
    }

    /**
     * Simpan satu pengaturan lalu buang cache. Larik (mis. hari tutup [0, 6]) disimpan
     * sebagai teks dipisah koma.
     *
     * @param  string|int|list<int|string>|null  $value
     */
    public function set(string $key, string|int|array|null $value): void
    {
        $stored = is_array($value) ? implode(',', $value) : (string) ($value ?? '');

        BusinessSetting::query()->updateOrCreate(['key' => $key], ['value' => $stored]);

        $this->forget();
    }

    /**
     * Buang cache pengaturan (dipanggil otomatis oleh set()).
     */
    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, string>
     */
    private function all(): array
    {
        return Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn (): array => BusinessSetting::query()->pluck('value', 'key')->map(fn ($v) => (string) $v)->all()
        );
    }

    private function time(string $key): string
    {
        $value = (string) $this->get($key);

        // Terima "8:00" / "08:00" / "08:00:00"; selain itu pakai bawaan.
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m) === 1) {
            return sprintf('%02d:%s', (int) $m[1], $m[2]);
        }

        return self::DEFAULTS[$key];
    }

    private function positiveInt(string $key): int
    {
        $value = (string) $this->get($key);

        if (ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }

        return (int) self::DEFAULTS[$key];
    }

    private function combine(CarbonInterface $date, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return CarbonImmutable::instance($date)
            ->setTimezone(TimeHelper::TIMEZONE)
            ->setTime($hour, $minute, 0, 0);
    }
}
