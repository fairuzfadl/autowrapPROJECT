<?php

use App\Models\BusinessSetting;
use App\Models\Holiday;
use App\Support\BusinessSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::forget(BusinessSettings::CACHE_KEY);
    $this->settings = new BusinessSettings;
});

describe('nilai bawaan (tabel kosong)', function () {
    it('mengembalikan jam, slot, dan batas hari pesan bawaan', function () {
        expect($this->settings->openTime())->toBe('08:00')
            ->and($this->settings->closeTime())->toBe('21:00')
            ->and($this->settings->slotMinutes())->toBe(30)
            ->and($this->settings->maxAdvanceDays())->toBe(30)
            ->and($this->settings->closedWeekdays())->toBe([]);
    });

    it('mengembalikan identitas usaha bawaan', function () {
        expect($this->settings->businessName())->toBe('317 Autowrap')
            ->and($this->settings->address())->toBe('')
            ->and($this->settings->whatsapp())->toBe('');
    });

    it('get() memakai $default untuk kunci yang tidak dikenal', function () {
        expect($this->settings->get('tidak_ada'))->toBeNull()
            ->and($this->settings->get('tidak_ada', 'x'))->toBe('x');
    });
});

describe('set()', function () {
    it('menyimpan nilai dan membuang cache sehingga pembacaan berikutnya baru', function () {
        expect($this->settings->openTime())->toBe('08:00'); // mengisi cache

        $this->settings->set('open_time', '09:30');

        expect($this->settings->openTime())->toBe('09:30')
            ->and(BusinessSetting::find('open_time')->value)->toBe('09:30');
    });

    it('memperbarui baris yang sudah ada tanpa menggandakan', function () {
        $this->settings->set('close_time', '20:00');
        $this->settings->set('close_time', '19:00');

        expect(BusinessSetting::where('key', 'close_time')->count())->toBe(1)
            ->and($this->settings->closeTime())->toBe('19:00');
    });

    it('menyimpan larik hari tutup sebagai teks dipisah koma', function () {
        $this->settings->set('closed_weekdays', [0, 6]);

        expect(BusinessSetting::find('closed_weekdays')->value)->toBe('0,6')
            ->and($this->settings->closedWeekdays())->toBe([0, 6]);
    });

    it('menerima angka dan null', function () {
        $this->settings->set('max_advance_days', 14);
        expect($this->settings->maxAdvanceDays())->toBe(14);

        $this->settings->set('address', null);
        expect($this->settings->address())->toBe('');
    });
});

describe('pembacaan di-cache', function () {
    it('tidak membaca basis data lagi setelah entri cache terisi', function () {
        $this->settings->set('open_time', '09:00');
        $this->settings->openTime(); // isi cache

        // Ubah langsung di basis data, melewati set(): cache masih lama.
        BusinessSetting::where('key', 'open_time')->update(['value' => '10:00']);
        expect($this->settings->openTime())->toBe('09:00');

        $this->settings->forget();
        expect($this->settings->openTime())->toBe('10:00');
    });

    it('terdaftar sebagai singleton di container', function () {
        expect(app(BusinessSettings::class))->toBe(app(BusinessSettings::class));
    });
});

describe('ketahanan nilai tidak valid', function () {
    it('memakai bawaan untuk jam yang tidak valid', function () {
        $this->settings->set('open_time', 'pagi');
        $this->settings->set('close_time', '25:99');

        expect($this->settings->openTime())->toBe('08:00')
            ->and($this->settings->closeTime())->toBe('21:00');
    });

    it('menormalkan "8:00" menjadi "08:00" dan membuang detik', function () {
        $this->settings->set('open_time', '8:00');
        expect($this->settings->openTime())->toBe('08:00');

        $this->settings->set('close_time', '20:30:00');
        expect($this->settings->closeTime())->toBe('20:30');
    });

    it('memakai bawaan untuk angka nol, negatif, atau bukan angka', function () {
        $this->settings->set('slot_minutes', '0');
        $this->settings->set('max_advance_days', 'abc');

        expect($this->settings->slotMinutes())->toBe(30)
            ->and($this->settings->maxAdvanceDays())->toBe(30);
    });

    it('mengabaikan hari tutup di luar 0-6, nilai ganda, dan sampah', function () {
        $this->settings->set('closed_weekdays', '0,x,9,3,3, 6');

        expect($this->settings->closedWeekdays())->toBe([0, 3, 6]);
    });
});

describe('isClosedDay', function () {
    it('buka bila tidak ada hari tutup dan tidak ada libur', function () {
        expect($this->settings->isClosedDay(jakarta('2026-12-01 10:00')))->toBeFalse();
    });

    it('tutup pada hari tutup mingguan', function () {
        $this->settings->set('closed_weekdays', [0]); // Minggu

        expect($this->settings->isClosedDay(jakarta('2026-12-06 10:00')))->toBeTrue()  // Minggu
            ->and($this->settings->isClosedDay(jakarta('2026-12-07 10:00')))->toBeFalse(); // Senin
    });

    it('tutup pada tanggal yang ada di tabel holidays', function () {
        Holiday::create(['date' => '2026-12-25', 'note' => 'Natal']);

        expect($this->settings->isClosedDay(jakarta('2026-12-25 09:00')))->toBeTrue()
            ->and($this->settings->isClosedDay(jakarta('2026-12-24 09:00')))->toBeFalse()
            ->and($this->settings->isClosedDay(jakarta('2026-12-26 09:00')))->toBeFalse();
    });

    it('membaca tanggal dalam zona Asia/Jakarta, bukan UTC', function () {
        Holiday::create(['date' => '2026-12-25']);

        // 24 Des 20:00 UTC = 25 Des 03:00 WIB, jadi sudah hari libur.
        $utc = CarbonImmutable::parse('2026-12-24 20:00', 'UTC');

        expect($this->settings->isClosedDay($utc))->toBeTrue();
    });
});

describe('openAt / closeAt', function () {
    it('menggabungkan tanggal dengan jam buka dan tutup (Asia/Jakarta)', function () {
        $this->settings->set('open_time', '08:30');

        $date = jakarta('2026-12-01 15:45');

        expect($this->settings->openAt($date)->format('Y-m-d H:i:s'))->toBe('2026-12-01 08:30:00')
            ->and($this->settings->closeAt($date)->format('Y-m-d H:i:s'))->toBe('2026-12-01 21:00:00')
            ->and($this->settings->openAt($date)->getTimezone()->getName())->toBe('Asia/Jakarta');
    });
});
