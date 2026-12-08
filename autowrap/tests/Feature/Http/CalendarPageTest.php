<?php

use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingSlot;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S9 Kalender (FR-05.1, FR-05.2, UC-09)
|--------------------------------------------------------------------------
|
| Kasir dan Pemilik; Teknisi ditolak (403). Hari = tabel jam x area, pekan = tabel area x hari. Isi jadwal dan aturan hari
| tutup diuji di CalendarServiceTest; di sini yang diuji adalah halamannya: akses, isi sel, tautan, area di HP, dan pesan
| bila tanggal dari URL tidak sah. Waktu tes: Senin 7 Des 2026 08.30, jam buka 08.00-21.00.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->pemilik = Scenario::pemilik();
    $this->a1 = Scenario::area('A1');
    $this->a2 = Scenario::area('A2');
});

/**
 * Pesanan dengan slot yang sungguh dipegang di $area, dengan nama pelanggan dan layanan yang mudah dicari di HTML.
 */
function jadwal(WorkArea $area, string $start, int $minutes = 60, Stage $stage = Stage::Menunggu, ?User $teknisi = null, string $plat = 'D 1234 AB', string $pelanggan = 'Budi Santoso'): Booking
{
    $booking = HttpScenario::booking($start, $stage, $teknisi, $plat, $minutes, ['work_area_id' => $area->id]);
    $booking->customer->update(['name' => $pelanggan]);
    $booking->service->update(['name' => 'Poles Body']);

    foreach (TimeHelper::slotsBetween($booking->start_at, $booking->end_at) as $slot) {
        BookingSlot::query()->create(['booking_id' => $booking->id, 'work_area_id' => $area->id, 'slot_start' => $slot]);
    }

    return $booking;
}

/** Teks satu simpul tanpa spasi berlebih. */
function teksKalender(?DOMNode $node): string
{
    return $node === null ? '' : trim(preg_replace('/\s+/', ' ', $node->textContent));
}

// Akses -------------------------------------------------------------------------------------------

it('menolak tamu dan Teknisi, dan mengizinkan Kasir serta Pemilik pada tampilan hari dan pekan', function () {
    foreach (['/kalender', '/kalender?tampilan=pekan'] as $url) {
        $this->get($url)->assertRedirect('/login');
    }

    foreach (['/kalender', '/kalender?tampilan=pekan&tanggal=2026-12-09'] as $url) {
        $this->actingAs(Scenario::teknisi())->get($url)->assertForbidden();
        $this->actingAs($this->kasir)->get($url)->assertOk();
        $this->actingAs($this->pemilik)->get($url)->assertOk();
    }
});

// Tampilan hari -----------------------------------------------------------------------------------

