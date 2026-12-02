<?php

namespace App\Services;

use App\Enums\PhotoType;
use App\Enums\Role;
use App\Enums\Stage;
use App\Events\BookingFinished;
use App\Events\BookingMarkedSelesai;
use App\Events\BookingRevertedFromSelesai;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\StageTransitionNotAllowed;
use App\Models\Booking;
use App\Models\BookingStageLog;
use App\Models\User;
use App\Services\Concerns\GuardsBookingMutations;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * M4 Antrean: tahap pengerjaan, papan antrean harian, riwayat tahap, tugas teknisi,
 * dan penugasan teknisi (FR-06, FR-07, SDD 3.4 dan 3.8).
 *
 * Hak per peran:
 *  - Kasir    : maju satu tahap (semua tahap), mundur satu tahap dengan alasan, tugaskan teknisi,
 *               lihat semua riwayat.
 *  - Teknisi  : maju hanya pesanan miliknya dan hanya ke Dikerjakan atau QC; lihat riwayat pesanan miliknya.
 *  - Pemilik  : hanya baca (riwayat). Tidak mengubah tahap: SRS FR-07.1 dan SDD 3.7 hanya menyebut
 *               Kasir dan Teknisi untuk `PATCH /bookings/{id}/stage`.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - StageTransitionNotAllowed / AuthorizationException   pelaku tidak berhak (403)
 *  - BookingRuleViolation                                 tahap tidak mengizinkan aksi (409)
 *  - ValidationException                                  alasan kosong/terlalu panjang (kunci `reason`),
 *                                                         teknisi tidak valid (kunci `technician_id`)
 */
class QueueService
{
    use GuardsBookingMutations;

    /** Tahap tujuan yang boleh dicapai Teknisi (FR-07.1). */
    private const TECHNICIAN_TARGETS = [Stage::Dikerjakan, Stage::Qc];

    /** Tahap setelah ini teknisi tidak boleh diganti lagi. */
    private const LOCKED_TECHNICIAN_STAGES = [Stage::Selesai, Stage::Diambil, Stage::Batal];

    /**
     * Majukan pesanan SATU tahap: Menunggu > Dikerjakan > QC > Selesai > Diambil (FR-07.1, UC-12).
     * Berjalan dalam transaksi dengan penguncian baris pesanan; menulis `booking_stage_logs`.
     *
     * Saat tahap baru adalah Selesai: event sinkron BookingMarkedSelesai dikirim DI DALAM transaksi
     * (listener stok dan garansi ikut commit/rollback), dan BookingFinished dikirim SETELAH commit
     * (WhatsApp, SDD 3.8 notifyFinished di luar transaksi).
     *
     * $expectedFrom: tahap yang dilihat pengguna di layarnya. Isi bila tersedia, agar klik ganda atau
     * layar basi tidak memajukan dua tahap sekaligus; tahap sudah berbeda berarti BookingRuleViolation.
     *
     * @throws StageTransitionNotAllowed teknisi bukan pemilik tugas (TC-04), teknisi ke Selesai/Diambil (TC-05), atau Pemilik
     * @throws BookingRuleViolation pesanan sudah Diambil/Batal, atau tahap sudah berubah dari $expectedFrom
     */
    public function advanceStage(Booking $booking, User $actor, ?Stage $expectedFrom = null): Booking
    {
        if (! in_array($actor->role, [Role::Kasir, Role::Teknisi], true)) {
            throw new StageTransitionNotAllowed('Pemilik tidak dapat mengubah tahap pesanan. Tahap diubah oleh Kasir atau Teknisi yang ditugaskan.');
        }

        return DB::transaction(function () use ($booking, $actor, $expectedFrom): Booking {
            $this->lockBooking($booking);
            $from = $booking->stage;

            if ($actor->role === Role::Teknisi && ! $this->isAssignedTo($booking, $actor)) {
                throw new StageTransitionNotAllowed('Pesanan ini bukan tugas Anda, sehingga tahapnya tidak dapat diubah.');
            }

            $this->assertStageUnchanged($from, $expectedFrom);

            $to = $from->next();
            if ($to === null) {
                throw new BookingRuleViolation($from === Stage::Batal
                    ? 'Pesanan yang dibatalkan tidak dapat dimajukan.'
                    : 'Pesanan sudah Diambil, tidak ada tahap berikutnya.');
            }

            if ($actor->role === Role::Teknisi && ! in_array($to, self::TECHNICIAN_TARGETS, true)) {
                throw new StageTransitionNotAllowed('Teknisi hanya dapat memajukan sampai tahap QC. Tahap Selesai dan Diambil dilakukan oleh Kasir.');
            }

            $this->transition($booking, $from, $to, $actor, reason: null);

            if ($to === Stage::Selesai) {
                BookingMarkedSelesai::dispatch($booking, $actor);
                BookingFinished::dispatch($booking, $actor);
            }

            return $booking;
        });
    }

