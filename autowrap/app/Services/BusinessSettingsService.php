<?php

namespace App\Services;

use App\Exceptions\MasterDataRuleViolation;
use App\Models\Booking;
use App\Models\BusinessSetting;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkArea;
use App\Services\Concerns\RequiresPemilik;
use App\Support\BusinessSettings;
use App\Support\IndonesianDate;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Pengaturan usaha untuk layar S19 (SRS 2.6, FR-02.3, FR-23.4): jam buka/tutup, hari tutup mingguan, tanggal libur,
 * alamat, tautan peta, nomor WhatsApp, nama usaha, dan batas pemesanan ke depan. Hanya Pemilik. Area kerja ada di
 * WorkAreaService. Nilai dibaca aplikasi lewat App\Support\BusinessSettings (cache dibuang otomatis setelah simpan).
 *
 * ATURAN agar pesanan yang sudah ada tidak rusak (pesanan "mendatang" = Menunggu, Dikerjakan, QC yang mulai hari
 * ini atau sesudahnya, lihat Booking::scopeUpcomingOpen). Perubahan DITOLAK dengan MasterDataRuleViolation bila:
 *  - jam buka dimajukan atau jam tutup dimundurkan sampai ada pesanan mendatang di luar jam baru
 *    (mulai sebelum jam buka, atau selesai setelah jam tutup);
 *  - sebuah hari mingguan baru ditutup padahal ada pesanan mendatang pada hari itu;
 *  - sebuah tanggal ditandai libur padahal ada pesanan mendatang pada tanggal itu.
 * Pesan menyebut jumlah dan pesanan terdekat; Kasir memindahkan jadwalnya lebih dulu (BookingService::reschedule).
 * Mengurangi `max_advance_days` tidak menyentuh pesanan yang sudah ada (batas hanya berlaku untuk pemesanan baru).
 *
 * `slot_minutes` hanya-baca: panjang slot 30 menit adalah konstanta sistem (TimeHelper::SLOT_MINUTES) karena slot
 * yang sudah tersimpan bergantung padanya; mengirim nilai lain adalah galat validasi.
 *
 * Bentuk `$data` untuk update() (semua kunci opsional; hanya yang dikirim yang diubah):
 *   open_time, close_time   "HH:MM" kelipatan 30 menit, jam buka sebelum jam tutup
 *   closed_weekdays         list<int|string> 0..6 (0 = Minggu); tidak boleh ketujuh-tujuhnya
 *   business_name           wajib, maks 100
 *   address                 maks 255, boleh kosong
 *   map_url                 URL http(s) maks 500, boleh kosong
 *   whatsapp                nomor 10..15 digit; dinormalkan ke 62...
 *   max_advance_days        1..30 (SRS 2.5: pemesanan maksimal 30 hari ke depan)
 *   slot_minutes            hanya boleh 30
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException   pelaku bukan Pemilik (403)
 *  - ValidationException      isian tidak sah; semua galat dikumpulkan sekaligus (kunci = nama isian, atau `date`)
 *  - MasterDataRuleViolation  perubahan membuat pesanan mendatang bentrok (409)
 */
class BusinessSettingsService
{
    use RequiresPemilik;

    public const MAX_ADVANCE_DAYS_LIMIT = 30;

    public const NAME_MAX_LENGTH = 100;

    public const ADDRESS_MAX_LENGTH = 255;

    public const URL_MAX_LENGTH = 500;

    public const NOTE_MAX_LENGTH = 255;

    private const DENIED = 'Hanya Pemilik yang dapat mengubah pengaturan usaha.';

    public function __construct(private readonly BusinessSettings $settings) {}

    /**
     * Nilai pengaturan saat ini dengan tipe yang rapi untuk mengisi formulir S19.
     *
     * @return array{
     *     business_name: string, address: string, map_url: string, whatsapp: string,
     *     open_time: string, close_time: string, closed_weekdays: list<int>,
     *     slot_minutes: int, max_advance_days: int
     * }
     */
    public function current(): array
    {
        return [
            'business_name' => $this->settings->businessName(),
            'address' => $this->settings->address(),
            'map_url' => $this->settings->mapUrl(),
            'whatsapp' => $this->settings->whatsapp(),
            'open_time' => $this->settings->openTime(),
            'close_time' => $this->settings->closeTime(),
            'closed_weekdays' => $this->settings->closedWeekdays(),
            'slot_minutes' => $this->settings->slotMinutes(),
            'max_advance_days' => $this->settings->maxAdvanceDays(),
        ];
    }