it('menampilkan tabel jam x area dengan sel pesanan yang membentang slotnya dan sel kosong yang tertulis', function () {
    $dikerjakan = jadwal($this->a1, '2026-12-07 10:00', 60, Stage::Dikerjakan, Scenario::teknisi(['name' => 'Dedi Teknisi']), 'D 1234 AB', 'Budi Santoso');
    $menunggu = jadwal($this->a2, '2026-12-07 09:00', 90, Stage::Menunggu, null, 'B 5678 CD', 'Sari Wulandari');

    $response = $this->actingAs($this->kasir)->get('/kalender')
        ->assertOk()
        ->assertSee('<title>Kalender - 317 Autowrap</title>', false)
        ->assertSeeText('Senin, 7 Des 2026')
        ->assertSeeText('Budi Santoso')
        ->assertSeeText('Teknisi: Dedi Teknisi')
        ->assertSeeText('Belum ada teknisi')
        ->assertSeeText('Sentuh pesanan untuk membuka detailnya.');
    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//h1')->item(0)->textContent)->toBe('Kalender')
        ->and($dom->query('//table')->length)->toBe(1)
        ->and($dom->query('//table/thead//th[@scope="col"]')->length)->toBe(3)
        ->and($dom->query('//table/tbody/tr')->length)->toBe(26)
        ->and($dom->query('//table/tbody/tr/th[@scope="row"]')->length)->toBe(26)
        ->and(teksKalender($dom->query('//table/tbody/tr[1]/th')->item(0)))->toBe('08.00')
        ->and($dom->query('//td[@rowspan="2"]')->length)->toBe(1)
        ->and($dom->query('//td[@rowspan="3"]')->length)->toBe(1)
        ->and(teksKalender($dom->query('//td[@rowspan="2"]')->item(0)))->toContain('D 1234 AB')->toContain('Poles Body')->toContain('Budi Santoso')->toContain('10.00-11.00')->toContain('Dikerjakan')
        ->and(teksKalender($dom->query('//td[@rowspan="3"]')->item(0)))->toContain('B 5678 CD')->toContain('09.00-10.30')->toContain('Menunggu')
        ->and($dom->query('//td[@rowspan]//span[contains(@class, "hatch-full")]')->length)->toBe(2)
        ->and($dom->query('//table/tbody/tr/td[not(@rowspan)]')->length)->toBe(47)
        ->and($dom->query('//table/tbody/tr/td[not(@rowspan)]/span[contains(@class, "sr-only")][starts-with(normalize-space(.), "Kosong")]')->length)->toBe(47);

    // Ringkasan: 2 pesanan, 2 + 3 = 5 dari 52 slot.
    $cards = collect($dom->query('//dl/div'))->map(fn ($node) => teksKalender($node))->all();

    expect($cards[0])->toBe('Pesanan 2')
        ->and($cards[1])->toContain('Slot terisi 5 dari 52')->toContain('10% terpakai')
        ->and($cards[2])->toBe('Terlambat 0');

    expect($dikerjakan->id)->not->toBe($menunggu->id);
});

it('menandai baris sekarang, slot yang sudah lewat, dan pesanan yang terlambat dengan teks', function () {
    jadwal($this->a1, '2026-12-07 07:00', 60, Stage::Dikerjakan, null, 'D 1111 AA');
    jadwal($this->a1, '2026-12-07 14:00', 60, Stage::Menunggu, null, 'D 2222 BB');

    $response = $this->actingAs($this->kasir)->get('/kalender')->assertOk()->assertSeeText('Terlambat');
    $dom = HttpScenario::dom($response->getContent());

    // Pesanan 07.00-08.00 jatuh sebelum jam buka: rel diperluas, jadi 28 baris (07.00 sampai 20.30).
    expect($dom->query('//table/tbody/tr')->length)->toBe(28)
        ->and(teksKalender($dom->query('//table/tbody/tr[1]/th')->item(0)))->toBe('07.00')
        ->and($dom->query('//tr[@data-now]')->length)->toBe(1)
        ->and(teksKalender($dom->query('//tr[@data-now]/th[@aria-current="time"]')->item(0)))->toBe('08.30 Sekarang')
        ->and($dom->query('//td[contains(., "D 1111 AA")]//span[contains(., "Terlambat")]')->length)->toBe(1)
        ->and($dom->query('//td[contains(., "D 2222 BB")]//span[contains(., "Terlambat")]')->length)->toBe(0)
        ->and($dom->query('//td/span[contains(@class, "sr-only")][contains(., "di luar jam buka")]')->length)->toBeGreaterThan(0)
        ->and($dom->query('//td/span[contains(@class, "sr-only")][contains(., "sudah lewat")]')->length)->toBeGreaterThan(0)
        ->and(collect($dom->query('//dl/div'))->map(fn ($node) => teksKalender($node))->all()[2])->toBe('Terlambat 1');
});

