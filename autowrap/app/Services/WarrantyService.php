<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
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
 * M6 Garansi: pembuatan garansi dan pengingat saat pesanan Selesai, masa berlaku, dan keluhan
 * (FR-15, FR-16, UC-11). Dipanggil oleh listener BookingMarkedSelesai (sinkron, di dalam transaksi
 * QueueService::advanceStage) dan BookingRevertedFromSelesai.
 *
 * Aturan tanggal (SDD 3.8): garansi berlaku `warranty_days` hari mulai hari Selesai; `end_date` =
 * start + warranty_days dan MASIH berlaku pada hari `end_date` itu sendiri ("Kedaluwarsa" bila hari ini
 * lewat dari end_date). Pengingat jatuh tempo `reminder_interval_days` hari setelah hari Selesai.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - ValidationException    keluhan kosong atau terlalu panjang (kunci `complaint`), catatan terlalu panjang (`handling_note`)
 *  - AuthorizationException pelaku bukan Kasir (403)
 */
class WarrantyService
{
    use GuardsBookingMutations;

    public const COMPLAINT_MAX_LENGTH = 2000;

    public const NOTE_MAX_LENGTH = 2000;

    /**
     * Buat garansi dan pengingat untuk pesanan yang baru Selesai. IDEMPOTEN: dipanggil berulang tidak
     * menggandakan baris (satu garansi per pesanan lewat UNIQUE booking_id; satu pengingat per pesanan
     * diperiksa di sini di bawah kunci baris pesanan).
     *
     *  - layanan `warranty_days` > 0         garansi (start = hari ini, end = hari ini + warranty_days)
     *  - layanan `reminder_interval_days` > 0  pengingat berstatus Menunggu jatuh tempo hari ini + interval
     *
     * Garansi atau pengingat yang sudah ada dibiarkan apa adanya (tanggalnya tidak digeser). Pemanggil
     * menjamin pesanan sudah Selesai; metode ini tidak memeriksa tahap.
     *
     * @param  CarbonInterface|null  $on  hari Selesai; bawaan hari ini (Asia/Jakarta)
     * @return Warranty|null garansi pesanan (baru atau yang sudah ada); null bila layanan tanpa garansi
     */
    public function createForBooking(Booking $booking, ?CarbonInterface $on = null): ?Warranty
    {
        return DB::transaction(function () use ($booking, $on): ?Warranty {
            $this->lockBooking($booking);

            $service = $booking->service()->firstOrFail();
            $start = $this->day($on);
            $warranty = null;

            if ($service->warranty_days > 0) {
                $warranty = Warranty::query()->where('booking_id', $booking->id)->first()
                    ?? Warranty::query()->create([
                        'booking_id' => $booking->id,
                        'start_date' => $start->toDateString(),
                        'end_date' => $start->addDays($service->warranty_days)->toDateString(),
                    ]);
            }

            if (($service->reminder_interval_days ?? 0) > 0
                && ! Reminder::query()->where('booking_id', $booking->id)->exists()) {
                Reminder::query()->create([
                    'booking_id' => $booking->id,
                    'due_date' => $start->addDays($service->reminder_interval_days)->toDateString(),
                    'status' => ReminderStatus::Menunggu,
                ]);
            }

            return $warranty;
        });
    }

    /**
     * Cabut garansi dan pengingat saat pesanan keluar dari Selesai (Kasir memundurkan ke QC, FR-07.3).
     * Garansi mulai berlaku saat pekerjaan benar-benar selesai, jadi mundur berarti belum mulai; Selesai
     * berikutnya membuat garansi baru dengan tanggal baru (createForBooking).
     *
     *  - Garansi yang SUDAH punya keluhan tidak dihapus (catatan pelanggan tidak boleh hilang otomatis);
     *    ia tetap dengan tanggal semula dan tidak digeser oleh Selesai berikutnya.
     *  - Pengingat berstatus Menunggu dihapus; yang sudah Terkirim atau Dilewati adalah riwayat dan dibiarkan.
     *
     * Idempoten: tanpa garansi atau pengingat, tidak melakukan apa pun.
     */
    public function removeForBooking(Booking $booking): void
    {
        DB::transaction(function () use ($booking): void {
            $this->lockBooking($booking);

            $warranty = Warranty::query()->where('booking_id', $booking->id)->first();

            if ($warranty !== null) {
                if ($warranty->claims()->exists()) {
                    Log::info('warranty.kept_on_revert', ['booking_id' => $booking->id, 'warranty_id' => $warranty->id]);
                } else {
                    $warranty->delete();
                }
            }

            Reminder::query()
                ->where('booking_id', $booking->id)
                ->where('status', ReminderStatus::Menunggu->value)
                ->delete();
        });
    }

    /**
     * Garansi sudah lewat masa berlaku (UC-11 "Kedaluwarsa"): hari ini LEBIH DARI end_date. Pada hari
     * end_date garansi masih berlaku.
     */
    public function isExpired(Warranty $warranty, ?CarbonInterface $today = null): bool
    {
        return $this->day($today)->toDateString() > $warranty->end_date->toDateString();
    }

