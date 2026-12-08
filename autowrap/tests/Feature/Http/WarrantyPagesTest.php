<?php

use App\Enums\ClaimStatus;
use App\Enums\Stage;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WorkArea;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S14 Garansi dan keluhan (T-308, FR-15, UC-11)
|--------------------------------------------------------------------------
|
| Daftar garansi dengan pencarian dan filter Aktif/Kedaluwarsa, catat keluhan, ubah status dan catatan penanganan.
| Satu halaman memuat banyak formulir bernama sama, jadi galat dan isian harus jatuh di formulir yang dikirim saja.
| Akses peran (hanya Kasir) diuji di RouteAccessTest.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 7 Des 2026, 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
});

/** Garansi dari pesanan Selesai milik pelanggan dengan plat tertentu (nomor WhatsApp bawaan unik per panggilan). */
function garansiBaru(string $plate, string $customer, string $start, string $end, string $service = 'Coating', ?string $whatsapp = null): Warranty
{
    static $urutan = 0;

    $owner = Customer::factory()->create([
        'name' => $customer,
        'whatsapp' => $whatsapp ?? sprintf('628120%07d', ++$urutan),
    ]);
    $vehicle = Vehicle::factory()->create(['customer_id' => $owner->id, 'plate_number' => $plate]);
    $booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: $service), Stage::Selesai, [
        'customer_id' => $owner->id,
        'vehicle_id' => $vehicle->id,
    ]);

    return HttpScenario::warranty($booking, $start, $end);
}

/** Isian tersembunyi yang dibawa formulir keluhan. @return array<string, mixed> */
function garansiForm(Warranty $warranty, string $form, array $extra = [], string $q = '', string $saring = ''): array
{
    return [...$extra, 'q' => $q, 'saring' => $saring, '_garansi' => $warranty->id, '_form' => $form];
}

function garansiUrl(Warranty $warranty, array $query = []): string
{
    return route('garansi.index', $query, false).'#garansi-'.$warranty->id;
}

it('menampilkan garansi terbaru dulu dengan plat, layanan, pelanggan, masa berlaku, dan label Aktif atau Kedaluwarsa', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $lewat = garansiBaru('B 2222 BB', 'Citra Dewi', '2026-09-01', '2026-10-01', 'Wrapping');

    $page = $this->get('/garansi')
        ->assertOk()
        ->assertSee('Garansi dan keluhan')
        ->assertSeeInOrder(['D 1111 AA', 'B 2222 BB'])
        ->assertSeeText('Agus Santoso · berlaku 1 Des 2026 s.d. 31 Des 2026')
        ->assertSeeText('Citra Dewi · berlaku 1 Sep 2026 s.d. 1 Okt 2026')
        ->assertSee('Coating')
        ->assertSee('Wrapping')
        ->assertSee('Garansi terbaru dulu.');

    $dom = HttpScenario::dom($page->getContent());
    expect($dom->query('//li[@id="garansi-'.$aktif->id.'"]//span[contains(., "Aktif")]')->length)->toBe(1)
        ->and($dom->query('//li[@id="garansi-'.$aktif->id.'"]//span[contains(., "Kedaluwarsa")]')->length)->toBe(0)
        ->and($dom->query('//li[@id="garansi-'.$lewat->id.'"]//span[contains(., "Kedaluwarsa")]')->length)->toBe(1);
});

it('garansi masih berlaku pada hari terakhirnya dan baru Kedaluwarsa keesokan harinya', function () {
    $hariIni = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-11-07', '2026-12-07'); // NOW = 7 Des
    $kemarin = garansiBaru('B 2222 BB', 'Citra Dewi', '2026-11-06', '2026-12-06');

    $this->get('/garansi?status=aktif')->assertSee('D 1111 AA')->assertDontSee('B 2222 BB');
    $this->get('/garansi?status=kedaluwarsa')->assertSee('B 2222 BB')->assertDontSee('D 1111 AA');

    expect($hariIni->id)->not->toBe($kemarin->id);
});

