<?php

namespace App\Services;

use App\Exceptions\MasterDataRuleViolation;
use App\Models\Booking;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\Concerns\AttachesComputedAttributes;
use App\Services\Concerns\RequiresPemilik;
use App\Support\IndonesianDate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Area kerja untuk layar S19 Pengaturan (SRS 2.6, FR-02.3): tambah, ganti nama, aktif/nonaktif. Hanya Pemilik.
 * Area tidak dihapus karena pesanan dan slot lama menunjuk kepadanya; mematikan area adalah "menonaktifkan".
 *
 * ATURAN agar pesanan yang sudah ada tidak rusak:
 *  - Area yang masih dipakai pesanan MENDATANG (Menunggu, Dikerjakan, QC; mulai hari ini atau sesudahnya) tidak
 *    dapat dinonaktifkan. Pesan menyebut jumlah pesanan dan yang terdekat; Kasir memindahkannya dulu (moveArea).
 *  - Minimal satu area aktif harus tersisa, kalau tidak pelanggan tidak bisa memesan sama sekali.
 *  - Nama area unik (tanpa membedakan huruf besar/kecil) dan paling banyak 20 karakter.
 * Pemeriksaan berjalan di bawah kunci seluruh baris `work_areas` (urut id), urutan yang sama dengan
 * BookingService::lockActiveAreas, sehingga pemesanan yang bersamaan tidak menyelip ke area yang sedang dimatikan.
 * Mengganti nama aman: pesanan menunjuk id area, bukan namanya.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException   pelaku bukan Pemilik (403)
 *  - ValidationException      nama kosong, terlalu panjang, atau sudah dipakai (kunci: name)
 *  - MasterDataRuleViolation  menonaktifkan area yang masih dipakai atau area aktif terakhir (409)
 */
class WorkAreaService
{
    use AttachesComputedAttributes, RequiresPemilik;

    public const NAME_MAX_LENGTH = 20;

    public const ACTIVE_COUNT_CACHE_KEY = 'work_areas.active_count';

    public const CACHE_TTL_SECONDS = 3600;

    private const DENIED = 'Hanya Pemilik yang dapat mengelola area kerja.';

    /**
     * Jumlah area kerja aktif yang di-cache untuk beranda publik (T-502, NFR-03).
     */
    public function cachedActiveCount(): int
    {
        return (int) Cache::remember(
            self::ACTIVE_COUNT_CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            static fn (): int => WorkArea::query()->where('is_active', true)->count(),
        );
    }

    public function forgetCache(): void
    {
        Cache::forget(self::ACTIVE_COUNT_CACHE_KEY);
    }

    /**
     * Semua area (urut id) untuk S19. Tiap model membawa atribut hasil hitung:
     *  - upcoming_bookings   jumlah pesanan mendatang di area ini (int)
     *  - deactivation_block  alasan tombol "Nonaktifkan" tidak boleh (string) atau null bila boleh / sudah nonaktif
     * Dua kueri tetap untuk berapa pun jumlah area.
     *
     * @return Collection<int, WorkArea>
     */
    public function list(): Collection
    {
        $areas = WorkArea::query()->orderBy('id')->get();

        $upcoming = Booking::query()
            ->upcomingOpen()
            ->orderBy('start_at')
            ->orderBy('id')
            ->get(['id', 'booking_code', 'work_area_id', 'start_at', 'end_at'])
            ->groupBy('work_area_id');

        $activeCount = $areas->where('is_active', true)->count();

        foreach ($areas as $area) {
            $bookings = $upcoming->get($area->id, new Collection);

            $this->attachComputed($area, 'upcoming_bookings', $bookings->count(), 'integer');
            $this->attachComputed($area, 'deactivation_block', $area->is_active
                ? $this->blockReason($area, $activeCount, $bookings->count(), $bookings->first())
                : null);
        }

        return $areas;
    }

    /**
     * Tambah area kerja baru (langsung aktif, dan langsung ikut kapasitas pemesanan).
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException nama tidak sah (kunci: name)
     */
    public function create(string $name, User $actor): WorkArea
    {
        $this->requirePemilik($actor, self::DENIED);

        $clean = $this->validName($name, null);

        $area = WorkArea::query()->create(['name' => $clean, 'is_active' => true]);
        $this->forgetCache();

        return $area;
    }

