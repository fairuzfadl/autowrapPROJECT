<?php

namespace App\Services;

use App\Enums\Stage;
use App\Enums\StockMovementType;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Material;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Concerns\GuardsBookingMutations;
use App\Services\Concerns\RequiresPemilik;
use App\Support\Quantity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * M7 Stok bahan: pengurangan otomatis saat Selesai, pengembalian saat dimundurkan, stok masuk, dan peringatan
 * stok menipis (FR-18, FR-19, UC-15). `materials.stock_qty` adalah saldo; `stock_movements` adalah jejaknya.
 *
 * IDEMPOTEN (keputusan S0 #1, FR-18.2 "tidak pernah ganda"): untuk satu pesanan dan satu bahan hanya boleh ada
 * SATU baris `keluar` aktif. Dijaga dua lapis:
 *  1. aplikasi: deductStock/restoreStock berjalan dalam transaksi di bawah kunci baris pesanan (lockBooking),
 *     jadi dua pemanggilan bersamaan diserialkan dan yang kedua melihat baris pertama;
 *  2. basis data: kolom tergenerasi `stock_movements.active_out_key` UNIQUE menolak baris `keluar` aktif kedua.
 * restoreStock tidak menghapus apa pun: baris `keluar` diberi `reversed_at` (jejak tetap utuh, kuncinya bebas
 * lagi untuk Selesai berikutnya) dan baris `kembali` baru dicatat dengan jumlah yang SAMA seperti yang dikurangi,
 * walau takaran layanan sudah diubah di antaranya. Hasil siklus Selesai, mundur, Selesai, mundur: saldo kembali
 * persis seperti semula dan paling banyak satu baris `keluar` aktif per bahan.
 *
 * Urutan kunci selalu: baris pesanan, lalu baris bahan menurut id naik (mencegah deadlock antarpesanan).
 * Saldo diperbarui dengan aritmetika desimal SQL (`stock_qty = stock_qty - 30.00`), bukan dibaca lalu ditulis
 * ulang di PHP, sehingga tidak ada pembulatan float dan tidak ada update hilang.
 *
 * KEPUTUSAN stok tidak cukup: Selesai TIDAK diblokir. Pekerjaan sudah dilakukan di bengkel dan bahan sudah
 * terpakai; catatan stok yang tertinggal tidak boleh menahan Kasir menyelesaikan mobil pelanggan. Saldo boleh
 * menjadi MINUS, galat dicatat di log (`inventory.stock_negative`), dan bahan itu otomatis muncul di
 * lowStockList() (saldo di bawah minimum) sampai Pemilik mencatat stok masuk.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException  addStock oleh selain Pemilik (403)
 *  - ValidationException     jumlah atau catatan stok masuk tidak sah (kunci: qty, note)
 *  - BookingRuleViolation    deductStock untuk pesanan yang belum Selesai (409)
 */
class InventoryService
{
    use GuardsBookingMutations, RequiresPemilik;

    public const NOTE_MAX_LENGTH = 255;

    /**
     * Kurangi stok bahan sesuai takaran layanan pesanan (`service_materials.qty_per_service`), SEKALI per
     * pesanan dan bahan. Dipanggil listener DeductStockOnSelesai di dalam transaksi QueueService::advanceStage.
     *
     * Idempoten: bahan yang sudah punya baris `keluar` aktif dilewati, jadi pemanggilan kedua mengembalikan
     * koleksi kosong dan saldo tidak berubah. Layanan tanpa takaran (atau takaran 0) tidak mengubah apa pun.
     * Pesanan harus sudah Selesai atau Diambil.
     *
     * @param  User|null  $actor  pelaku (dicatat di `created_by`); null untuk proses sistem
     * @return Collection<int, StockMovement> baris `keluar` BARU (relasi `material` sudah berisi saldo terbaru)
     *
     * @throws BookingRuleViolation pesanan belum Selesai, atau sudah tidak ada
     */
    public function deductStock(Booking $booking, ?User $actor = null): Collection
    {
        return DB::transaction(function () use ($booking, $actor): Collection {
            $this->lockBooking($booking);

            if (! in_array($booking->stage, [Stage::Selesai, Stage::Diambil], true)) {
                throw new BookingRuleViolation('Stok hanya dikurangi untuk pesanan yang sudah Selesai.');
            }

            $recipe = DB::table('service_materials')
                ->where('service_id', $booking->service_id)
                ->orderBy('material_id')
                ->pluck('qty_per_service', 'material_id');

            $lines = [];
            foreach ($recipe as $materialId => $qty) {
                $units = Quantity::units($qty);

                if ($units > 0) {
                    $lines[(int) $materialId] = Quantity::fromUnits($units);
                }
            }

            if ($lines === []) {
                return new Collection;
            }

            $materials = $this->lockMaterials(array_keys($lines));

            $alreadyDeducted = StockMovement::query()
                ->where('booking_id', $booking->id)
                ->where('type', StockMovementType::Keluar->value)
                ->whereNull('reversed_at')
                ->whereIn('material_id', array_keys($lines))
                ->pluck('material_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $created = new Collection;

            foreach ($lines as $materialId => $qty) {
                if (in_array($materialId, $alreadyDeducted, true)) {
                    continue;
                }

                $created->push(StockMovement::query()->create([
                    'material_id' => $materialId,
                    'type' => StockMovementType::Keluar,
                    'qty' => $qty,
                    'booking_id' => $booking->id,
                    'created_by' => $actor?->id,
                    'note' => $this->limit('Pemakaian pesanan '.$booking->booking_code),
                ]));

                Material::query()->whereKey($materialId)->decrement('stock_qty', $qty);
            }

            $this->attachFreshMaterials($created, $materials);
            $this->warnIfNegative($created, $booking);

            return $created;
        });
    }

    /**
     * Kembalikan stok yang dikurangi untuk pesanan ini (FR-18.2): tiap baris `keluar` aktif diberi `reversed_at`
     * dan dicatat baris `kembali` dengan jumlah yang sama; saldo bahan ditambah. Dipanggil listener
     * RestoreStockOnRevert saat Kasir memundurkan pesanan dari Selesai.
     *
     * Idempoten: tanpa baris `keluar` aktif (belum pernah dikurangi, atau sudah dikembalikan) tidak melakukan
     * apa pun dan mengembalikan koleksi kosong. Jumlah yang dikembalikan diambil dari baris `keluar`, bukan dari
     * takaran layanan saat ini, jadi hasilnya tetap benar walau takaran diubah setelah Selesai.
     *
     * @param  User|null  $actor  pelaku (dicatat di `created_by`); null untuk proses sistem
     * @param  string|null  $reason  alasan mundur dari Kasir; ikut dicatat di catatan baris `kembali`
     * @return Collection<int, StockMovement> baris `kembali` BARU (relasi `material` sudah berisi saldo terbaru)
     *
     * @throws BookingRuleViolation pesanan sudah tidak ada
     */
    public function restoreStock(Booking $booking, ?User $actor = null, ?string $reason = null): Collection
    {
        return DB::transaction(function () use ($booking, $actor, $reason): Collection {
            $this->lockBooking($booking);

            $active = StockMovement::query()
                ->where('booking_id', $booking->id)
                ->where('type', StockMovementType::Keluar->value)
                ->whereNull('reversed_at')
                ->orderBy('material_id')
                ->get();

            if ($active->isEmpty()) {
                return new Collection;
            }

            $materials = $this->lockMaterials($active->pluck('material_id')->map(fn ($id): int => (int) $id)->all());

            $note = $this->limit('Pesanan '.$booking->booking_code.' dimundurkan dari Selesai'
                .($reason !== null && trim($reason) !== '' ? ': '.trim($reason) : ''));
            $now = now();
            $created = new Collection;

            foreach ($active as $out) {
                $qty = Quantity::fromUnits(Quantity::units($out->qty));

                // reversed_at membebaskan active_out_key (kolom tergenerasi menjadi NULL).
                StockMovement::query()->whereKey($out->id)->update(['reversed_at' => $now]);

                $created->push(StockMovement::query()->create([
                    'material_id' => $out->material_id,
                    'type' => StockMovementType::Kembali,
                    'qty' => $qty,
                    'booking_id' => $booking->id,
                    'created_by' => $actor?->id,
                    'note' => $note,
                ]));

                Material::query()->whereKey($out->material_id)->increment('stock_qty', $qty);
            }

            $this->attachFreshMaterials($created, $materials);

            return $created;
        });
    }

    /**
     * Catat stok masuk (FR-18.1): saldo bahan bertambah dan baris `masuk` mencatat jumlah, pelaku, dan catatan
     * bebas ("Beli di toko X"). Hanya Pemilik.
     *
     * @param  Material|int  $material  bahan, atau id-nya
     * @param  int|float|string  $qty  jumlah > 0, paling banyak dua desimal (titik atau koma), dalam satuan bahan
     * @param  string|null  $note  catatan opsional, paling banyak 255 karakter
     * @return StockMovement baris `masuk` (relasi `material` berisi saldo terbaru)
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException jumlah bukan angka lebih dari 0 (kunci: qty), saldo melebihi kapasitas (qty), catatan terlalu panjang (note)
     */
    public function addStock(Material|int $material, int|float|string $qty, User $actor, ?string $note = null): StockMovement
    {
        $this->requirePemilik($actor, 'Hanya Pemilik yang dapat mencatat stok masuk.');

        $units = Quantity::parse($qty);

        if ($units === null) {
            throw ValidationException::withMessages([
                'qty' => 'Jumlah harus berupa angka tanpa tanda minus, paling banyak dua angka desimal.',
            ]);
        }

        if ($units === 0) {
            throw ValidationException::withMessages(['qty' => 'Jumlah stok masuk harus lebih dari 0.']);
        }

        $clean = $note === null ? '' : (preg_replace('/^\s+|\s+$/u', '', $note) ?? trim($note));

        if (mb_strlen($clean) > self::NOTE_MAX_LENGTH) {
            throw ValidationException::withMessages([
                'note' => 'Catatan maksimal '.self::NOTE_MAX_LENGTH.' karakter.',
            ]);
        }

        $materialId = $material instanceof Material ? $material->getKey() : $material;

        return DB::transaction(function () use ($materialId, $units, $actor, $clean): StockMovement {
            $locked = Material::query()->whereKey($materialId)->lockForUpdate()->firstOrFail();

            if (Quantity::units($locked->stock_qty) + $units > Quantity::MAX_UNITS) {
                throw ValidationException::withMessages([
                    'qty' => 'Jumlah terlalu besar: saldo stok melebihi batas yang dapat disimpan.',
                ]);
            }

            $amount = Quantity::fromUnits($units);

            $movement = StockMovement::query()->create([
                'material_id' => $locked->id,
                'type' => StockMovementType::Masuk,
                'qty' => $amount,
                'created_by' => $actor->id,
                'note' => $clean === '' ? null : $clean,
            ]);

            Material::query()->whereKey($locked->id)->increment('stock_qty', $amount);
            $movement->setRelation('material', $locked->refresh());

            return $movement;
        });
    }

    /**
     * Bahan di bawah batas minimum (FR-19.2, `stock_qty < min_stock`; saldo minus ikut), paling kekurangan
     * dulu, lalu menurut nama. Untuk daftar peringatan Pemilik dan Kasir (S16).
     *
     * @return Collection<int, Material>
     */
    public function lowStockList(): Collection
    {
        return Material::query()
            ->whereColumn('stock_qty', '<', 'min_stock')
            ->orderByRaw('(stock_qty - min_stock) asc')
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    /**
     * Jumlah bahan di bawah minimum: satu kueri COUNT murah untuk lencana navigasi (staff layout `badge`).
     */
    public function lowStockCount(): int
    {
        return Material::query()->whereColumn('stock_qty', '<', 'min_stock')->count();
    }

    /**
     * Jejak stok sebuah bahan, terbaru dulu: stok masuk, pemakaian pesanan, dan pengembalian. Relasi `creator`
     * dan `booking` ikut dimuat (tanpa N+1).
     *
     * @return Collection<int, StockMovement>
     */
    public function movements(Material|int $material, int $limit = 25): Collection
    {
        return StockMovement::query()
            ->with(['creator:id,name', 'booking:id,booking_code'])
            ->where('material_id', $material instanceof Material ? $material->getKey() : $material)
            ->orderByDesc('id')
            ->limit(max(1, min($limit, 500)))
            ->get();
    }

    /**
     * Kunci baris bahan (menurut id naik) dan kembalikan menurut id.
     *
     * @param  list<int>  $ids
     * @return array<int, Material>
     */
    private function lockMaterials(array $ids): array
    {
        sort($ids);

        return Material::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id')
            ->all();
    }

    /**
     * Isi relasi `material` tiap baris dengan saldo terbaru (setelah decrement/increment SQL).
     *
     * @param  Collection<int, StockMovement>  $movements
     * @param  array<int, Material>  $locked
     */
    private function attachFreshMaterials(Collection $movements, array $locked): void
    {
        if ($movements->isEmpty()) {
            return;
        }

        $fresh = Material::query()->whereIn('id', $movements->pluck('material_id')->unique()->all())->get()->keyBy('id');

        foreach ($movements as $movement) {
            $movement->setRelation('material', $fresh->get($movement->material_id) ?? $locked[$movement->material_id] ?? null);
        }
    }

    /**
     * Catat peringatan bila pengurangan membuat saldo minus (Selesai tidak diblokir; lihat keputusan di atas).
     *
     * @param  Collection<int, StockMovement>  $deducted
     */
    private function warnIfNegative(Collection $deducted, Booking $booking): void
    {
        foreach ($deducted as $movement) {
            $material = $movement->material;

            if ($material !== null && Quantity::units($material->stock_qty) < 0) {
                Log::warning('inventory.stock_negative', [
                    'booking_id' => $booking->id,
                    'material_id' => $material->id,
                    'material' => $material->name,
                    'stock_qty' => $material->stock_qty,
                ]);
            }
        }
    }

    private function limit(string $note): string
    {
        return Str::limit($note, self::NOTE_MAX_LENGTH, '');
    }
}