it('menaut sel pesanan ke detail hanya untuk Kasir, dengan nama yang menyebut layanan, jam, dan tahap', function () {
    $booking = jadwal($this->a1, '2026-12-07 10:00', 60, Stage::Menunggu, null, 'D 1234 AB');
    $detail = route('kasir.pesanan.show', $booking);

    $kasir = HttpScenario::dom($this->actingAs($this->kasir)->get('/kalender')->assertOk()->getContent());
    $link = $kasir->query('//td[@rowspan]//a[@href="'.$detail.'"]');

    expect($link->length)->toBe(1)
        ->and(teksKalender($link->item(0)))->toContain('D 1234 AB')->toContain('Poles Body')->toContain('10.00-11.00')->toContain('Menunggu')->toContain('Buka detail pesanan '.$booking->booking_code)
        ->and($kasir->query('//td[@rowspan]//a')->length)->toBe(1);

    $pemilik = $this->actingAs($this->pemilik)->get('/kalender')->assertOk()
        ->assertSeeText('D 1234 AB')
        ->assertDontSeeText('Sentuh pesanan untuk membuka detailnya.')
        ->assertDontSee($detail, false);

    expect(HttpScenario::dom($pemilik->getContent())->query('//td[@rowspan]//a')->length)->toBe(0);
});

it('menyediakan tab tampilan, tombol pindah hari, dan pemilih tanggal yang saling menaut', function () {
    $response = $this->actingAs($this->kasir)->get('/kalender?tampilan=hari&tanggal=2026-12-10')->assertOk()->assertSeeText('Kamis, 10 Des 2026');
    $dom = HttpScenario::dom($response->getContent());
    $base = fn (string $view, string $date) => route('kalender', ['tampilan' => $view, 'tanggal' => $date]);

    expect($dom->query('//nav[@aria-label="Jenis tampilan kalender"]//a[@aria-current="page"]')->item(0)->textContent)->toBe('Hari')
        ->and($dom->query('//nav[@aria-label="Jenis tampilan kalender"]//a[@href="'.$base('pekan', '2026-12-10').'"]')->length)->toBe(1)
        ->and($dom->query('//*[@role="group"][@aria-label="Pindah tanggal"]//a[@href="'.$base('hari', '2026-12-09').'"]')->length)->toBe(1)
        ->and($dom->query('//*[@role="group"][@aria-label="Pindah tanggal"]//a[@href="'.$base('hari', '2026-12-11').'"]')->length)->toBe(1)
        ->and($dom->query('//*[@role="group"][@aria-label="Pindah tanggal"]//a[@href="'.$base('hari', '2026-12-07').'"]')->length)->toBe(1)
        ->and($dom->query('//form[@method="GET"][@action="'.route('kalender').'"]//input[@name="tanggal"][@value="2026-12-10"]')->length)->toBe(1)
        ->and($dom->query('//form[@method="GET"]//input[@type="hidden"][@name="tampilan"][@value="hari"]')->length)->toBe(1)
        ->and($dom->query('//label[@for="tanggal"]')->length)->toBe(1);

    $today = HttpScenario::dom($this->actingAs($this->kasir)->get('/kalender')->getContent());

    expect(teksKalender($today->query('//*[@role="group"][@aria-label="Pindah tanggal"]')->item(0)))->not->toContain('Hari ini')
        ->and($today->query('//*[@role="group"][@aria-label="Pindah tanggal"]//a')->length)->toBe(2);
});