    /**
     * Mundurkan pesanan SATU tahap dengan alasan wajib (FR-07.3). Hanya Kasir. Tidak bisa dari
     * Menunggu atau Batal. Bila meninggalkan Selesai, event sinkron BookingRevertedFromSelesai
     * dikirim di dalam transaksi (pengembalian stok S4). Alasan tercatat di stage log.
     *
     * $expectedFrom: lihat advanceStage.
     *
     * @throws StageTransitionNotAllowed pelaku bukan Kasir
     * @throws ValidationException alasan kosong atau lebih dari 255 karakter (kunci: reason)
     * @throws BookingRuleViolation pesanan Menunggu/Batal, atau tahap sudah berubah dari $expectedFrom
     */
    public function rollbackStage(Booking $booking, string $reason, User $actor, ?Stage $expectedFrom = null): Booking
    {
        if ($actor->role !== Role::Kasir) {
            throw new StageTransitionNotAllowed('Hanya Kasir yang dapat memundurkan tahap pesanan.');
        }

        $reason = $this->normalizeReason($reason);

        return DB::transaction(function () use ($booking, $reason, $actor, $expectedFrom): Booking {
            $this->lockBooking($booking);
            $from = $booking->stage;

            $this->assertStageUnchanged($from, $expectedFrom);

            $to = $from->previous();
            if ($to === null) {
                throw new BookingRuleViolation($from === Stage::Batal
                    ? 'Pesanan yang dibatalkan tidak dapat dimundurkan.'
                    : 'Pesanan masih di tahap Menunggu, tidak ada tahap sebelumnya.');
            }

            $this->transition($booking, $from, $to, $actor, $reason);

            if ($from === Stage::Selesai) {
                BookingRevertedFromSelesai::dispatch($booking, $actor, $reason);
            }

            return $booking;
        });
    }

