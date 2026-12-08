<?php

use App\Enums\Stage;
use App\Exceptions\MasterDataRuleViolation;
use App\Models\Booking;
use App\Models\BusinessSetting;
use App\Models\Holiday;
use App\Services\AvailabilityService;
use App\Services\BusinessSettingsService;
use App\Support\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-406 / S19: BusinessSettingsService (jam, hari tutup, libur, kontak)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00')); // Senin
    Scenario::businessHours();
    $this->settingsService = app(BusinessSettingsService::class);
    $this->pemilik = Scenario::pemilik();
});

/**
 * @return list<string> kunci galat dari ValidationException yang dilempar $callback
 */
function settingsErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** Pesanan mentah mulai $start berdurasi $minutes pada tahap $stage (area otomatis). */
function settingsBooking(string $start, int $minutes = 60, Stage $stage = Stage::Menunggu): Booking
{
    return Scenario::rawBookingAt($start, $minutes, [], $stage);
}

// current ------------------------------------------------------------------------------------------

it('current memberi nilai bertipe, termasuk bawaan untuk pengaturan yang belum disimpan', function () {
    BusinessSetting::query()->delete();
    app(BusinessSettings::class)->forget();

    expect($this->settingsService->current())->toBe([
        'business_name' => '317 Autowrap',
        'address' => '',
        'map_url' => '',
        'whatsapp' => '',
        'open_time' => '08:00',
        'close_time' => '21:00',
        'closed_weekdays' => [],
        'slot_minutes' => 30,
        'max_advance_days' => 30,
    ]);
});

// update: nilai sah -------------------------------------------------------------------------------

it('update menyimpan semua pengaturan dan langsung terbaca oleh BusinessSettings', function () {
    $result = $this->settingsService->update([
        'open_time' => '9:00',
        'close_time' => '20:30',
        'closed_weekdays' => ['0', 6, '0'],
        'business_name' => '  317 Autowrap Cimahi ',
        'address' => 'Jl. Contoh No. 1, Cimahi',
        'map_url' => 'https://maps.app.goo.gl/abc123',
        'whatsapp' => '0812-3456-7890',
        'max_advance_days' => '14',
        'slot_minutes' => 30,
    ], $this->pemilik);

    expect($result)->toBe([
        'business_name' => '317 Autowrap Cimahi',
        'address' => 'Jl. Contoh No. 1, Cimahi',
        'map_url' => 'https://maps.app.goo.gl/abc123',
        'whatsapp' => '6281234567890',
        'open_time' => '09:00',
        'close_time' => '20:30',
        'closed_weekdays' => [0, 6],
        'slot_minutes' => 30,
        'max_advance_days' => 14,
    ]);

    $settings = app(BusinessSettings::class);
    expect($settings->openTime())->toBe('09:00')
        ->and($settings->closeTime())->toBe('20:30')
        ->and($settings->closedWeekdays())->toBe([0, 6])
        ->and($settings->mapUrl())->toBe('https://maps.app.goo.gl/abc123')
        ->and($settings->whatsapp())->toBe('6281234567890')
        ->and(BusinessSetting::find('closed_weekdays')->value)->toBe('0,6');
});

it('update sebagian hanya mengubah kunci yang dikirim', function () {
    $this->settingsService->update(['address' => 'Alamat baru'], $this->pemilik);

    $current = $this->settingsService->current();
    expect($current['address'])->toBe('Alamat baru')
        ->and($current['open_time'])->toBe('08:00')
        ->and($current['close_time'])->toBe('21:00')
        ->and($current['max_advance_days'])->toBe(30);
});

it('update boleh mengosongkan alamat, tautan peta, dan hari tutup', function () {
    $this->settingsService->update(['address' => 'X', 'map_url' => 'http://peta.test/x', 'closed_weekdays' => [0]], $this->pemilik);
    $this->settingsService->update(['address' => '', 'map_url' => '', 'closed_weekdays' => []], $this->pemilik);

    $current = $this->settingsService->current();
    expect($current['address'])->toBe('')->and($current['map_url'])->toBe('')->and($current['closed_weekdays'])->toBe([]);
});