it('menghitung keluhan yang belum selesai dan menamai ringkasan barisnya menurut isinya', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $lewat = garansiBaru('B 2222 BB', 'Citra Dewi', '2026-09-01', '2026-10-01');
    HttpScenario::claim($aktif, 'Cat mengelupas', ClaimStatus::Baru);
    HttpScenario::claim($aktif, 'Sudah dibereskan', ClaimStatus::Selesai);

    $page = $this->get('/garansi')->assertOk()->assertSeeText('1 keluhan belum selesai');
    $dom = HttpScenario::dom($page->getContent());

    expect(trim($dom->query('//li[@id="garansi-'.$aktif->id.'"]//summary')->item(0)->textContent))->toContain('Keluhan (2)')
        ->and(trim($dom->query('//li[@id="garansi-'.$lewat->id.'"]//summary')->item(0)->textContent))->toContain('Catat keluhan');
});

it('mencari menurut plat, nama pelanggan, atau nomor WhatsApp', function (string $term) {
    garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31', whatsapp: '6281234567890');
    garansiBaru('B 2222 BB', 'Citra Dewi', '2026-12-01', '2026-12-31', whatsapp: '6285511112222');

    $this->get('/garansi?'.http_build_query(['q' => $term]))
        ->assertOk()
        ->assertSeeText('1 garansi untuk “'.$term.'”.')
        ->assertSee('D 1111 AA')
        ->assertDontSee('B 2222 BB');
})->with([
    'plat tanpa spasi' => 'd1111aa',
    'potongan nama' => 'agus',
    'nomor berawalan 0' => '0812-3456',
]);

it('menggabungkan pencarian dengan filter dan menyebut keduanya di ringkasan hasil', function () {
    garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    garansiBaru('D 3333 CC', 'Agus Pratama', '2026-09-01', '2026-10-01');

    $this->get('/garansi?q=agus&status=kedaluwarsa')
        ->assertSeeText('1 garansi untuk “agus”, yang sudah kedaluwarsa.')
        ->assertSee('D 3333 CC')
        ->assertDontSee('D 1111 AA');
});

it('mengabaikan nilai filter yang tidak dikenal dan menandai tombol filter yang aktif dengan aria-pressed', function () {
    garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    garansiBaru('B 2222 BB', 'Citra Dewi', '2026-09-01', '2026-10-01');

    $this->get('/garansi?status=sembarang')->assertSee('D 1111 AA')->assertSee('B 2222 BB')->assertViewHas('status', fn (?string $status): bool => $status === null);

    $dom = HttpScenario::dom($this->get('/garansi?status=aktif')->getContent());

    expect($dom->query('//button[@name="status"][@value="aktif"][@aria-pressed="true"]')->length)->toBe(1)
        ->and($dom->query('//button[@name="status"][@value=""][@aria-pressed="false"]')->length)->toBe(1)
        ->and($dom->query('//form[@role="search"]//input[@type="hidden"][@name="status"][@value="aktif"]')->length)->toBe(1);
});

it('menjawab daftar kosong dengan ajakan, dan pencarian tanpa hasil dengan jalan keluar', function () {
    $this->get('/garansi')
        ->assertOk()
        ->assertSee('Belum ada garansi')
        ->assertSee('Garansi dibuat otomatis saat pesanan dengan layanan bergaransi diselesaikan.');

    garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');

    $this->get('/garansi?q=tidakada')
        ->assertOk()
        ->assertSee('Tidak ada garansi yang cocok')
        ->assertSee('Tampilkan semua garansi')
        ->assertSee('Hapus pencarian');
});