it('memperlihatkan satu area di HP lewat tautan area dan semua area dari md ke atas', function () {
    jadwal($this->a1, '2026-12-07 10:00', 60, Stage::Menunggu, null, 'D 1111 AA');
    jadwal($this->a2, '2026-12-07 11:00', 60, Stage::Menunggu, null, 'D 2222 BB');

    $dom = HttpScenario::dom($this->actingAs($this->kasir)->get('/kalender?area='.$this->a2->id)->assertOk()->getContent());
    $nav = '//nav[@aria-label="Pilih area kerja"]';

    expect($dom->query($nav.'//a')->length)->toBe(2)
        ->and(teksKalender($dom->query($nav.'//a[@aria-current="true"]')->item(0)))->toBe('A2')
        ->and($dom->query($nav.'//a[@href="'.route('kalender', ['tampilan' => 'hari', 'tanggal' => '2026-12-07', 'area' => $this->a1->id]).'"]')->length)->toBe(1)
        ->and($dom->query('//thead//th[@scope="col"][contains(@class, "max-md:hidden")]')->length)->toBe(1)
        ->and(teksKalender($dom->query('//thead//th[@scope="col"][contains(@class, "max-md:hidden")]')->item(0)))->toContain('A1')
        ->and($dom->query('//td[contains(., "D 1111 AA")][contains(@class, "max-md:hidden")]')->length)->toBe(1)
        ->and($dom->query('//td[contains(., "D 2222 BB")][not(contains(@class, "max-md:hidden"))]')->length)->toBe(1)
        ->and($dom->query('//form//input[@name="area"][@value="'.$this->a2->id.'"]')->length)->toBe(1);

    $default = HttpScenario::dom($this->actingAs($this->kasir)->get('/kalender?area=999')->getContent());

    expect(teksKalender($default->query($nav.'//a[@aria-current="true"]')->item(0)))->toBe('A1')
        ->and($default->query('//td[contains(., "D 2222 BB")][contains(@class, "max-md:hidden")]')->length)->toBe(1);
});

it('menampilkan area nonaktif hanya bila masih punya pesanan pada hari itu', function () {
    $lama = Scenario::area('A3', false);
    Scenario::area('A4', false);
    jadwal($lama, '2026-12-07 10:00', 60, Stage::Menunggu, null, 'D 3333 CC');

    $dom = HttpScenario::dom($this->actingAs($this->pemilik)->get('/kalender')->assertOk()->getContent());
    $headers = collect($dom->query('//thead//th[@scope="col"]'))->map(fn ($node) => teksKalender($node))->all();

    expect($headers)->toHaveCount(4)
        ->and($headers[3])->toContain('A3')->toContain('Nonaktif')
        ->and(implode(' ', $headers))->not->toContain('A4');
});

it('menjelaskan hari tutup dan hari libur, dan tetap menampilkan pesanan yang sudah ada', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '0');
    Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);

    $minggu = $this->actingAs($this->kasir)->get('/kalender?tanggal=2026-12-13')->assertOk()
        ->assertSeeText('Bengkel tutup pada tanggal ini')
        ->assertSeeText('Tutup setiap hari Minggu.');

    expect(HttpScenario::dom($minggu->getContent())->query('//table')->length)->toBe(0);

    $libur = $this->actingAs($this->kasir)->get('/kalender?tanggal=2026-12-25')->assertOk()->assertSeeText('Libur: Natal.');

    expect(HttpScenario::dom($libur->getContent())->query('//table')->length)->toBe(0);

    // Pesanan yang dibuat sebelum tanggal itu ditandai libur tetap tampil: rel diperluas memuat semuanya.
    jadwal($this->a1, '2026-12-25 10:00', 60, Stage::Menunggu, null, 'D 4444 DD');

    $ada = $this->actingAs($this->kasir)->get('/kalender?tanggal=2026-12-25')->assertOk()
        ->assertSeeText('Libur: Natal.')
        ->assertSeeText('Pesanan yang sudah ada tetap tampil di bawah.')
        ->assertSeeText('D 4444 DD');
    $dom = HttpScenario::dom($ada->getContent());

    expect($dom->query('//table/tbody/tr')->length)->toBe(2)
        ->and($dom->query('//td/span[contains(@class, "sr-only")][contains(., "di luar jam buka")]')->length)->toBe(2);
});

it('menampilkan keterangan kosong bila belum ada area kerja aktif', function () {
    WorkArea::query()->delete();

    $this->actingAs($this->pemilik)->get('/kalender')->assertOk()
        ->assertSeeText('Belum ada area kerja yang aktif.')
        ->assertDontSee('<table', false);
    $this->actingAs($this->pemilik)->get('/kalender?tampilan=pekan')->assertOk()
        ->assertSeeText('Belum ada area kerja yang aktif.');
});

