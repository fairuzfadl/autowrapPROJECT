<?php

namespace App\Services;

use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * M6 Pelanggan: pencarian/pembuatan otomatis pelanggan dan kendaraan (FR-14.2), pencarian dan profil
 * (FR-14.1, FR-14.3), serta anonimisasi (NFR-07).
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException anonymize() oleh selain Pemilik (403)
 */
class CustomerService
{
    /** Nama pengganti pelanggan yang dianonimkan. */
    public const ANONYMIZED_NAME = 'Dihapus';

    /**
     * Normalisasi nomor WhatsApp ke format Indonesia `62...` (hanya digit).
     * Contoh: "0812-3456-7890" -> "6281234567890", "+62 812 3456 7890" -> "6281234567890".
     */
    public static function normalizeWhatsapp(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', trim($raw)) ?? '';

        if ($digits === '') {
            throw new InvalidArgumentException('Nomor WhatsApp tidak boleh kosong.');
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }

    /**
     * Normalisasi plat nomor: huruf kapital, tanpa spasi berlebih di tepi/tengah.
     * Contoh: " d  1234  abc " -> "D 1234 ABC".
     */
    public static function normalizePlate(string $raw): string
    {
        $cleaned = preg_replace('/\s+/', ' ', strtoupper(trim($raw))) ?? '';

        if ($cleaned === '') {
            throw new InvalidArgumentException('Plat nomor tidak boleh kosong.');
        }

        return $cleaned;
    }

    /**
     * Cari atau buat pelanggan (berdasarkan WhatsApp ternormalisasi) dan kendaraan (berdasarkan plat).
     * Tidak membuat duplikat pelanggan maupun duplikat plat nomor (FR-14.2).
     *
     * @return array{customer: Customer, vehicle: Vehicle}
     */
    public function findOrCreate(
        string $name,
        string $whatsapp,
        string $plate,
        bool $consentData = false,
        bool $consentReminder = false,
    ): array {
        $normalizedWa = self::normalizeWhatsapp($whatsapp);
        $normalizedPlate = self::normalizePlate($plate);
        $trimmedName = trim($name);

        $customer = Customer::query()->where('whatsapp', $normalizedWa)->first();

        if ($customer === null) {
            $customer = Customer::query()->create([
                'name' => $trimmedName !== '' ? $trimmedName : 'Pelanggan',
                'whatsapp' => $normalizedWa,
                'consent_data' => $consentData,
                'consent_reminder' => $consentReminder,
            ]);
        } else {
            $updates = [];

            if ($trimmedName !== '' && $customer->deleted_at === null && $customer->name === 'Pelanggan') {
                $updates['name'] = $trimmedName;
            }

            if ($consentData && ! $customer->consent_data) {
                $updates['consent_data'] = true;
            }

            if ($consentReminder && ! $customer->consent_reminder) {
                $updates['consent_reminder'] = true;
            }

            if ($updates !== []) {
                $customer->update($updates);
            }
        }

        $vehicle = Vehicle::query()->where('plate_number', $normalizedPlate)->first();

        if ($vehicle === null) {
            $vehicle = Vehicle::query()->create([
                'customer_id' => $customer->id,
                'plate_number' => $normalizedPlate,
            ]);
        }

        return [
            'customer' => $customer,
            'vehicle' => $vehicle,
        ];
    }

    /**
     * Cari pelanggan berdasarkan nama, nomor WhatsApp, atau plat nomor kendaraan (FR-14.1, S13).
     *
     *  - nama: potongan nama, tidak peka huruf besar/kecil
     *  - WhatsApp: potongan digit (3 digit atau lebih) bila isiannya hanya angka dan tanda baca nomor; awalan 0 dibaca
     *    sebagai 62, jadi "0812-3456" cocok dengan 62812...
     *  - plat: potongan plat tanpa memperhatikan spasi, tanda hubung, dan huruf besar/kecil ("d1234abc" cocok "D 1234 ABC")
     *
     * Pelanggan yang datanya sudah dianonimkan tidak ikut. $term kosong mengembalikan pelanggan terbaru
     * (daftar awal S13). Eager load: vehicles. Tiap baris membawa `bookings_count` dan `last_visit_at`
     * (jam mulai pesanan terakhir, null bila belum ada pesanan).
     *
     * @return Collection<int, Customer>
     */
    public function search(string $term = '', int $limit = 25): Collection
    {
        $term = trim($term);

        $query = Customer::query()
            ->whereNull('deleted_at')
            ->with(['vehicles' => fn ($vehicles) => $vehicles->orderBy('id')])
            ->withCount('bookings')
            ->withMax('bookings as last_visit_at', 'start_at');

        if ($term === '') {
            return $query->orderByDesc('id')->limit($limit)->get();
        }

        $like = '%'.self::escapeLike($term).'%';
        $plate = '%'.self::escapeLike(strtoupper(preg_replace('/[\s-]+/', '', $term) ?? $term)).'%';

        // Nomor WhatsApp hanya dicari bila isiannya tampak seperti nomor (digit, spasi, +, -, titik, kurung);
        // plat seperti "D 1234 AB" tidak boleh menjaring nomor telepon yang kebetulan memuat 1234.
        $digits = preg_match('/^[\d\s+().-]+$/', $term) === 1 ? (preg_replace('/\D+/', '', $term) ?? '') : '';

        $query->where(function ($match) use ($like, $plate, $digits) {
            $match->where('name', 'like', $like);

            if (strlen($digits) >= 3) {
                $needle = str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
                $match->orWhere('whatsapp', 'like', '%'.$needle.'%');
            }

            $match->orWhereHas('vehicles', fn ($vehicles) => $vehicles->whereRaw("REPLACE(plate_number, ' ', '') LIKE ?", [$plate]));
        });

        return $query->orderBy('name')->orderBy('id')->limit($limit)->get();
    }

    /**
     * Profil pelanggan untuk S13: kendaraan dan riwayat pesanan (FR-14.3, UC-11), terbaru dulu.
     *
     * Muatan pada $customer: vehicles, dan bookings (urut jam mulai menurun) beserta service, vehicle,
     * invoice, warranty dengan claims. Pesanan Batal ikut dengan `stage` Batal; tampilan memutuskan cara menampilkannya.
     * Garansi aktif dinilai per baris lewat WarrantyService::isExpired.
     */
    public function profile(Customer $customer): Customer
    {
        return $customer->load([
            'vehicles' => fn ($vehicles) => $vehicles->orderBy('id'),
            'bookings' => fn ($bookings) => $bookings
                ->orderByDesc('start_at')
                ->orderByDesc('id')
                ->with(['service', 'vehicle', 'invoice', 'warranty.claims']),
        ]);
    }

    /**
     * Anonimisasi data pribadi pelanggan atas permintaan (NFR-07, UU PDP, temuan SDD #8). Hanya Pemilik.
     *
     * TIDAK DAPAT DIBATALKAN: nilai asli ditimpa dan tidak disimpan di tempat lain (salinan lama hanya ada di
     * cadangan basis data yang berputar 14 hari).
     *
     *  - pelanggan: nama "Dihapus", WhatsApp "x{id}" (tidak valid sebagai nomor, tetap unik), kedua persetujuan
     *    dicabut, `deleted_at` diisi
     *  - kendaraan milik pelanggan: plat menjadi "X-{id}" dan model mobil dikosongkan (plat dapat mengidentifikasi
     *    pemilik); pelanggan yang datang lagi dengan plat yang sama diperlakukan sebagai pelanggan baru
     *  - pengingat berstatus Menunggu milik pelanggan menjadi Dilewati
     *
     * Pesanan, nota, pembayaran, garansi, dan catatan pesan TIDAK diubah, sehingga laporan keuangan dan agregat
     * tetap utuh (tabel `customers` sengaja tanpa SoftDeletes). IDEMPOTEN: pelanggan yang sudah dianonimkan
     * dibiarkan, tanpa galat dan tanpa mengubah `deleted_at` semula.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     */
    public function anonymize(Customer $customer, User $actor): Customer
    {
        if ($actor->role !== Role::Pemilik) {
            throw new AuthorizationException('Hanya Pemilik yang dapat menghapus data pribadi pelanggan.');
        }

        return DB::transaction(function () use ($customer, $actor): Customer {
            /** @var Customer $locked */
            $locked = Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->deleted_at === null) {
                $locked->update([
                    'name' => self::ANONYMIZED_NAME,
                    'whatsapp' => 'x'.$locked->id,
                    'consent_data' => false,
                    'consent_reminder' => false,
                    'deleted_at' => now(),
                ]);

                Vehicle::query()->where('customer_id', $locked->id)->get()->each(
                    fn (Vehicle $vehicle) => $vehicle->update([
                        'plate_number' => 'X-'.$vehicle->id,
                        'car_model' => null,
                    ])
                );

                Reminder::query()
                    ->where('status', ReminderStatus::Menunggu->value)
                    ->whereIn('booking_id', Booking::query()->where('customer_id', $locked->id)->select('id'))
                    ->update(['status' => ReminderStatus::Dilewati->value]);

                // Tanpa nama, nomor, atau plat: hanya id pelanggan dan pelaku.
                Log::info('customer.anonymized', ['customer_id' => $locked->id, 'actor_id' => $actor->id]);
            }

            $customer->setRawAttributes($locked->getAttributes(), true);

            return $customer;
        });
    }

    /**
     * Lolos-kan karakter khusus LIKE (%, _, \) agar isian pengguna dicocokkan apa adanya.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