it('mencatat keluhan baru berstatus Baru, kembali ke daftar yang sama dengan baris terbuka dan pesan di barisnya', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    garansiBaru('B 2222 BB', 'Citra Dewi', '2026-09-01', '2026-10-01');

    $this->post(
        route('garansi.keluhan.store', $aktif, false),
        garansiForm($aktif, 'klaim-baru-'.$aktif->id, ['complaint' => 'Cat mengelupas di pintu kiri'], q: 'agus', saring: 'aktif'),
    )->assertRedirect(garansiUrl($aktif, ['q' => 'agus', 'status' => 'aktif']));

    $claim = WarrantyClaim::query()->sole();
    expect($claim->warranty_id)->toBe($aktif->id)
        ->and($claim->status)->toBe(ClaimStatus::Baru)
        ->and($claim->complaint)->toBe('Cat mengelupas di pintu kiri')
        ->and($claim->handling_note)->toBeNull();

    $html = $this->get(route('garansi.index', ['q' => 'agus', 'status' => 'aktif'], false))->assertOk()->getContent();
    $dom = HttpScenario::dom($html);
    $row = '//li[@id="garansi-'.$aktif->id.'"]';

    expect($dom->query($row.'//details[@open]')->length)->toBe(1)
        ->and($dom->query($row.'//*[@role="status"][contains(., "Keluhan untuk D 1111 AA tercatat dengan status Baru.")]')->length)->toBe(1)
        ->and(substr_count($html, 'tercatat dengan status Baru.'))->toBe(1) // di baris, tidak dobel di atas halaman
        ->and($dom->query($row.'//p[contains(., "Cat mengelupas di pintu kiri")]')->length)->toBe(1)
        ->and($dom->query($row.'//summary[contains(., "Keluhan (1)")]')->length)->toBe(1);
});

it('keluhan tetap bisa dicatat pada garansi yang sudah Kedaluwarsa, dengan keterangannya', function () {
    $lewat = garansiBaru('B 2222 BB', 'Citra Dewi', '2026-09-01', '2026-10-01');

    $this->post(route('garansi.keluhan.store', $lewat, false), garansiForm($lewat, 'klaim-baru-'.$lewat->id, ['complaint' => 'Retak di kap mesin']))
        ->assertRedirect(garansiUrl($lewat));

    expect(WarrantyClaim::query()->where('warranty_id', $lewat->id)->count())->toBe(1);

    $this->get('/garansi')->assertSee('Garansi ini sudah kedaluwarsa. Keluhan tetap bisa dicatat, dan Kasir yang memutuskan penanganannya.');
});

it('keluhan kosong ditolak di formulir garansi itu saja: baris terbuka, galat dan fokus hanya di sana', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $lain = garansiBaru('B 2222 BB', 'Citra Dewi', '2026-12-01', '2026-12-31');
    HttpScenario::claim($lain, 'Keluhan lama');

    $this->post(route('garansi.keluhan.store', $aktif, false), garansiForm($aktif, 'klaim-baru-'.$aktif->id, ['complaint' => '   ']))
        ->assertRedirect(garansiUrl($aktif))
        ->assertSessionHasErrors(['complaint' => 'Tulis keluhan pelanggan agar tercatat.']);

    expect(WarrantyClaim::query()->where('warranty_id', $aktif->id)->count())->toBe(0);

    $html = $this->get('/garansi')->assertOk()->getContent();
    $dom = HttpScenario::dom($html);

    expect($dom->query('//li[@id="garansi-'.$aktif->id.'"]//details[@open]')->length)->toBe(1)
        ->and($dom->query('//li[@id="garansi-'.$lain->id.'"]//details[@open]')->length)->toBe(0)
        ->and($dom->query('//li[@id="garansi-'.$aktif->id.'"]//*[@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//li[@id="garansi-'.$lain->id.'"]//*[@aria-invalid="true"]')->length)->toBe(0)
        ->and($dom->query('//textarea[@id="keluhan-baru-'.$aktif->id.'"][contains(@aria-describedby, "keluhan-baru-'.$aktif->id.'-error")]')->length)->toBe(1)
        ->and(substr_count($html, 'Tulis keluhan pelanggan agar tercatat.'))->toBe(1);
});

