<?php

namespace App\Services;

use App\Enums\CarSize;
use App\Models\Material;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Services\Concerns\RequiresPemilik;
use App\Support\Quantity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Master data layanan untuk layar S17 Layanan dan harga (FR-11, UC-14): nama, durasi, harga per ukuran mobil,
 * lama garansi, interval pengingat, takaran bahan, dan aktif/nonaktif.
 *
 * "Perubahan hanya berlaku untuk pesanan baru" (UC-14 alternatif). Yang benar-benar tersalin ke pesanan dan
 * karenanya tidak ikut berubah: HARGA (`bookings.price`), JADWAL dan DURASI (`start_at`, `end_at`, slot), dan
 * jumlah stok yang sudah dikurangi (disimpan di baris `keluar`). Yang dibaca pada saat Selesai dan karenanya
 * memakai nilai terbaru: lama garansi, interval pengingat, dan takaran bahan untuk pesanan yang belum Selesai.
 * Layanan dinonaktifkan, bukan dihapus: pesanan lama tetap menunjuk ke layanannya.
 *
 * Bentuk `$data` (semua kunci opsional saat update; hanya kunci yang dikirim yang diubah):
 *   name                     teks, wajib saat membuat, unik, maksimal 100 karakter
 *   duration_minutes         menit bulat 30..720 (kelipatan 30 disarankan; slot 30 menit, ceil)
 *   prices                   ['kecil' => int, 'sedang' => int, 'besar' => int] rupiah bulat > 0; ketiganya wajib
 *   warranty_days            hari 0..3650 (0 = tanpa garansi), bawaan 0
 *   reminder_interval_days   hari 1..3650; null, '' atau 0 = tanpa pengingat
 *   is_active                bool, bawaan true saat membuat
 *   materials                list<['material_id' => int, 'qty' => takaran per pesanan > 0]>; mengganti SELURUH takaran
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException pelaku bukan Pemilik (403)
 *  - ValidationException    isian tidak sah; semua galat dikumpulkan sekaligus, kunci bertitik
 *                           (name, duration_minutes, prices.kecil, warranty_days, materials.0.qty, ...)
 */
class ServiceCatalogService
{
    use RequiresPemilik;

    public const NAME_MAX_LENGTH = 100;

    public const DURATION_MIN_MINUTES = 30;

    public const DURATION_MAX_MINUTES = 720;

    public const MAX_DAYS = 3650;

    public const PRICE_MAX = 999_999_999;

    public const PUBLIC_CACHE_KEY = 'services.public_catalog';

    public const CACHE_TTL_SECONDS = 3600;

    private const DENIED = 'Hanya Pemilik yang dapat mengelola layanan dan harga.';

    /**
     * Ringkasan layanan aktif untuk halaman publik S1/S2 yang di-cache (T-502, NFR-03).
     * Otomatis dibuang saat Pemilik menambah, mengubah, atau menonaktifkan layanan.
     *
     * @return list<array{id: int, name: string, duration_minutes: int, duration_label: string, starting_price: ?string}>
     */
    public function cachedPublicCatalog(): array
    {
        return Cache::remember(
            self::PUBLIC_CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            function (): array {
                return Service::query()
                    ->where('is_active', true)
                    ->with('prices')
                    ->orderBy('id')
                    ->get()
                    ->map(function (Service $service): array {
                        $minPrice = $service->prices->min(fn ($p) => (float) $p->price);

                        return [
                            'id' => $service->id,
                            'name' => $service->name,
                            'duration_minutes' => $service->duration_minutes,
                            'duration_label' => self::formatDuration($service->duration_minutes),
                            'starting_price' => $minPrice !== null ? number_format($minPrice, 2, '.', '') : null,
                        ];
                    })
                    ->values()
                    ->all();
            },
        );
    }

    /**
     * Buang cache katalog publik (dipanggil otomatis oleh create, update, dan setActive).
     */
    public function forgetPublicCache(): void
    {
        Cache::forget(self::PUBLIC_CACHE_KEY);
    }

    public static function formatDuration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        if ($hours > 0 && $rem > 0) {
            return "{$hours} jam {$rem} menit";
        }

        if ($hours > 0) {
            return "{$hours} jam";
        }

