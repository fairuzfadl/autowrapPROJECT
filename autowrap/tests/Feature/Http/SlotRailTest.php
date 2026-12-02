<?php

use App\Models\Service;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Rel jam kosong versi staf: GET /kasir/jam-kosong (S10 "Ubah jam" walk-in, S11 "Ubah jam")
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->actingAs(Scenario::kasir());
    $this->area = Scenario::area('A1');
    $this->service = Scenario::service(60);
});

/** Query rel untuk layanan tes pada $date, dengan tambahan $extra. */
function railQuery(string $date, array $extra = []): string
{
    return '/kasir/jam-kosong?'.http_build_query([
        'service_id' => test()->service->id,
        'car_size' => 'sedang',
        'date' => $date,
        ...$extra,
    ]);
}

it('mengirim pecahan HTML rel dengan radio jam, tanpa tata letak halaman', function () {
    $this->get(railQuery('2026-12-08'))
        ->assertOk()
        ->assertSee('Pilih jam mulai')
        ->assertSee('name="time" value="09:00"', false)
        ->assertSee('Kosong')
        ->assertDontSee('<html', false);
});

it('hari ini: jam yang sudah lewat tampil nonaktif dengan tulisan Lewat', function () {
    $html = $this->get(railQuery('2026-12-07'))->assertOk()->assertSee('Lewat')->getContent();

    expect($html)
        ->toMatch('/value="08:00"[^>]*\sdisabled/')
        ->toMatch('/value="08:30"[^>]*\sdisabled/')
        ->not->toMatch('/value="09:00"[^>]*\sdisabled/');
});

it('jam yang bentrok tampil nonaktif dengan tulisan Penuh, bukan warna saja', function () {
    Scenario::booking($this->service, '2026-12-08 09:00'); // menempati 09.00-10.00 di satu-satunya area

    $html = $this->get(railQuery('2026-12-08'))->assertOk()->assertSee('Penuh')->getContent();

    expect($html)
        ->toMatch('/value="08:30"[^>]*\sdisabled/') // 08.30-09.30 menabrak 09.00
        ->toMatch('/value="09:00"[^>]*\sdisabled/')
        ->toMatch('/value="09:30"[^>]*\sdisabled/')
        ->not->toMatch('/value="08:00"[^>]*\sdisabled/')
        ->not->toMatch('/value="10:00"[^>]*\sdisabled/');
});

it('dengan booking: memakai layanan, ukuran, dan durasi pesanan itu serta tidak menghitung slotnya sendiri Penuh', function () {
    $booking = Scenario::booking($this->service, '2026-12-08 09:00');

    $html = $this->get('/kasir/jam-kosong?'.http_build_query(['booking' => $booking->id, 'date' => '2026-12-08', 'selected' => '09:00']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->not->toMatch('/value="09:00"[^>]*\sdisabled/')
        ->toMatch('/value="09:00"[^>]*\schecked/');
});

it('menandai jam terpilih awal (selected) hanya bila jam itu tersedia', function () {
    $html = $this->get(railQuery('2026-12-08', ['selected' => '10:00']))->getContent();
    expect($html)->toMatch('/value="10:00"[^>]*\schecked/');

    Scenario::booking($this->service, '2026-12-08 09:00');
    $full = $this->get(railQuery('2026-12-08', ['selected' => '09:00']))->getContent();
    expect($full)->not->toMatch('/value="09:00"[^>]*\schecked/');
});

it('isian tidak lengkap dijawab 422 berisi kalimat pendek, bukan pengalihan', function (string $url) {
    $this->get($url)
        ->assertStatus(422)
        ->assertSee('Pilihan layanan, ukuran, atau tanggal belum lengkap.')
        ->assertSee('role="alert"', false);
})->with([
    'tanpa parameter' => ['/kasir/jam-kosong'],
    'tanpa tanggal' => ['/kasir/jam-kosong?service_id=1&car_size=sedang'],
    'tanggal salah format' => ['/kasir/jam-kosong?service_id=1&car_size=sedang&date=besok'],
    'ukuran tidak dikenal' => ['/kasir/jam-kosong?service_id=1&car_size=raksasa&date=2026-12-08'],
    'pesanan tidak ada' => ['/kasir/jam-kosong?booking=999999&date=2026-12-08'],
]);

it('layanan nonaktif atau tidak ada dijawab 422 dengan alasannya', function () {
    $inactive = Service::factory()->create(['is_active' => false]);

    $this->get('/kasir/jam-kosong?'.http_build_query(['service_id' => $inactive->id, 'car_size' => 'sedang', 'date' => '2026-12-08']))
        ->assertStatus(422)
        ->assertSee('Layanan tidak ditemukan atau tidak aktif.');
});

it('tanggal yang tidak bisa dipesan menjelaskan alasannya', function (string $date) {
    app(BusinessSettings::class)->set('closed_weekdays', '1'); // Senin

    $this->get(railQuery($date))
        ->assertOk()
        ->assertSee('Tidak ada jam pada tanggal ini: bengkel tutup, tanggal sudah lewat, atau di luar batas pemesanan.');
})->with([
    'hari tutup' => ['2026-12-14'],
    'tanggal lewat' => ['2026-12-06'],
    'melewati batas pemesanan' => ['2027-02-01'],
]);

it('semua jam penuh diumumkan dengan tulisan, bukan hanya deretan tombol nonaktif', function () {
    WorkArea::query()->update(['is_active' => false]);

    $this->get(railQuery('2026-12-08'))
        ->assertOk()
        ->assertSee('Semua jam pada tanggal ini penuh.');
});