it('keluhan terlalu panjang ditolak dan teksnya kembali hanya di formulir yang dikirim', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $lain = garansiBaru('B 2222 BB', 'Citra Dewi', '2026-12-01', '2026-12-31');
    $panjang = str_repeat('x', 2001);

    $this->post(route('garansi.keluhan.store', $aktif, false), garansiForm($aktif, 'klaim-baru-'.$aktif->id, ['complaint' => $panjang]))
        ->assertSessionHasErrors(['complaint' => 'Keluhan maksimal 2000 karakter.']);

    $dom = HttpScenario::dom($this->get('/garansi')->getContent());

    expect($dom->query('//textarea[@id="keluhan-baru-'.$aktif->id.'"]')->item(0)->textContent)->toBe($panjang)
        ->and($dom->query('//textarea[@id="keluhan-baru-'.$lain->id.'"]')->item(0)->textContent)->toBe('');
});

it('mengubah status dan catatan penanganan, kembali ke daftar dengan pencarian dan filter yang sama', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $claim = HttpScenario::claim($aktif, 'Cat mengelupas');

    $this->patch(
        route('garansi.keluhan.update', $claim, false),
        garansiForm($aktif, 'klaim-ubah-'.$claim->id, ['status' => 'diproses', 'handling_note' => 'Dijadwalkan perbaikan hari Sabtu'], q: 'agus', saring: 'aktif'),
    )->assertRedirect(garansiUrl($aktif, ['q' => 'agus', 'status' => 'aktif']));

    $claim->refresh();
    expect($claim->status)->toBe(ClaimStatus::Diproses)
        ->and($claim->handling_note)->toBe('Dijadwalkan perbaikan hari Sabtu');

    $html = $this->get(route('garansi.index', ['q' => 'agus', 'status' => 'aktif'], false))->getContent();
    $dom = HttpScenario::dom($html);
    $row = '//li[@id="garansi-'.$aktif->id.'"]';

    expect($dom->query($row.'//details[@open]')->length)->toBe(1)
        ->and($dom->query($row.'//*[@role="status"][contains(., "Keluhan untuk D 1111 AA diperbarui: Diproses.")]')->length)->toBe(1)
        ->and($dom->query($row.'//select[@id="status-keluhan-'.$claim->id.'"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('diproses')
        ->and($dom->query($row.'//textarea[@id="catatan-keluhan-'.$claim->id.'"]')->item(0)->textContent)->toBe('Dijadwalkan perbaikan hari Sabtu');
});

it('catatan yang dikosongkan menghapus catatan, dan keluhan Selesai dapat dibuka kembali', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $claim = HttpScenario::claim($aktif, 'Cat mengelupas', ClaimStatus::Selesai, 'Sudah ditangani');

    $this->patch(route('garansi.keluhan.update', $claim, false), garansiForm($aktif, 'klaim-ubah-'.$claim->id, ['status' => 'baru', 'handling_note' => '']))
        ->assertRedirect(garansiUrl($aktif));

    $claim->refresh();
    expect($claim->status)->toBe(ClaimStatus::Baru)->and($claim->handling_note)->toBeNull();
});