    /**
     * Simpan pengaturan. Semua isian diperiksa dulu (galat dikumpulkan), lalu aturan pesanan mendatang, lalu
     * disimpan dalam satu transaksi. Mengembalikan nilai terbaru (bentuk seperti current()).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah
     * @throws MasterDataRuleViolation perubahan bentrok dengan pesanan mendatang
     */
    public function update(array $data, User $actor): array
    {
        $this->requirePemilik($actor, self::DENIED);

        $current = $this->current();
        $changes = $this->validate($data, $current);

        DB::transaction(function () use ($changes, $current): void {
            // Kunci area kerja seperti BookingService::lockActiveAreas: pemesanan baru menunggu sampai pengaturan
            // tersimpan, jadi tidak ada pesanan yang menyelip di antara pemeriksaan dan penyimpanan.
            WorkArea::query()->orderBy('id')->lockForUpdate()->get(['id']);

            $this->assertHoursFit($changes['open_time'] ?? $current['open_time'], $changes['close_time'] ?? $current['close_time'], $current);
            $this->assertClosedWeekdaysFree($changes, $current);

            foreach ($changes as $key => $value) {
                BusinessSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => is_array($value) ? implode(',', $value) : (string) $value],
                );
            }
        });

        $this->settings->forget();

        return $this->current();
    }

    /**
     * Tanggal libur (menurut tanggal naik). Bawaan hanya yang hari ini atau sesudahnya.
     *
     * @return Collection<int, Holiday>
     */
    public function holidays(bool $upcomingOnly = true): Collection
    {
        $today = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE)->toDateString();

        return Holiday::query()
            ->when($upcomingOnly, fn (Builder $query) => $query->whereDate('date', '>=', $today))
            ->orderBy('date')
            ->get();
    }

    /**
     * Tandai sebuah tanggal sebagai libur (pemesanan pada tanggal itu ditutup).
     *
     * @param  CarbonInterface|string  $date  tanggal 'Y-m-d' atau Carbon (Asia/Jakarta); hari ini atau sesudahnya
     * @param  string|null  $note  keterangan (mis. "Idulfitri"), maks 255 karakter
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException tanggal tidak sah, sudah lewat, atau sudah libur (kunci: date); catatan terlalu panjang (note)
     * @throws MasterDataRuleViolation ada pesanan mendatang pada tanggal itu
     */
    public function addHoliday(CarbonInterface|string $date, ?string $note, User $actor): Holiday
    {
        $this->requirePemilik($actor, self::DENIED);

        $day = $this->parseDay($date);
        $today = CarbonImmutable::instance(now())->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
        $clean = $note === null ? '' : (preg_replace('/^\s+|\s+$/u', '', $note) ?? trim($note));

        if ($day === null) {
            throw ValidationException::withMessages(['date' => 'Tanggal libur tidak valid.']);
        }

        if ($day->lessThan($today)) {
            throw ValidationException::withMessages(['date' => 'Tanggal libur harus hari ini atau sesudahnya.']);
        }

        if (mb_strlen($clean) > self::NOTE_MAX_LENGTH) {
            throw ValidationException::withMessages(['note' => 'Keterangan maksimal '.self::NOTE_MAX_LENGTH.' karakter.']);
        }

        return DB::transaction(function () use ($day, $clean): Holiday {
            WorkArea::query()->orderBy('id')->lockForUpdate()->get(['id']);

            if (Holiday::query()->whereDate('date', $day->toDateString())->exists()) {
                throw ValidationException::withMessages(['date' => 'Tanggal itu sudah ditandai libur.']);
            }

            $bookings = Booking::query()->upcomingOpen()
                ->where('start_at', '>=', $day->format('Y-m-d H:i:s'))
                ->where('start_at', '<', $day->addDay()->format('Y-m-d H:i:s'));

            if (($reason = $this->conflictMessage($bookings, 'Tanggal '.IndonesianDate::date($day).' tidak dapat ditandai libur')) !== null) {
                throw new MasterDataRuleViolation($reason);
            }

            try {
                return Holiday::query()->create(['date' => $day->toDateString(), 'note' => $clean === '' ? null : $clean]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['date' => 'Tanggal itu sudah ditandai libur.']);
            }
        });
    }

    /**
     * Hapus tanggal libur (tanggal itu buka lagi untuk pemesanan). Tidak berbuat apa-apa bila sudah tidak ada.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     */
    public function removeHoliday(Holiday|int $holiday, User $actor): void
    {
        $this->requirePemilik($actor, self::DENIED);

        Holiday::query()->whereKey($holiday instanceof Holiday ? $holiday->getKey() : $holiday)->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $current
     * @return array<string, mixed> nilai tervalidasi (kunci pengaturan => nilai), hanya yang dikirim
     *
     * @throws ValidationException
     */
    private function validate(array $data, array $current): array
    {
        $errors = [];
        $changes = [];

        foreach (['open_time' => 'Jam buka', 'close_time' => 'Jam tutup'] as $key => $label) {
            if (array_key_exists($key, $data)) {
                $time = $this->time($data[$key]);

                if ($time === null) {
                    $errors[$key] = $label.' harus berformat JJ:MM kelipatan 30 menit (mis. 08:00 atau 08:30).';
                } else {
                    $changes[$key] = $time;
                }
            }
        }

        if (! isset($errors['open_time']) && ! isset($errors['close_time'])
            && (array_key_exists('open_time', $changes) || array_key_exists('close_time', $changes))
            && ($changes['open_time'] ?? $current['open_time']) >= ($changes['close_time'] ?? $current['close_time'])) {
            $errors[array_key_exists('close_time', $changes) ? 'close_time' : 'open_time'] = 'Jam tutup harus setelah jam buka.';
        }

        if (array_key_exists('closed_weekdays', $data)) {
            $days = $this->weekdays($data['closed_weekdays']);

            if ($days === null) {
                $errors['closed_weekdays'] = 'Hari tutup tidak valid.';
            } elseif (count($days) >= 7) {
                $errors['closed_weekdays'] = 'Minimal satu hari dalam seminggu harus buka.';
            } else {
                $changes['closed_weekdays'] = $days;
            }
        }

        if (array_key_exists('business_name', $data)) {
            $name = $this->text($data['business_name']);

            if ($name === '') {
                $errors['business_name'] = 'Nama usaha wajib diisi.';
            } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
                $errors['business_name'] = 'Nama usaha maksimal '.self::NAME_MAX_LENGTH.' karakter.';
            } else {
                $changes['business_name'] = $name;
            }
        }

        if (array_key_exists('address', $data)) {
            $address = $this->text($data['address']);

            if (mb_strlen($address) > self::ADDRESS_MAX_LENGTH) {
                $errors['address'] = 'Alamat maksimal '.self::ADDRESS_MAX_LENGTH.' karakter.';
            } else {
                $changes['address'] = $address;
            }
        }

        if (array_key_exists('map_url', $data)) {
            $url = $this->text($data['map_url']);

            if ($url !== '' && ! $this->isWebUrl($url)) {
                $errors['map_url'] = 'Tautan peta harus alamat web yang diawali http:// atau https://.';
            } else {
                $changes['map_url'] = $url;
            }
        }

        if (array_key_exists('whatsapp', $data)) {
            $number = $this->whatsapp($data['whatsapp']);

            if ($number === null) {
                $errors['whatsapp'] = 'Nomor WhatsApp harus 10 sampai 15 digit (mis. 0812-3456-7890).';
            } else {
                $changes['whatsapp'] = $number;
            }
        }

        if (array_key_exists('max_advance_days', $data)) {
            $days = $this->wholeNumber($data['max_advance_days']);

            if ($days === null || $days < 1 || $days > self::MAX_ADVANCE_DAYS_LIMIT) {
                $errors['max_advance_days'] = 'Batas pemesanan harus 1 sampai '.self::MAX_ADVANCE_DAYS_LIMIT.' hari ke depan.';
            } else {
                $changes['max_advance_days'] = $days;
            }
        }

        if (array_key_exists('slot_minutes', $data) && $this->wholeNumber($data['slot_minutes']) !== TimeHelper::SLOT_MINUTES) {
            $errors['slot_minutes'] = 'Panjang slot tetap '.TimeHelper::SLOT_MINUTES.' menit dan tidak dapat diubah.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $changes;
    }

    /**
     * Tolak jam baru bila ada pesanan mendatang yang jadi di luar jam: jam buka dimajukan dan ada pesanan yang mulai
     * lebih awal, atau jam tutup dimundurkan dan ada pesanan yang selesai lebih lambat. Jam yang diperlebar atau
     * tidak berubah tidak diperiksa (tidak mungkin membuat pesanan bentrok).
     *
     * @param  array<string, mixed>  $current
     */
    private function assertHoursFit(string $open, string $close, array $current): void
    {
        $openLater = $open > $current['open_time'];
        $closeEarlier = $close < $current['close_time'];

        if (! $openLater && ! $closeEarlier) {
            return;
        }

        $bookings = Booking::query()->upcomingOpen()->where(function (Builder $query) use ($open, $close, $openLater, $closeEarlier): void {
            if ($openLater) {
                $query->orWhereRaw('TIME(start_at) < ?', [$open.':00']);
            }

            if ($closeEarlier) {
                $query->orWhereRaw('TIME(end_at) > ?', [$close.':00']);
            }
        });

        $message = $this->conflictMessage($bookings, 'Jam operasional '.$open.'-'.$close.' tidak dapat disimpan');

        if ($message !== null) {
            throw new MasterDataRuleViolation($message);
        }
    }

    /**
     * Tolak penutupan hari mingguan baru bila masih ada pesanan mendatang pada hari itu.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $current
     */
    private function assertClosedWeekdaysFree(array $changes, array $current): void
    {
        if (! array_key_exists('closed_weekdays', $changes)) {
            return;
        }

        $newlyClosed = array_values(array_diff($changes['closed_weekdays'], $current['closed_weekdays']));

        if ($newlyClosed === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($newlyClosed), '?'));
        $bookings = Booking::query()->upcomingOpen()->whereRaw('(DAYOFWEEK(start_at) - 1) IN ('.$placeholders.')', $newlyClosed);

        $names = implode(' dan ', array_map(fn (int $day): string => IndonesianDate::weekdayName($day), $newlyClosed));
        $message = $this->conflictMessage($bookings, 'Hari '.$names.' tidak dapat ditutup');

        if ($message !== null) {
            throw new MasterDataRuleViolation($message);
        }
    }

    /**
     * Pesan penolakan "$subject: ada N pesanan mendatang (terdekat ...)", atau null bila tidak ada yang bentrok.
     *
     * @param  Builder<Booking>  $bookings
     */
    private function conflictMessage(Builder $bookings, string $subject): ?string
    {
        $count = (clone $bookings)->count();

        if ($count === 0) {
            return null;
        }

        $next = $bookings->orderBy('start_at')->orderBy('id')->first();

        return $subject.': ada '.$count.' pesanan mendatang yang bentrok (terdekat: '.$next->booking_code.', '
            .IndonesianDate::slotLabel($next->start_at, $next->end_at).'). Pindahkan jadwal pesanan itu lebih dulu.';
    }

    private function time(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^\s*([01]?\d|2[0-3]):(00|30)(?::00)?\s*$/', $value, $m) !== 1) {
            return null;
        }

        return sprintf('%02d:%s', (int) $m[1], $m[2]);
    }

    /**
     * @return list<int>|null hari unik terurut, atau null bila ada nilai di luar 0..6
     */
    private function weekdays(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return null;
        }

        $days = [];

        foreach ($value as $day) {
            $number = $this->wholeNumber($day);

            if ($number === null || $number < 0 || $number > 6) {
                return null;
            }

            $days[$number] = $number;
        }

        ksort($days);

        return array_values($days);
    }

    private function whatsapp(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        try {
            $number = CustomerService::normalizeWhatsapp((string) $value);
        } catch (InvalidArgumentException) {
            return null;
        }

        return strlen($number) >= 10 && strlen($number) <= 15 ? $number : null;
    }

    private function isWebUrl(string $url): bool
    {
        if (mb_strlen($url) > self::URL_MAX_LENGTH || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function parseDay(CarbonInterface|string $date): ?CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->setTimezone(TimeHelper::TIMEZONE)->startOfDay();
        }

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', trim($date), TimeHelper::TIMEZONE);
        } catch (InvalidArgumentException) {
            return null;
        }

        // Tanggal yang tidak ada (2026-02-31) bergulir ke bulan berikutnya; format ulang membongkarnya.
        return $parsed !== false && $parsed->format('Y-m-d') === trim($date) ? $parsed : null;
    }

    private function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\s*\d{1,9}\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    private function text(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }

        return preg_replace('/^\s+|\s+$/u', '', (string) $value) ?? trim((string) $value);
    }
}