    /**
     * Ganti nama area (mis. "A3" menjadi "Bay 3").
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException nama tidak sah (kunci: name)
     */
    public function rename(WorkArea $area, string $name, User $actor): WorkArea
    {
        $this->requirePemilik($actor, self::DENIED);

        $clean = $this->validName($name, $area);

        $area->forceFill(['name' => $clean])->save();
        $this->forgetCache();

        return $area->refresh();
    }

    /**
     * Aktifkan atau nonaktifkan area. Mengaktifkan selalu boleh. Idempoten.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws MasterDataRuleViolation menonaktifkan area yang masih dipakai pesanan mendatang atau area aktif terakhir
     */
    public function setActive(WorkArea $area, bool $active, User $actor): WorkArea
    {
        $this->requirePemilik($actor, self::DENIED);

        $updated = DB::transaction(function () use ($area, $active): WorkArea {
            // Kunci semua area (urut id) seperti BookingService::lockActiveAreas.
            $locked = WorkArea::query()->orderBy('id')->lockForUpdate()->get();
            $current = $locked->firstWhere('id', $area->getKey());

            if ($current === null) {
                throw new MasterDataRuleViolation('Area kerja tidak ditemukan atau sudah dihapus.');
            }

            $area->setRawAttributes($current->getAttributes(), true);

            if ($area->is_active === $active) {
                return $area;
            }

            if (! $active) {
                $reason = $this->blockReason($area, $locked->where('is_active', true)->count());

                if ($reason !== null) {
                    throw new MasterDataRuleViolation($reason);
                }
            }

            $area->forceFill(['is_active' => $active])->save();

            return $area;
        });

        $this->forgetCache();

        return $updated;
    }

    /**
     * Alasan area TIDAK boleh dinonaktifkan (untuk tombol nonaktif yang disertai alasan), atau null bila boleh.
     * Pemeriksaan murni: tidak mengubah data.
     */
    public function deactivationBlock(WorkArea $area): ?string
    {
        if (! $area->is_active) {
            return null;
        }

        return $this->blockReason($area, WorkArea::query()->where('is_active', true)->count());
    }

    /**
     * @param  int|null  $upcomingCount  jumlah pesanan mendatang di area (null = hitung sendiri)
     * @param  Booking|null  $next  pesanan mendatang terdekat di area (hanya dipakai bila $upcomingCount diberikan)
     */
    private function blockReason(WorkArea $area, int $activeCount, ?int $upcomingCount = null, ?Booking $next = null): ?string
    {
        if ($activeCount <= 1) {
            return 'Minimal satu area kerja harus aktif supaya pelanggan masih bisa memesan.';
        }

        if ($upcomingCount === null) {
            $query = Booking::query()->upcomingOpen()->where('work_area_id', $area->id);
            $upcomingCount = (clone $query)->count();
            $next = $upcomingCount > 0 ? $query->orderBy('start_at')->orderBy('id')->first() : null;
        }

        if ($upcomingCount === 0 || $next === null) {
            return null;
        }

        return 'Area '.$area->name.' masih dipakai '.$upcomingCount.' pesanan mendatang (terdekat: '.$next->booking_code.', '
            .IndonesianDate::slotLabel($next->start_at, $next->end_at).'). Pindahkan pesanan itu ke area lain lebih dulu.';
    }

    /**
     * @throws ValidationException
     */
    private function validName(string $name, ?WorkArea $except): string
    {
        $clean = preg_replace('/^\s+|\s+$/u', '', $name) ?? trim($name);

        if ($clean === '') {
            throw ValidationException::withMessages(['name' => 'Nama area wajib diisi.']);
        }

        if (mb_strlen($clean) > self::NAME_MAX_LENGTH) {
            throw ValidationException::withMessages(['name' => 'Nama area maksimal '.self::NAME_MAX_LENGTH.' karakter.']);
        }

        $taken = WorkArea::query()
            ->where('name', $clean)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'Nama area sudah dipakai area lain.']);
        }

        return $clean;
    }
}