it('menolak status asing dan catatan terlalu panjang di formulir keluhan itu saja', function (array $input, string $field, string $message) {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    $pertama = HttpScenario::claim($aktif, 'Keluhan pertama');
    $kedua = HttpScenario::claim($aktif, 'Keluhan kedua');

    $this->patch(route('garansi.keluhan.update', $pertama, false), garansiForm($aktif, 'klaim-ubah-'.$pertama->id, $input))
        ->assertRedirect(garansiUrl($aktif))
        ->assertSessionHasErrors([$field => $message]);

    expect($pertama->fresh()->status)->toBe(ClaimStatus::Baru);

    $dom = HttpScenario::dom($this->get('/garansi')->getContent());

    expect($dom->query('//form[@action="'.route('garansi.keluhan.update', $pertama).'"]//*[@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//form[@action="'.route('garansi.keluhan.update', $kedua).'"]//*[@aria-invalid="true"]')->length)->toBe(0);
})->with([
    'status asing' => [['status' => 'tuntas', 'handling_note' => ''], 'status', 'Pilih status penanganan: Baru, Diproses, atau Selesai.'],
    'status kosong' => [['handling_note' => ''], 'status', 'Pilih status penanganan: Baru, Diproses, atau Selesai.'],
    'catatan terlalu panjang' => [['status' => 'diproses', 'handling_note' => str_repeat('c', 2001)], 'handling_note', 'Catatan penanganan maksimal 2000 karakter.'],
]);

it('menampilkan setiap keluhan dengan status berikut ikonnya, waktu dicatat, dan teks yang aman dari HTML', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');
    HttpScenario::claim($aktif, '<b>Cat</b> mengelupas', ClaimStatus::Baru);
    HttpScenario::claim($aktif, 'Sedang dikerjakan', ClaimStatus::Diproses);
    HttpScenario::claim($aktif, 'Beres', ClaimStatus::Selesai);

    $html = $this->get('/garansi')->assertOk()->assertSeeText('Dicatat 7 Des 2026, 08.30')->getContent();

    expect($html)->not->toContain('<b>Cat</b>')
        ->and($html)->toContain('&lt;b&gt;Cat&lt;/b&gt; mengelupas');

    $dom = HttpScenario::dom($html);
    foreach (['Baru', 'Diproses', 'Selesai'] as $label) {
        expect($dom->query('//li[@id="garansi-'.$aktif->id.'"]//li//span[contains(@class, "rounded-control")][normalize-space()="'.$label.'"]')->length)->toBe(1);
    }
});

it('baris punya jangkar dan jarak gulir agar tidak tertutup bilah atas di ponsel', function () {
    $aktif = garansiBaru('D 1111 AA', 'Agus Santoso', '2026-12-01', '2026-12-31');

    $this->get('/garansi')
        ->assertSee('id="garansi-'.$aktif->id.'"', false)
        ->assertSee('scroll-mt-12', false);
});

it('tidak menambah query per garansi: keluhan dan relasi dimuat sekaligus', function () {
    $measure = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get('/garansi')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $satu = garansiBaru('D 1000 AA', 'Pelanggan Satu', '2026-12-01', '2026-12-31', whatsapp: '6281200000010');
    HttpScenario::claim($satu);
    $this->get('/garansi')->assertOk(); // pemanasan
    $sedikit = $measure();

    foreach (range(1, 5) as $i) {
        $garansi = garansiBaru(sprintf('D %d000 BB', $i), 'Pelanggan '.$i, '2026-12-01', '2026-12-31', whatsapp: sprintf('62812000010%02d', $i));
        HttpScenario::claim($garansi);
        HttpScenario::claim($garansi, 'Keluhan kedua', ClaimStatus::Diproses);
    }

    expect($measure())->toBe($sedikit);
});

it('daftar dibatasi 100 garansi dengan keterangannya', function () {
    $service = Scenario::warrantyService(30, null);
    $area = WorkArea::factory()->create(); // pabrik memberi nama area unik 1 s.d. 99, jadi satu area dipakai bersama

    foreach (range(1, 101) as $ignored) {
        HttpScenario::warranty(
            Scenario::pricedBooking(100000, $service, Stage::Selesai, ['work_area_id' => $area->id]),
            '2026-12-01',
            '2026-12-31',
        );
    }

    $this->get('/garansi')
        ->assertOk()
        ->assertSee('Menampilkan 100 garansi terbaru. Persempit pencarian untuk melihat yang lain.')
        ->assertViewHas('rows', fn (array $rows): bool => count($rows) === 100);
});