        return "{$rem} menit";
    }

    /**
     * Daftar layanan untuk S17 (menurut nama) beserta harga dan takaran bahan, tanpa N+1. Gunakan
     * Service::priceMap() untuk harga per ukuran dan relasi `materials` (pivot `qty_per_service`) untuk takaran.
     *
     * @return Collection<int, Service>
     */
    public function list(bool $activeOnly = false): Collection
    {
        return Service::query()
            ->with(['prices', 'materials'])
            ->when($activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Buat layanan baru lengkap dengan harga tiga ukuran dan (opsional) takaran bahan, dalam satu transaksi.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah
     */
    public function create(array $data, User $actor): Service
    {
        $this->requirePemilik($actor, self::DENIED);

        $clean = $this->validate($data, existing: null, requireAll: true);

        $service = DB::transaction(function () use ($clean): Service {
            $service = Service::query()->create([
                'name' => $clean['name'],
                'duration_minutes' => $clean['duration_minutes'],
                'warranty_days' => $clean['warranty_days'] ?? 0,
                'reminder_interval_days' => $clean['reminder_interval_days'] ?? null,
                'is_active' => $clean['is_active'] ?? true,
            ]);

            $this->savePrices($service, $clean['prices']);
            $this->saveMaterials($service, $clean['materials'] ?? []);

            return $service->refresh()->load(['prices', 'materials']);
        });

        $this->forgetPublicCache();

        return $service;
    }

    /**
     * Ubah layanan. Hanya kunci yang dikirim yang berubah; `prices` (bila dikirim) harus lengkap tiga ukuran,
     * dan `materials` (bila dikirim) MENGGANTI seluruh takaran (kirim [] untuk mengosongkan).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah
     */
    public function update(Service $service, array $data, User $actor): Service
    {
        $this->requirePemilik($actor, self::DENIED);

        $clean = $this->validate($data, existing: $service, requireAll: false);

        $updated = DB::transaction(function () use ($service, $clean): Service {
            $locked = Service::query()->whereKey($service->getKey())->lockForUpdate()->firstOrFail();

            $locked->fill(array_intersect_key($clean, array_flip([
                'name', 'duration_minutes', 'warranty_days', 'reminder_interval_days', 'is_active',
            ])))->save();

            if (array_key_exists('prices', $clean)) {
                $this->savePrices($locked, $clean['prices']);
            }

            if (array_key_exists('materials', $clean)) {
                $this->saveMaterials($locked, $clean['materials']);
            }

            return $locked->refresh()->load(['prices', 'materials']);
        });

        $this->forgetPublicCache();

        return $updated;
    }

    /**
     * Aktifkan atau nonaktifkan layanan. Nonaktif: tidak tampil di pemesanan baru, pesanan lama tidak terganggu.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     */
    public function setActive(Service $service, bool $active, User $actor): Service
    {
        $this->requirePemilik($actor, self::DENIED);

        $service->forceFill(['is_active' => $active])->save();
        $this->forgetPublicCache();

        return $service->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validate(array $data, ?Service $existing, bool $requireAll): array
    {
        $errors = [];
        $clean = [];

        if ($requireAll || array_key_exists('name', $data)) {
            $name = $this->text($data['name'] ?? null);

            if ($name === '') {
                $errors['name'] = 'Nama layanan wajib diisi.';
            } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
                $errors['name'] = 'Nama layanan maksimal '.self::NAME_MAX_LENGTH.' karakter.';
            } elseif (Service::query()->where('name', $name)->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->getKey()))->exists()) {
                $errors['name'] = 'Nama layanan sudah dipakai layanan lain.';
            } else {
                $clean['name'] = $name;
            }
        }

        if ($requireAll || array_key_exists('duration_minutes', $data)) {
            $minutes = $this->wholeNumber($data['duration_minutes'] ?? null);

            if ($minutes === null || $minutes < self::DURATION_MIN_MINUTES || $minutes > self::DURATION_MAX_MINUTES) {
                $errors['duration_minutes'] = 'Durasi harus menit bulat antara '.self::DURATION_MIN_MINUTES.' dan '.self::DURATION_MAX_MINUTES.'.';
            } else {
                $clean['duration_minutes'] = $minutes;
            }
        }

        if (array_key_exists('warranty_days', $data) && $data['warranty_days'] !== '' && $data['warranty_days'] !== null) {
            $days = $this->wholeNumber($data['warranty_days']);

            if ($days === null || $days < 0 || $days > self::MAX_DAYS) {
                $errors['warranty_days'] = 'Lama garansi harus hari bulat antara 0 dan '.self::MAX_DAYS.' (0 = tanpa garansi).';
            } else {
                $clean['warranty_days'] = $days;
            }
        } elseif (array_key_exists('warranty_days', $data)) {
            $clean['warranty_days'] = 0;
        }

        if (array_key_exists('reminder_interval_days', $data)) {
            $raw = $data['reminder_interval_days'];

            if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
                $clean['reminder_interval_days'] = null;
            } else {
                $days = $this->wholeNumber($raw);

                if ($days === null || $days < 1 || $days > self::MAX_DAYS) {
                    $errors['reminder_interval_days'] = 'Interval pengingat harus hari bulat antara 1 dan '.self::MAX_DAYS.' (kosongkan bila tanpa pengingat).';
                } else {
                    $clean['reminder_interval_days'] = $days;
                }
            }
        }

        if (array_key_exists('is_active', $data)) {
            $clean['is_active'] = filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        if ($requireAll || array_key_exists('prices', $data)) {
            $this->validatePrices($data['prices'] ?? null, $clean, $errors);
        }

        if (array_key_exists('materials', $data)) {
            $this->validateMaterials($data['materials'], $clean, $errors);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $clean
     * @param  array<string, string>  $errors
     */
    private function validatePrices(mixed $prices, array &$clean, array &$errors): void
    {
        if (! is_array($prices)) {
            $errors['prices'] = 'Isi harga untuk ukuran Kecil, Sedang, dan Besar.';

            return;
        }

        $parsed = [];

        foreach (CarSize::cases() as $size) {
            $amount = $this->wholeRupiah($prices[$size->value] ?? null);

            if ($amount === null || $amount < 1 || $amount > self::PRICE_MAX) {
                $errors['prices.'.$size->value] = 'Harga ukuran '.$size->label().' harus rupiah bulat lebih dari 0, tanpa titik atau koma.';
            } else {
                $parsed[$size->value] = $amount;
            }
        }

        if (count($parsed) === count(CarSize::cases())) {
            $clean['prices'] = $parsed;
        }
    }

    /**
     * @param  array<string, mixed>  $clean
     * @param  array<string, string>  $errors
     */
    private function validateMaterials(mixed $lines, array &$clean, array &$errors): void
    {
        if (! is_array($lines)) {
            $errors['materials'] = 'Takaran bahan harus berupa daftar.';

            return;
        }

        $lines = array_values($lines);
        $ids = [];

        foreach ($lines as $line) {
            $id = is_array($line) ? $this->wholeNumber($line['material_id'] ?? null) : null;

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        $known = array_flip(Material::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $seen = [];
        $parsed = [];

        foreach ($lines as $index => $line) {
            $id = is_array($line) ? $this->wholeNumber($line['material_id'] ?? null) : null;

            if ($id === null || ! isset($known[$id])) {
                $errors["materials.$index.material_id"] = 'Pilih bahan yang tersedia.';

                continue;
            }

            if (isset($seen[$id])) {
                $errors["materials.$index.material_id"] = 'Bahan ini sudah ada di daftar takaran.';

                continue;
            }

            $seen[$id] = true;
            $qty = Quantity::normalize($line['qty'] ?? null);

            if ($qty === null || Quantity::units($qty) === 0) {
                $errors["materials.$index.qty"] = 'Takaran harus angka lebih dari 0, paling banyak dua angka desimal.';

                continue;
            }

            $parsed[$id] = $qty;
        }

        if (! array_filter($errors, fn (string $key): bool => str_starts_with($key, 'materials'), ARRAY_FILTER_USE_KEY)) {
            $clean['materials'] = $parsed;
        }
    }

    /**
     * @param  array<string, int>  $prices
     */
    private function savePrices(Service $service, array $prices): void
    {
        foreach ($prices as $size => $amount) {
            ServicePrice::query()->updateOrCreate(
                ['service_id' => $service->id, 'car_size' => $size],
                ['price' => $amount],
            );
        }
    }

    /**
     * @param  array<int, string>  $materials  material_id => takaran
     */
    private function saveMaterials(Service $service, array $materials): void
    {
        $sync = [];

        foreach ($materials as $materialId => $qty) {
            $sync[$materialId] = ['qty_per_service' => $qty];
        }

        $service->materials()->sync($sync);
    }

    /**
     * Rupiah bulat dari isian: int, atau teks angka murni ("85000" atau "85000.00"). Teks dengan pemisah ribuan
     * ("85.000", "85,000") DITOLAK, bukan dibaca 85: salah baca seperti itu akan menjual layanan hampir gratis.
     */
    private function wholeRupiah(mixed $value): ?int
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int) $value;
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*(\d{1,15})(?:\.00)?\s*$/', $value, $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    private function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*-?\d{1,9}\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    private function text(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        return preg_replace('/^\s+|\s+$/u', '', (string) $value) ?? trim((string) $value);
    }
}