it('update hanya untuk Pemilik', function () {
    foreach ([Scenario::kasir(), Scenario::teknisi()] as $actor) {
        expect(fn () => $this->settingsService->update(['address' => 'X'], $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat mengubah pengaturan usaha.')
            ->and(fn () => $this->settingsService->addHoliday('2026-12-25', null, $actor))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->settingsService->removeHoliday(1, $actor))->toThrow(AuthorizationException::class);
    }

    expect($this->settingsService->current()['address'])->not->toBe('X');
});

// update: validasi isian --------------------------------------------------------------------------

it('update menolak jam yang bukan kelipatan 30 menit atau formatnya salah', function (string $key, mixed $value) {
    expect(settingsErrorKeys(fn () => $this->settingsService->update([$key => $value], $this->pemilik)))->toBe([$key])
        ->and($this->settingsService->current()[$key])->toBe($key === 'open_time' ? '08:00' : '21:00');
})->with([
    ['open_time', '08:15'],
    ['open_time', '25:00'],
    ['open_time', 'pagi'],
    ['open_time', ''],
    ['open_time', 800],
    ['close_time', '21:10'],
    ['close_time', '24:00'],
]);

it('update menolak jam tutup yang tidak setelah jam buka', function (array $input, string $key) {
    expect(settingsErrorKeys(fn () => $this->settingsService->update($input, $this->pemilik)))->toBe([$key]);
})->with([
    'sama' => [['open_time' => '10:00', 'close_time' => '10:00'], 'close_time'],
    'terbalik' => [['open_time' => '15:00', 'close_time' => '09:00'], 'close_time'],
    'jam buka melewati jam tutup lama' => [['open_time' => '22:00'], 'open_time'],
    'jam tutup sebelum jam buka lama' => [['close_time' => '07:30'], 'close_time'],
]);

it('update menolak hari tutup yang tidak valid atau seluruh hari', function (mixed $days) {
    expect(settingsErrorKeys(fn () => $this->settingsService->update(['closed_weekdays' => $days], $this->pemilik)))->toBe(['closed_weekdays']);
})->with([
    'di luar 0..6' => [[7]],
    'bukan angka' => [['senin']],
    'bukan daftar' => [new stdClass],
    'ketujuh hari' => [[0, 1, 2, 3, 4, 5, 6]],
]);

it('update menolak nomor WhatsApp yang bukan 10 sampai 15 digit', function (string $number) {
    expect(settingsErrorKeys(fn () => $this->settingsService->update(['whatsapp' => $number], $this->pemilik)))->toBe(['whatsapp']);
})->with(['kosong' => [''], 'huruf' => ['abc'], 'terlalu pendek' => ['0812345'], 'terlalu panjang' => ['0812345678901234567']]);

it('update menolak tautan peta yang bukan http atau https', function (string $url) {
    expect(settingsErrorKeys(fn () => $this->settingsService->update(['map_url' => $url], $this->pemilik)))->toBe(['map_url']);
})->with([
    'javascript' => ['javascript:alert(1)'],
    'ftp' => ['ftp://peta.test/x'],
    'tanpa skema' => ['peta.test/x'],
    'teks biasa' => ['dekat alun-alun'],
    'terlalu panjang' => ['https://peta.test/'.str_repeat('a', 490)],
]);

it('update menolak batas pemesanan di luar 1 sampai 30 hari', function (mixed $days) {
    expect(settingsErrorKeys(fn () => $this->settingsService->update(['max_advance_days' => $days], $this->pemilik)))->toBe(['max_advance_days']);
})->with([[0], [31], ['abc'], [''], [-5]]);

it('update menolak panjang slot selain 30 menit (konstanta sistem), menerima 30', function () {
    expect(settingsErrorKeys(fn () => $this->settingsService->update(['slot_minutes' => 45], $this->pemilik)))->toBe(['slot_minutes']);

    $this->settingsService->update(['slot_minutes' => '30'], $this->pemilik);

    expect($this->settingsService->current()['slot_minutes'])->toBe(30);
});

it('update menolak nama usaha kosong dan alamat terlalu panjang, mengumpulkan semua galat', function () {
    expect(settingsErrorKeys(fn () => $this->settingsService->update([
        'business_name' => ' ',
        'address' => str_repeat('a', 256),
        'open_time' => 'x',
    ], $this->pemilik)))->toBe(['open_time', 'business_name', 'address']);
});

it('satu isian tidak sah membatalkan seluruh simpanan (tidak ada simpanan sebagian)', function () {
    expect(settingsErrorKeys(fn () => $this->settingsService->update([
        'address' => 'Alamat valid',
        'open_time' => 'salah',
    ], $this->pemilik)))->toBe(['open_time'])
        ->and($this->settingsService->current()['address'])->not->toBe('Alamat valid');
});

// update: aturan pesanan mendatang ----------------------------------------------------------------

it('jam tutup yang dimundurkan ditolak bila ada pesanan mendatang yang selesai setelahnya', function () {
    $late = settingsBooking('2026-12-08 19:30', 90);   // 19:30-21:00

    try {
        $this->settingsService->update(['close_time' => '20:30'], $this->pemilik);
        $this->fail('MasterDataRuleViolation tidak dilempar');
    } catch (MasterDataRuleViolation $e) {
        expect($e->getMessage())->toBe(
            'Jam operasional 08:00-20:30 tidak dapat disimpan: ada 1 pesanan mendatang yang bentrok (terdekat: '
            .$late->booking_code.', Selasa, 8 Des 2026 19.30-21.00). Pindahkan jadwal pesanan itu lebih dulu.'
        );
    }

    expect($this->settingsService->current()['close_time'])->toBe('21:00');
});

it('jam buka yang dimajukan ditolak bila ada pesanan mendatang yang mulai sebelumnya', function () {
    settingsBooking('2026-12-08 08:30', 60);

    expect(fn () => $this->settingsService->update(['open_time' => '09:00'], $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Jam operasional 09:00-21:00 tidak dapat disimpan: ada 1 pesanan mendatang');
});

it('pesanan yang selesai tepat pada jam tutup baru, atau mulai tepat pada jam buka baru, tidak bentrok', function () {
    settingsBooking('2026-12-08 09:00', 60);
    settingsBooking('2026-12-08 19:30', 60);   // 19:30-20:30

    $this->settingsService->update(['open_time' => '09:00', 'close_time' => '20:30'], $this->pemilik);

    expect($this->settingsService->current()['open_time'])->toBe('09:00')
        ->and($this->settingsService->current()['close_time'])->toBe('20:30');
});

it('memperlebar jam atau mengirim jam yang sama tidak pernah diperiksa terhadap pesanan', function () {
    settingsBooking('2026-12-08 08:00', 60);
    settingsBooking('2026-12-08 20:00', 60);

    $this->settingsService->update(['open_time' => '07:00', 'close_time' => '22:00'], $this->pemilik);
    $this->settingsService->update(['open_time' => '07:00', 'close_time' => '22:00', 'address' => 'Sama saja'], $this->pemilik);

    expect($this->settingsService->current()['open_time'])->toBe('07:00');
});

it('pesanan Selesai, Diambil, Batal, atau kemarin tidak menghalangi perubahan jam', function (Stage $stage, string $start) {
    settingsBooking($start, 90, $stage);

    $this->settingsService->update(['open_time' => '10:00', 'close_time' => '18:00'], $this->pemilik);

    expect($this->settingsService->current()['close_time'])->toBe('18:00');
})->with([
    'Selesai' => [Stage::Selesai, '2026-12-08 08:00'],
    'Diambil' => [Stage::Diambil, '2026-12-08 19:00'],
    'Batal' => [Stage::Batal, '2026-12-08 08:00'],
    'kemarin' => [Stage::Menunggu, '2026-12-06 19:00'],
]);

it('penutupan hari mingguan baru ditolak bila ada pesanan mendatang pada hari itu', function () {
    $sunday = settingsBooking('2026-12-13 10:00', 60);   // Minggu

    try {
        $this->settingsService->update(['closed_weekdays' => [0]], $this->pemilik);
        $this->fail('MasterDataRuleViolation tidak dilempar');
    } catch (MasterDataRuleViolation $e) {
        expect($e->getMessage())->toBe(
            'Hari Minggu tidak dapat ditutup: ada 1 pesanan mendatang yang bentrok (terdekat: '
            .$sunday->booking_code.', Minggu, 13 Des 2026 10.00-11.00). Pindahkan jadwal pesanan itu lebih dulu.'
        );
    }

    expect($this->settingsService->current()['closed_weekdays'])->toBe([]);
});

it('hari tutup yang sudah tertutup tidak diperiksa ulang; menutup hari tanpa pesanan berhasil', function () {
    $this->settingsService->update(['closed_weekdays' => [3]], $this->pemilik);   // Rabu
    settingsBooking('2026-12-09 10:00', 60);                                       // pesanan lama yang sudah ada di hari Rabu

    // Mengirim ulang [3] plus Sabtu (tanpa pesanan): Rabu tidak "baru ditutup", jadi tidak diperiksa.
    $this->settingsService->update(['closed_weekdays' => [3, 6]], $this->pemilik);

    expect($this->settingsService->current()['closed_weekdays'])->toBe([3, 6]);
});

it('membuka kembali hari tutup selalu boleh', function () {
    $this->settingsService->update(['closed_weekdays' => [0, 6]], $this->pemilik);

    $this->settingsService->update(['closed_weekdays' => [6]], $this->pemilik);

    expect($this->settingsService->current()['closed_weekdays'])->toBe([6]);
});

it('mengurangi batas pemesanan ke depan tidak menyentuh pesanan yang sudah ada', function () {
    $far = settingsBooking('2026-12-27 10:00', 60);

    $this->settingsService->update(['max_advance_days' => 3], $this->pemilik);

    expect($this->settingsService->current()['max_advance_days'])->toBe(3)
        ->and($far->fresh()->stage)->toBe(Stage::Menunggu);
});

it('penutupan hari mingguan dan jam baru benar-benar memengaruhi ketersediaan jam', function () {
    Scenario::area('A1');
    $service = Scenario::service(60);
    $availability = app(AvailabilityService::class);
    expect($availability->getAvailableSlots($service, 'sedang', '2026-12-09'))->not->toBe([]);

    $this->settingsService->update(['closed_weekdays' => [3]], $this->pemilik);   // Rabu 9 Des

    expect($availability->getAvailableSlots($service, 'sedang', '2026-12-09'))->toBe([]);

    $this->settingsService->update(['open_time' => '10:00', 'close_time' => '12:00'], $this->pemilik);
    $times = array_column($availability->getAvailableSlots($service, 'sedang', '2026-12-10'), 'time');

    expect($times)->toBe(['10:00', '10:30', '11:00']);
});

// tanggal libur -----------------------------------------------------------------------------------

it('addHoliday menandai tanggal libur dan BusinessSettings langsung menganggapnya hari tutup', function () {
    $holiday = $this->settingsService->addHoliday('2026-12-25', '  Natal  ', $this->pemilik);

    expect($holiday->date->toDateString())->toBe('2026-12-25')
        ->and($holiday->note)->toBe('Natal')
        ->and(app(BusinessSettings::class)->isClosedDay(jakarta('2026-12-25 10:00')))->toBeTrue()
        ->and(app(BusinessSettings::class)->isClosedDay(jakarta('2026-12-26 10:00')))->toBeFalse();
});

it('addHoliday menerima objek Carbon dan tanpa keterangan, hari ini boleh', function () {
    $holiday = $this->settingsService->addHoliday(CarbonImmutable::parse('2026-12-07 23:59:00', 'Asia/Jakarta'), null, $this->pemilik);

    expect($holiday->date->toDateString())->toBe('2026-12-07')->and($holiday->note)->toBeNull();
});

it('addHoliday menolak tanggal tidak valid, sudah lewat, atau sudah libur', function (string $date, string $message) {
    Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);

    try {
        $this->settingsService->addHoliday($date, null, $this->pemilik);
        $this->fail('ValidationException tidak dilempar');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('date')->and($e->errors()['date'][0])->toContain($message);
    }

    expect(Holiday::query()->count())->toBe(1);
})->with([
    'bukan tanggal' => ['besok', 'tidak valid'],
    'tanggal tidak ada' => ['2026-02-31', 'tidak valid'],
    'format lain' => ['25/12/2026', 'tidak valid'],
    'kemarin' => ['2026-12-06', 'hari ini atau sesudahnya'],
    'sudah libur' => ['2026-12-25', 'sudah ditandai libur'],
]);

it('addHoliday menolak keterangan lebih dari 255 karakter', function () {
    expect(settingsErrorKeys(fn () => $this->settingsService->addHoliday('2026-12-25', str_repeat('n', 256), $this->pemilik)))->toBe(['note']);
});

it('addHoliday ditolak bila ada pesanan mendatang pada tanggal itu, tetapi tidak oleh pesanan di tanggal lain', function () {
    $booking = settingsBooking('2026-12-25 10:00', 60);
    settingsBooking('2026-12-26 10:00', 60);

    try {
        $this->settingsService->addHoliday('2026-12-25', 'Natal', $this->pemilik);
        $this->fail('MasterDataRuleViolation tidak dilempar');
    } catch (MasterDataRuleViolation $e) {
        expect($e->getMessage())->toBe(
            'Tanggal 25 Des 2026 tidak dapat ditandai libur: ada 1 pesanan mendatang yang bentrok (terdekat: '
            .$booking->booking_code.', Jumat, 25 Des 2026 10.00-11.00). Pindahkan jadwal pesanan itu lebih dulu.'
        );
    }

    expect(Holiday::query()->count())->toBe(0);

    $this->settingsService->addHoliday('2026-12-27', null, $this->pemilik);
    expect(Holiday::query()->count())->toBe(1);
});

it('pesanan Batal atau Selesai pada tanggal itu tidak menghalangi libur', function () {
    settingsBooking('2026-12-25 10:00', 60, Stage::Batal);
    settingsBooking('2026-12-25 12:00', 60, Stage::Selesai);

    $this->settingsService->addHoliday('2026-12-25', null, $this->pemilik);

    expect(Holiday::query()->count())->toBe(1);
});

it('removeHoliday membuka kembali tanggal itu dan tidak melempar bila sudah tidak ada', function () {
    $holiday = $this->settingsService->addHoliday('2026-12-25', 'Natal', $this->pemilik);

    $this->settingsService->removeHoliday($holiday, $this->pemilik);
    $this->settingsService->removeHoliday($holiday->id, $this->pemilik);

    expect(Holiday::query()->count())->toBe(0)
        ->and(app(BusinessSettings::class)->isClosedDay(jakarta('2026-12-25 10:00')))->toBeFalse();
});

it('holidays menampilkan yang mendatang menurut tanggal, atau semuanya', function () {
    foreach (['2026-12-25', '2026-12-06', '2027-01-01', '2026-12-07'] as $date) {
        Holiday::query()->create(['date' => $date, 'note' => null]);
    }

    expect($this->settingsService->holidays()->map(fn (Holiday $h) => $h->date->toDateString())->all())
        ->toBe(['2026-12-07', '2026-12-25', '2027-01-01'])
        ->and($this->settingsService->holidays(upcomingOnly: false)->map(fn (Holiday $h) => $h->date->toDateString())->all())
        ->toBe(['2026-12-06', '2026-12-07', '2026-12-25', '2027-01-01']);
});
