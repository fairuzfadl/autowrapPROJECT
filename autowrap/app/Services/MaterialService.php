<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\MasterDataRuleViolation;
use App\Models\Material;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Concerns\RequiresPemilik;
use App\Support\Quantity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Master data bahan untuk layar S16 Stok (FR-18, FR-19.1, UC-15): nama, satuan, dan batas minimum.
 *
 * Saldo (`stock_qty`) TIDAK pernah diubah dari sini: hanya lewat InventoryService (stok masuk, pengurangan
 * otomatis saat Selesai, pengembalian), supaya `stock_movements` selalu menjelaskan saldo. Bahan baru dengan
 * stok awal mencatat satu baris `masuk` bercatatan "Stok awal". Takaran per layanan diatur di
 * ServiceCatalogService (layar S17).
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException   pelaku bukan Pemilik (403)
 *  - ValidationException      isian tidak sah (kunci: name, unit, min_stock, initial_stock)
 *  - MasterDataRuleViolation  hapus bahan yang punya riwayat stok atau dipakai di takaran layanan (409)
 */
class MaterialService
{
    use RequiresPemilik;

    public const NAME_MAX_LENGTH = 100;

    public const UNIT_MAX_LENGTH = 20;

    public const INITIAL_NOTE = 'Stok awal';

    private const DENIED = 'Hanya Pemilik yang dapat mengelola bahan.';

    /**
     * Semua bahan menurut nama untuk tabel S16 (nama, saldo + satuan, batas minimum, status). Tiap model membawa
     * `services_count` (jumlah layanan yang memakai bahan ini); status "Menipis" lewat Material::isLowStock() dan
     * saldo minus lewat Material::isOverdrawn(). Satu kueri, tanpa N+1. Boleh dibaca Pemilik dan Kasir (FR-19.2).
     *
     * @return Collection<int, Material>
     */
    public function overview(): Collection
    {
        return Material::query()->withCount('services')->orderBy('name')->orderBy('id')->get();
    }

    /**
     * Buat bahan baru. $data: `name`, `unit`, `min_stock` (bawaan 0), `initial_stock` (bawaan 0; > 0 mencatat
     * baris `masuk` "Stok awal" atas nama pelaku).
     *
     * @param  array{name?: mixed, unit?: mixed, min_stock?: mixed, initial_stock?: mixed}  $data
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah; semua galat dikumpulkan sekaligus
     */
    public function create(array $data, User $actor): Material
    {
        $this->requirePemilik($actor, self::DENIED);

        $clean = $this->validate($data, existing: null, requireAll: true);

        return DB::transaction(function () use ($clean, $actor): Material {
            $material = Material::query()->create([
                'name' => $clean['name'],
                'unit' => $clean['unit'],
                'stock_qty' => '0.00',
                'min_stock' => $clean['min_stock'] ?? '0.00',
            ]);

            $initial = $clean['initial_stock'] ?? '0.00';

            if (Quantity::units($initial) > 0) {
                StockMovement::query()->create([
                    'material_id' => $material->id,
                    'type' => StockMovementType::Masuk,
                    'qty' => $initial,
                    'created_by' => $actor->id,
                    'note' => self::INITIAL_NOTE,
                ]);

                Material::query()->whereKey($material->id)->increment('stock_qty', $initial);
            }

            return $material->refresh();
        });
    }

    /**
     * Ubah nama, satuan, atau batas minimum (hanya kunci yang dikirim). Saldo tidak dapat diubah dari sini.
     * Mengganti satuan hanya mengganti label: jumlah tersimpan tidak dikonversi, jadi ubah takaran dan saldo
     * bersamaan bila satuannya benar-benar berganti.
     *
     * @param  array{name?: mixed, unit?: mixed, min_stock?: mixed}  $data
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah
     */
    public function update(Material $material, array $data, User $actor): Material
    {
        $this->requirePemilik($actor, self::DENIED);

        $clean = $this->validate($data, existing: $material, requireAll: false);
        unset($clean['initial_stock']);

        $material->forceFill($clean)->save();

        return $material->refresh();
    }

    /**
     * Alasan bahan tidak boleh dihapus (untuk tombol nonaktif yang disertai alasan), atau null bila boleh.
     */
    public function deletionBlock(Material $material): ?string
    {
        if (StockMovement::query()->where('material_id', $material->id)->exists()) {
            return 'Bahan "'.$material->name.'" sudah punya riwayat stok, jadi tidak dapat dihapus. Biarkan saja, atau ubah namanya.';
        }

        $services = DB::table('service_materials')
            ->join('services', 'services.id', '=', 'service_materials.service_id')
            ->where('service_materials.material_id', $material->id)
            ->orderBy('services.name')
            ->pluck('services.name')
            ->all();

        if ($services !== []) {
            return 'Bahan "'.$material->name.'" dipakai pada takaran layanan '.implode(', ', $services)
                .'. Lepaskan dari takaran itu lebih dulu.';
        }

        return null;
    }

    /**
     * Hapus bahan yang belum pernah dipakai (tanpa riwayat stok dan tanpa takaran layanan).
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws MasterDataRuleViolation bahan punya riwayat stok atau dipakai di takaran layanan
     */
    public function delete(Material $material, User $actor): void
    {
        $this->requirePemilik($actor, self::DENIED);

        DB::transaction(function () use ($material): void {
            $locked = Material::query()->whereKey($material->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            $reason = $this->deletionBlock($locked);

            if ($reason !== null) {
                throw new MasterDataRuleViolation($reason);
            }

            $locked->delete();
        });
    }

    /**
     * Validasi dan rapikan isian; semua galat dikumpulkan sekaligus. Hanya kunci yang dikirim yang diperiksa
     * kecuali $requireAll (pembuatan): name dan unit wajib.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    private function validate(array $data, ?Material $existing, bool $requireAll): array
    {
        $errors = [];
        $clean = [];

        if ($requireAll || array_key_exists('name', $data)) {
            $name = $this->text($data['name'] ?? null);

            if ($name === '') {
                $errors['name'] = 'Nama bahan wajib diisi.';
            } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
                $errors['name'] = 'Nama bahan maksimal '.self::NAME_MAX_LENGTH.' karakter.';
            } elseif ($this->nameTaken($name, $existing)) {
                $errors['name'] = 'Nama bahan sudah dipakai bahan lain.';
            } else {
                $clean['name'] = $name;
            }
        }

        if ($requireAll || array_key_exists('unit', $data)) {
            $unit = $this->text($data['unit'] ?? null);

            if ($unit === '') {
                $errors['unit'] = 'Satuan bahan wajib diisi (mis. ml, gram, pcs).';
            } elseif (mb_strlen($unit) > self::UNIT_MAX_LENGTH) {
                $errors['unit'] = 'Satuan maksimal '.self::UNIT_MAX_LENGTH.' karakter.';
            } else {
                $clean['unit'] = $unit;
            }
        }

        foreach (['min_stock' => 'Batas minimum', 'initial_stock' => 'Stok awal'] as $key => $label) {
            if (! array_key_exists($key, $data) || $data[$key] === null || $data[$key] === '') {
                continue;
            }

            $amount = Quantity::normalize($data[$key]);

            if ($amount === null) {
                $errors[$key] = $label.' harus berupa angka tanpa tanda minus, paling banyak dua angka desimal.';
            } else {
                $clean[$key] = $amount;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    private function nameTaken(string $name, ?Material $except): bool
    {
        return Material::query()
            ->where('name', $name)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();
    }

    private function text(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        return preg_replace('/^\s+|\s+$/u', '', (string) $value) ?? trim((string) $value);
    }
}