    /**
     * Tugaskan (atau batalkan penugasan dengan null) teknisi pada pesanan (temuan SDD #2,
     * `PATCH /bookings/{id}/technician`). Hanya Kasir. Teknisi harus pengguna AKTIF berperan teknisi.
     * Tidak boleh setelah pesanan Selesai, Diambil, atau Batal. Bukan perubahan tahap, jadi tidak
     * menulis stage log (hanya jejak di log aplikasi).
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation pesanan sudah Selesai/Diambil/Batal
     * @throws ValidationException teknisi tidak ada, nonaktif, atau bukan teknisi (kunci: technician_id)
     */
    public function assignTechnician(Booking $booking, ?int $technicianId, User $actor): Booking
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException('Hanya Kasir yang dapat menugaskan teknisi.');
        }

        return DB::transaction(function () use ($booking, $technicianId, $actor): Booking {
            $this->lockBooking($booking);

            if (in_array($booking->stage, self::LOCKED_TECHNICIAN_STAGES, true)) {
                throw new BookingRuleViolation('Teknisi tidak dapat diubah setelah pesanan Selesai, Diambil, atau Batal.');
            }

            $technician = null;
            if ($technicianId !== null) {
                $technician = User::query()
                    ->whereKey($technicianId)
                    ->where('role', Role::Teknisi->value)
                    ->where('is_active', true)
                    ->first();

                if ($technician === null) {
                    throw ValidationException::withMessages([
                        'technician_id' => 'Pilih teknisi yang aktif.',
                    ]);
                }
            }

            $previousId = $booking->technician_id === null ? null : (int) $booking->technician_id;

            if ($previousId === $technician?->id) {
                return $booking->setRelation('technician', $technician);
            }

            $booking->update(['technician_id' => $technician?->id]);
            $booking->setRelation('technician', $technician);

            Log::info('booking.technician_assigned', [
                'booking_id' => $booking->id,
                'from_technician_id' => $previousId,
                'to_technician_id' => $technician?->id,
                'actor_id' => $actor->id,
            ]);

            return $booking;
        });
    }

    /**
     * Apakah pesanan Terlambat: tahap Menunggu/Dikerjakan/QC dan $now (bawaan sekarang) lewat dari
     * `end_at` (FR-06.2, SDD 3.4). Tepat pada `end_at` BELUM terlambat. Dihitung saat dibaca, tidak disimpan.
     */
    public function isLate(Booking $booking, ?CarbonInterface $now = null): bool
    {
        if (! $booking->stage->isOpen()) {
            return false;
        }

        return CarbonImmutable::instance($now ?? now())->greaterThan($booking->end_at);
    }

    /**
     * Papan antrean satu hari (S6, FR-06.1): pesanan dengan `start_at` pada tanggal lokal itu
     * (bawaan hari ini, Asia/Jakarta), tanpa yang Batal, urut jam mulai lalu area.
     *
     * Eager load: customer, vehicle, service, workArea, technician. Setiap baris membawa atribut
     * dinamis `is_late` (bool, dihitung, tidak tersimpan) agar aman diserialisasi ke JSON polling.
     *
     * @return Collection<int, Booking>
     */
    public function todayBoard(?CarbonInterface $date = null): Collection
    {
        [$from, $to] = $this->dayRange($date);
        $now = CarbonImmutable::instance(now());

        $board = Booking::query()
            ->where('start_at', '>=', $from)
            ->where('start_at', '<', $to)
            ->where('stage', '!=', Stage::Batal->value)
            ->with(['customer', 'vehicle', 'service', 'workArea', 'technician'])
            ->orderBy('start_at')
            ->orderBy('work_area_id')
            ->orderBy('id')
            ->get();

        foreach ($board as $booking) {
            $this->setComputed($booking, 'is_late', $this->isLate($booking, $now));
        }

        return $board;
    }

    /**
     * Ringkasan bilah atas S6: jumlah pesanan per tahap pada tanggal itu (tanpa Batal) ditambah
     * jumlah Terlambat. Definisi Terlambat identik dengan isLate().
     *
     * @return array{menunggu: int, dikerjakan: int, qc: int, selesai: int, diambil: int, late: int, total: int}
     */
    public function stageCounts(?CarbonInterface $date = null): array
    {
        [$from, $to] = $this->dayRange($date);
        $nowString = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE)->format('Y-m-d H:i:s');
        $openStages = array_values(array_map(
            static fn (Stage $stage): string => $stage->value,
            array_filter(Stage::flow(), static fn (Stage $stage): bool => $stage->isOpen()),
        ));

        $rows = Booking::query()
            ->selectRaw(
                'stage, COUNT(*) AS total, SUM(CASE WHEN stage IN (?, ?, ?) AND end_at < ? THEN 1 ELSE 0 END) AS late',
                [...$openStages, $nowString],
            )
            ->where('start_at', '>=', $from)
            ->where('start_at', '<', $to)
            ->where('stage', '!=', Stage::Batal->value)
            ->groupBy('stage')
            ->get();

        $counts = [
            Stage::Menunggu->value => 0,
            Stage::Dikerjakan->value => 0,
            Stage::Qc->value => 0,
            Stage::Selesai->value => 0,
            Stage::Diambil->value => 0,
            'late' => 0,
            'total' => 0,
        ];

        foreach ($rows as $row) {
            $stage = $row->getRawOriginal('stage');
            $counts[$stage] = (int) $row->getAttribute('total');
            $counts['late'] += (int) $row->getAttribute('late');
            $counts['total'] += (int) $row->getAttribute('total');
        }

        return $counts;
    }

    /**
     * Riwayat tahap pesanan, urut waktu naik, dengan `changedBy` (null untuk pesanan online yang dibuat
     * pelanggan). Kasir dan Pemilik melihat semua; Teknisi hanya pesanan miliknya (FR-07.2).
     *
     * @return Collection<int, BookingStageLog>
     *
     * @throws AuthorizationException teknisi membuka riwayat pesanan milik orang lain
     */
    public function history(Booking $booking, User $actor): Collection
    {
        if ($actor->role === Role::Teknisi && ! $this->isAssignedTo($booking, $actor)) {
            throw new AuthorizationException('Anda hanya dapat melihat riwayat tahap pesanan milik Anda.');
        }

        return BookingStageLog::query()
            ->where('booking_id', $booking->id)
            ->with('changedBy')
            ->orderBy('changed_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Tugas teknisi pada satu hari (S7, FR-07): pesanan yang ditugaskan kepadanya, tanpa yang Batal,
     * urut jam mulai. Eager load: customer, vehicle, service, workArea. Atribut dinamis per baris:
     * `is_late`, `has_before_photo`, `has_after_photo` (bool; peringatan foto UC-13 dan kartu S7).
     *
     * @return Collection<int, Booking>
     */
    public function tasksFor(User $technician, ?CarbonInterface $date = null): Collection
    {
        [$from, $to] = $this->dayRange($date);
        $now = CarbonImmutable::instance(now());

        $tasks = Booking::query()
            ->where('technician_id', $technician->id)
            ->where('start_at', '>=', $from)
            ->where('start_at', '<', $to)
            ->where('stage', '!=', Stage::Batal->value)
            ->with(['customer', 'vehicle', 'service', 'workArea'])
            ->withExists([
                'photos as has_before_photo' => fn ($query) => $query->where('type', PhotoType::Sebelum->value),
                'photos as has_after_photo' => fn ($query) => $query->where('type', PhotoType::Sesudah->value),
            ])
            ->orderBy('start_at')
            ->orderBy('id')
            ->get();

        foreach ($tasks as $booking) {
            $this->setComputed($booking, 'is_late', $this->isLate($booking, $now));
            $this->setComputed($booking, 'has_before_photo', (bool) $booking->getAttribute('has_before_photo'));
            $this->setComputed($booking, 'has_after_photo', (bool) $booking->getAttribute('has_after_photo'));
        }

        return $tasks;
    }

    /**
     * Ubah tahap, simpan, dan catat stage log. Dipanggil di dalam transaksi setelah baris dikunci.
     */
    private function transition(Booking $booking, Stage $from, Stage $to, User $actor, ?string $reason): void
    {
        $booking->update(['stage' => $to]);

        BookingStageLog::query()->create([
            'booking_id' => $booking->id,
            'from_stage' => $from,
            'to_stage' => $to,
            'changed_by' => $actor->id,
            'reason' => $reason,
            'changed_at' => now(),
        ]);
    }

    private function isAssignedTo(Booking $booking, User $technician): bool
    {
        return $booking->technician_id !== null && (int) $booking->technician_id === $technician->id;
    }

    /**
     * @throws BookingRuleViolation
     */
    private function assertStageUnchanged(Stage $current, ?Stage $expected): void
    {
        if ($expected !== null && $current !== $expected) {
            throw new BookingRuleViolation(
                "Tahap pesanan sudah berubah menjadi {$current->label()}. Muat ulang halaman lalu coba lagi."
            );
        }
    }

    /**
     * Awal dan akhir (eksklusif) hari lokal Asia/Jakarta sebagai string DATETIME untuk query `start_at`.
     *
     * @return array{0: string, 1: string}
     */
    private function dayRange(?CarbonInterface $date): array
    {
        $day = CarbonImmutable::instance($date ?? now())->setTimezone(TimeHelper::TIMEZONE)->startOfDay();

        return [$day->format('Y-m-d H:i:s'), $day->addDay()->format('Y-m-d H:i:s')];
    }

    /**
     * Pasang atribut hasil hitung pada model tanpa menandainya "kotor", sehingga save()/update()
     * pada model papan tidak mencoba menulis kolom yang tidak ada.
     */
    private function setComputed(Booking $booking, string $attribute, bool $value): void
    {
        $booking->setAttribute($attribute, $value);
        $booking->syncOriginalAttribute($attribute);
        $booking->mergeCasts([$attribute => 'boolean']);
    }
}