    /**
     * Catat keluhan pelanggan atas garansi (FR-15.2). Status awal Baru. Keluhan boleh dicatat juga pada
     * garansi yang sudah Kedaluwarsa (tanda "Kedaluwarsa" hanya informasi; Kasir yang memutuskan penanganannya).
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws ValidationException keluhan kosong atau lebih dari 2000 karakter (kunci: complaint)
     */
    public function addClaim(Warranty $warranty, string $complaint, User $actor): WarrantyClaim
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mencatat keluhan garansi.');

        $text = $this->cleanText($complaint);

        if ($text === '') {
            throw ValidationException::withMessages(['complaint' => 'Tulis keluhan pelanggan agar tercatat.']);
        }

        if (mb_strlen($text) > self::COMPLAINT_MAX_LENGTH) {
            throw ValidationException::withMessages([
                'complaint' => 'Keluhan maksimal '.self::COMPLAINT_MAX_LENGTH.' karakter.',
            ]);
        }

        /** @var WarrantyClaim $claim */
        $claim = $warranty->claims()->create([
            'complaint' => $text,
            'status' => ClaimStatus::Baru,
        ]);

        return $claim;
    }

    /**
     * Ubah status penanganan keluhan (Baru, Diproses, Selesai) dan catatan penanganan (S14). Status boleh
     * berpindah ke mana saja (Kasir dapat membuka kembali keluhan). Catatan kosong menghapus catatan.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws ValidationException catatan lebih dari 2000 karakter (kunci: handling_note)
     */
    public function updateClaim(WarrantyClaim $claim, ClaimStatus $status, ?string $handlingNote, User $actor): WarrantyClaim
    {
        $this->requireKasir($actor, 'Hanya Kasir yang dapat mengubah status keluhan garansi.');

        $note = $handlingNote === null ? '' : $this->cleanText($handlingNote);

        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw ValidationException::withMessages([
                'handling_note' => 'Catatan penanganan maksimal '.self::NOTE_MAX_LENGTH.' karakter.',
            ]);
        }

        $claim->update([
            'status' => $status,
            'handling_note' => $note === '' ? null : $note,
        ]);

        return $claim;
    }

    /**
     * Daftar garansi untuk S14: plat, layanan, berlaku sampai, dan label Aktif/Kedaluwarsa. Terbaru dulu.
     * Eager load: booking.vehicle, booking.service, booking.customer, claims. Tiap baris membawa atribut
     * dinamis `is_expired` (bool).
     *
     * @param  string|null  $search  plat, nama, atau nomor WhatsApp pelanggan; kosong = semua
     * @param  bool|null  $expired  false hanya yang Aktif, true hanya yang Kedaluwarsa, null semua
     * @return Collection<int, Warranty>
     */
    public function listWarranties(?string $search = null, ?bool $expired = null, ?CarbonInterface $today = null, int $limit = 100): Collection
    {
        $todayString = $this->day($today)->toDateString();
        $term = trim((string) $search);

        $warranties = Warranty::query()
            ->with(['booking.vehicle', 'booking.service', 'booking.customer', 'claims'])
            ->when($expired === false, fn ($query) => $query->whereDate('end_date', '>=', $todayString))
            ->when($expired === true, fn ($query) => $query->whereDate('end_date', '<', $todayString))
            ->when($term !== '', function ($query) use ($term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $compactPlate = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], preg_replace('/[\s-]+/', '', $term) ?? $term).'%';
                $digits = preg_match('/^[\d\s+().-]+$/', $term) === 1 ? (preg_replace('/\D+/', '', $term) ?? '') : '';

                $query->whereHas('booking', function ($booking) use ($like, $compactPlate, $digits) {
                    $booking->where(function ($inner) use ($like, $compactPlate, $digits) {
                        $inner->whereHas('vehicle', fn ($vehicle) => $vehicle->whereRaw("REPLACE(plate_number, ' ', '') LIKE ?", [$compactPlate]))
                            ->orWhereHas('customer', function ($customer) use ($like, $digits) {
                                $customer->where('name', 'like', $like);

                                if (strlen($digits) >= 3) {
                                    $needle = str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
                                    $customer->orWhere('whatsapp', 'like', '%'.$needle.'%');
                                }
                            });
                    });
                });
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        foreach ($warranties as $warranty) {
            $warranty->setAttribute('is_expired', $this->isExpired($warranty, $today));
            $warranty->syncOriginalAttribute('is_expired');
            $warranty->mergeCasts(['is_expired' => 'boolean']);
        }

        return $warranties;
    }

    private function requireKasir(User $actor, string $message): void
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException($message);
        }
    }

    /**
     * Awal hari (Asia/Jakarta) dari $on, bawaan hari ini.
     */
    private function day(?CarbonInterface $on): CarbonImmutable
    {
        return CarbonImmutable::instance($on ?? now())->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
    }

    private function cleanText(string $text): string
    {
        return preg_replace('/^\s+|\s+$/u', '', $text) ?? trim($text);
    }
}