// Tampilan pekan ----------------------------------------------------------------------------------

it('menampilkan pekan Senin sampai Minggu dengan jumlah pesanan, slot terisi, dan hari tutup per area', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '0');
    jadwal($this->a1, '2026-12-07 10:00', 60, Stage::Menunggu, null, 'D 1111 AA');
    jadwal($this->a1, '2026-12-09 09:00', 120, Stage::Menunggu, null, 'D 2222 BB');
    jadwal($this->a2, '2026-12-09 13:00', 30, Stage::Menunggu, null, 'D 3333 CC');
    jadwal($this->a1, '2026-12-14 10:00', 60, Stage::Menunggu, null, 'D 9999 ZZ');

    $response = $this->actingAs($this->kasir)->get('/kalender?tampilan=pekan&tanggal=2026-12-09')->assertOk()
        ->assertSeeText('7 Des 2026 s.d. 13 Des 2026')
        ->assertDontSeeText('D 9999 ZZ');
    $dom = HttpScenario::dom($response->getContent());
    $headers = collect($dom->query('//table/thead//th[@scope="col"]'))->map(fn ($node) => teksKalender($node))->all();
    $rowA1 = collect($dom->query('//table/tbody/tr[th[contains(., "A1")]]/td'))->map(fn ($node) => teksKalender($node))->all();
    $rowA2 = collect($dom->query('//table/tbody/tr[th[contains(., "A2")]]/td'))->map(fn ($node) => teksKalender($node))->all();
    $footer = collect($dom->query('//table/tfoot/tr/td'))->map(fn ($node) => teksKalender($node))->all();

    expect($headers)->toHaveCount(8)
        ->and($headers[0])->toBe('Area')
        ->and($headers[1])->toContain('Sen')->toContain('7 Des')
        ->and($headers[7])->toContain('Min')->toContain('13 Des')->toContain('Tutup')
        ->and($rowA1)->toHaveCount(7)
        ->and($rowA1[0])->toBe('1 pesanan 2 dari 26 slot')
        ->and($rowA1[1])->toBe('Kosong 0 dari 26 slot')
        ->and($rowA1[2])->toBe('1 pesanan 4 dari 26 slot')
        ->and($rowA1[6])->toBe('Tutup')
        ->and($rowA2[2])->toBe('1 pesanan 1 dari 26 slot')
        ->and($footer[0])->toBe('1 pesanan 4% terpakai')
        ->and($footer[2])->toBe('2 pesanan 10% terpakai')
        ->and($footer[6])->toBe('Tutup')
        ->and($dom->query('//table/tbody//div[@aria-hidden="true"][contains(@class, "grid-flow-col")]')->length)->toBe(12)
        ->and($dom->query('//table/tbody/tr[th[contains(., "A1")]]/td[3]//div[@aria-hidden="true"]/span')->length)->toBe(26)
        ->and($dom->query('//table/tbody/tr[th[contains(., "A1")]]/td[3]//div[@aria-hidden="true"]/span[contains(@class, "bg-action")]')->length)->toBe(4);

    $cards = collect($dom->query('//dl/div'))->map(fn ($node) => teksKalender($node))->all();

    expect($cards[0])->toBe('Pesanan 3')
        ->and($cards[1])->toContain('Slot terisi 7 dari 312')->toContain('2% terpakai')
        ->and($cards[2])->toBe('Hari tutup 1');
});

it('menaut kepala hari di pekan ke tampilan hari, menandai hari ini, dan memindahkan pekan', function () {
    $dom = HttpScenario::dom($this->actingAs($this->pemilik)->get('/kalender?tampilan=pekan&tanggal=2026-12-09')->assertOk()->getContent());
    $base = fn (string $view, string $date) => route('kalender', ['tampilan' => $view, 'tanggal' => $date]);

    expect($dom->query('//table/thead//th[@aria-current="date"]')->length)->toBe(1)
        ->and(teksKalender($dom->query('//table/thead//th[@aria-current="date"]')->item(0)))->toContain('Sen')->toContain('Hari ini')
        ->and($dom->query('//table/thead//th/a[@href="'.$base('hari', '2026-12-08').'"]')->length)->toBe(1)
        ->and($dom->query('//table/thead//th/a')->length)->toBe(7)
        ->and($dom->query('//nav[@aria-label="Jenis tampilan kalender"]//a[@aria-current="page"]')->item(0)->textContent)->toBe('Pekan')
        ->and($dom->query('//*[@role="group"][@aria-label="Pindah tanggal"]//a[@href="'.$base('pekan', '2026-12-02').'"]')->length)->toBe(1)
        ->and($dom->query('//*[@role="group"][@aria-label="Pindah tanggal"]//a[@href="'.$base('pekan', '2026-12-16').'"]')->length)->toBe(1)
        ->and(teksKalender($dom->query('//*[@role="group"][@aria-label="Pindah tanggal"]')->item(0)))->toContain('Pekan sebelumnya')->toContain('Pekan berikutnya')->not->toContain('Pekan ini')
        ->and($dom->query('//*[@role="region"][@tabindex="0"][@aria-label]')->length)->toBe(1);

    $next = HttpScenario::dom($this->actingAs($this->pemilik)->get('/kalender?tampilan=pekan&tanggal=2026-12-16')->getContent());

    expect($next->query('//table/thead//th[@aria-current="date"]')->length)->toBe(0)
        ->and(teksKalender($next->query('//*[@role="group"][@aria-label="Pindah tanggal"]')->item(0)))->toContain('Pekan ini');
});

// Tanggal tidak sah -------------------------------------------------------------------------------

it('menampilkan hari ini bersama alasannya bila tanggal dari URL tidak sah, dan tidak pernah galat 500', function () {
    foreach (['2026-02-31', 'kemarin', '1999-12-31', '2101-01-01'] as $bad) {
        $response = $this->actingAs($this->kasir)->get('/kalender?tanggal='.$bad)->assertOk()
            ->assertSeeText('Kalender tidak bisa ditampilkan sesuai permintaan')
            ->assertSeeText('Yang tampil sekarang adalah jadwal hari ini.')
            ->assertSeeText('Senin, 7 Des 2026');

        expect(HttpScenario::dom($response->getContent())->query('//table')->length)->toBe(1);
    }

    $this->actingAs($this->kasir)->get('/kalender?tampilan=pekan&tanggal=2026-13-01')->assertOk()
        ->assertSeeText('Tanggal kalender tidak valid')
        ->assertSeeText('Yang tampil sekarang adalah jadwal pekan ini.')
        ->assertSeeText('7 Des 2026 s.d. 13 Des 2026');

    // Parameter berbentuk larik atau tampilan yang tidak dikenal diperlakukan seperti tidak diisi.
    $this->actingAs($this->kasir)->get('/kalender?tanggal[]=2026-12-10&tampilan[]=pekan&area[]=1')->assertOk()->assertSeeText('Senin, 7 Des 2026');
    $this->actingAs($this->kasir)->get('/kalender?tampilan=bulan')->assertOk()->assertSeeText('Senin, 7 Des 2026');
});

// Tombol dari papan antrean -----------------------------------------------------------------------

it('menaut papan antrean Kasir ke kalender lewat tombol Kalender di kepala halaman', function () {
    $dom = HttpScenario::dom($this->actingAs($this->kasir)->get('/kasir/antrean')->assertOk()->getContent());
    $button = $dom->query('//main//header//a[@href="'.route('kalender').'"]');

    expect($button->length)->toBe(1)
        ->and(teksKalender($button->item(0)))->toBe('Kalender');
});
