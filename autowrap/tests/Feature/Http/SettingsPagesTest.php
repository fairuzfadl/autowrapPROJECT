<?php

use App\Enums\Stage;
use App\Models\BusinessSetting;
use App\Models\Holiday;
use App\Models\User;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S19 Pengaturan (FR-02.3, FR-23.4)
|--------------------------------------------------------------------------
|
| Hanya Pemilik. Aturan pesanan mendatang (jam, hari tutup, libur, area) dijaga BusinessSettingsService dan WorkAreaService;
| di sini halaman menampilkan isian dan alasannya, dan setiap perubahan lewat HTTP (jalan baik dan pelanggaran aturan).
| Matriks akses semua rute ada di RouteAccessTest.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->pemilik = User::factory()->pemilik()->create(['name' => 'Rina Pemilik']);
});

/** Nilai pengaturan tersimpan langsung dari tabel, tanpa lewat cache. */
function savedSetting(string $key): ?string
{
    return BusinessSetting::query()->where('key', $key)->value('value');
}

// Akses -------------------------------------------------------------------------------------------

it('menolak tamu, Kasir, dan Teknisi dari halaman pengaturan dan setiap perubahannya', function () {
    $area = Scenario::area('A1');
    $holiday = Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);

    $this->get('/pemilik/pengaturan')->assertRedirect('/login');

    foreach ([Scenario::kasir(), Scenario::teknisi()] as $staff) {
        $this->actingAs($staff);

        $this->get('/pemilik/pengaturan')->assertForbidden();
        $this->patch('/pemilik/pengaturan/profil', ['business_name' => 'Dibajak', 'whatsapp' => '081234567890'])->assertForbidden();
        $this->patch('/pemilik/pengaturan/jam', ['open_time' => '10:00', 'close_time' => '20:00', 'max_advance_days' => '7'])->assertForbidden();
        $this->post('/pemilik/pengaturan/libur', ['date' => '2026-12-31'])->assertForbidden();
        $this->delete('/pemilik/pengaturan/libur/'.$holiday->id)->assertForbidden();
        $this->post('/pemilik/pengaturan/area', ['name' => 'A9'])->assertForbidden();
        $this->patch('/pemilik/pengaturan/area/'.$area->id, ['name' => 'Dibajak'])->assertForbidden();
        $this->patch('/pemilik/pengaturan/area/'.$area->id.'/aktif', ['is_active' => '0'])->assertForbidden();
    }

    expect(savedSetting('business_name'))->toBeNull()
        ->and(savedSetting('open_time'))->toBe('08:00')
        ->and(Holiday::query()->count())->toBe(1)
        ->and(WorkArea::query()->count())->toBe(1)
        ->and($area->fresh()->name)->toBe('A1')
        ->and($area->fresh()->is_active)->toBeTrue();
});

// Tampilan ----------------------------------------------------------------------------------------

it('menampilkan empat bagian dengan isian sekarang, hari tutup berurut Senin dulu, dan panjang slot yang tetap', function () {
    $settings = app(BusinessSettings::class);
    $settings->set('business_name', 'Autowrap Bandung');
    $settings->set('address', 'Jl. Soekarno Hatta 317');
    $settings->set('whatsapp', '6281234567890');
    $settings->set('closed_weekdays', '0');
    Scenario::area('A1');
    Scenario::area('A2', false);
    Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);
    Holiday::query()->create(['date' => '2026-12-01', 'note' => 'Sudah lewat']);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')
        ->assertOk()
        ->assertSee('<title>Pengaturan - 317 Autowrap</title>', false)
        ->assertSeeText('Profil usaha')
        ->assertSeeText('Jam buka dan hari tutup')
        ->assertSeeText('Tanggal libur')
        ->assertSeeText('Area kerja')
        ->assertSeeText('30 menit')
        ->assertSeeText('Jumat, 25 Des 2026')
        ->assertSeeText('Natal')
        ->assertDontSeeText('Sudah lewat');

    $dom = HttpScenario::dom($response->getContent());
    $weekdays = collect($dom->query('//input[@name="closed_weekdays[]"]'))->map(fn ($node) => $node->getAttribute('value'))->all();

    expect($dom->query('//h1')->item(0)->textContent)->toBe('Pengaturan')
        ->and($dom->query('//section[@aria-labelledby]')->length)->toBe(4)
        ->and($dom->query('//nav[@aria-label="Bagian pengaturan"]//a')->length)->toBe(4)
        ->and($dom->query('//input[@name="business_name"]/@value')->item(0)->value)->toBe('Autowrap Bandung')
        ->and($dom->query('//textarea[@name="address"]')->item(0)->textContent)->toBe('Jl. Soekarno Hatta 317')
        ->and($dom->query('//input[@name="whatsapp"]/@value')->item(0)->value)->toBe('6281234567890')
        ->and($dom->query('//select[@name="open_time"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('08:00')
        ->and($dom->query('//select[@name="open_time"]/option[@selected]')->item(0)->textContent)->toBe('08.00')
        ->and($dom->query('//select[@name="close_time"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('21:00')
        ->and($dom->query('//input[@name="max_advance_days"]/@value')->item(0)->value)->toBe('30')
        ->and($dom->query('//input[@name="slot_minutes"]')->length)->toBe(0)
        ->and($weekdays)->toBe(['1', '2', '3', '4', '5', '6', '0'])
        ->and($dom->query('//input[@name="closed_weekdays[]"][@checked]')->length)->toBe(1)
        ->and($dom->query('//input[@id="tutup-0"][@checked]')->length)->toBe(1)
        ->and($dom->query('//div[@role="group"][@aria-label="Area A1"]')->length)->toBe(1)
        ->and($dom->query('//div[@role="group"][@aria-label="Area A2"]')->length)->toBe(1)
        ->and($dom->query('//form[@action="'.route('pemilik.pengaturan.profil').'"]/input[@name="_method"][@value="PATCH"]')->length)->toBe(1)
        ->and($dom->query('//form[@action="'.route('pemilik.pengaturan.jam').'"]/input[@name="_method"][@value="PATCH"]')->length)->toBe(1);
});

it('menampilkan daftar libur kosong dengan keterangan, tanpa daftar', function () {
    Scenario::area('A1');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk()
        ->assertSeeText('Belum ada tanggal libur yang akan datang.');

    expect(HttpScenario::dom($response->getContent())->query('//ul[@aria-label="Tanggal libur yang akan datang"]')->length)->toBe(0);
});

// Profil usaha ------------------------------------------------------------------------------------

it('menyimpan profil usaha dan menormalkan nomor WhatsApp', function () {
    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/profil', [
        'business_name' => '  317 Autowrap Bandung  ',
        'address' => 'Jl. Soekarno Hatta 317, Bandung',
        'map_url' => 'https://maps.example.com/autowrap',
        'whatsapp' => '0812-3456-7890',
    ])->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Profil usaha disimpan.');

    expect(savedSetting('business_name'))->toBe('317 Autowrap Bandung')
        ->and(savedSetting('address'))->toBe('Jl. Soekarno Hatta 317, Bandung')
        ->and(savedSetting('map_url'))->toBe('https://maps.example.com/autowrap')
        ->and(savedSetting('whatsapp'))->toBe('6281234567890');

    $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk()->assertSee('value="317 Autowrap Bandung"', false);
});

it('menolak profil yang tidak sah dengan semua galatnya sekaligus, menyimpan isian, dan menandai kolomnya', function () {
    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/profil', [
        'business_name' => '',
        'address' => '',
        'map_url' => 'ftp://peta.example.com',
        'whatsapp' => '123',
    ])->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHasErrors(['business_name', 'map_url', 'whatsapp']);

    expect(savedSetting('business_name'))->toBeNull()->and(savedSetting('map_url'))->toBeNull();

    $page = $this->actingAs($this->pemilik)->followingRedirects()->patch('/pemilik/pengaturan/profil', [
        'business_name' => '',
        'address' => 'Jl. Baru 1',
        'map_url' => 'ftp://peta.example.com',
        'whatsapp' => '123',
    ])->assertOk()
        ->assertSeeText('Perubahan belum tersimpan')
        ->assertSeeText('Nama usaha wajib diisi.');
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//input[@name="business_name"][@aria-invalid="true"][@aria-describedby="business_name-error"]')->length)->toBe(1)
        ->and($dom->query('//p[@id="business_name-error"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="map_url"][@value="ftp://peta.example.com"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="whatsapp"][@value="123"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//textarea[@name="address"]')->item(0)->textContent)->toBe('Jl. Baru 1');
});

// Jam buka dan hari tutup -------------------------------------------------------------------------

it('menyimpan jam buka, batas pemesanan, dan hari tutup mingguan', function () {
    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/jam', [
        'open_time' => '09:00',
        'close_time' => '20:30',
        'max_advance_days' => '14',
        'closed_weekdays' => ['0', '6'],
    ])->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Jam buka dan hari tutup disimpan. Berlaku untuk pemesanan berikutnya.');

    expect(savedSetting('open_time'))->toBe('09:00')
        ->and(savedSetting('close_time'))->toBe('20:30')
        ->and(savedSetting('max_advance_days'))->toBe('14')
        ->and(savedSetting('closed_weekdays'))->toBe('0,6');

    $dom = HttpScenario::dom($this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->getContent());

    expect($dom->query('//input[@name="closed_weekdays[]"][@checked]')->length)->toBe(2)
        ->and($dom->query('//input[@id="tutup-6"][@checked]')->length)->toBe(1)
        ->and($dom->query('//select[@name="open_time"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('09:00');
});

it('mengosongkan hari tutup bila tak satu pun dicentang, karena kotak yang tidak dicentang tidak terkirim', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '0,6');

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '08:00',
        'close_time' => '21:00',
        'max_advance_days' => '30',
    ])->assertRedirect(route('pemilik.pengaturan'))->assertSessionHas('ok');

    expect(savedSetting('closed_weekdays'))->toBe('');
});

it('menolak jam yang tidak sah dan mempertahankan isian, termasuk hari tutup yang baru dihapus centangnya', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '0');

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '20:00',
        'close_time' => '09:00',
        'max_advance_days' => '45',
    ])->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHasErrors(['close_time' => 'Jam tutup harus setelah jam buka.', 'max_advance_days']);

    expect(savedSetting('open_time'))->toBe('08:00')->and(savedSetting('closed_weekdays'))->toBe('0');

    $page = $this->actingAs($this->pemilik)->followingRedirects()->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '20:00',
        'close_time' => '09:00',
        'max_advance_days' => '45',
    ])->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//select[@name="close_time"][@aria-invalid="true"][@aria-describedby="close_time-error"]')->length)->toBe(1)
        ->and($dom->query('//select[@name="open_time"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('20:00')
        ->and($dom->query('//input[@name="max_advance_days"][@value="45"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="closed_weekdays[]"][@checked]')->length)->toBe(0);
});

it('menolak menutup ketujuh hari dan menandai kotak pertama dengan alasannya', function () {
    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '08:00',
        'close_time' => '21:00',
        'max_advance_days' => '30',
        'closed_weekdays' => ['0', '1', '2', '3', '4', '5', '6'],
    ])->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHasErrors(['closed_weekdays' => 'Minimal satu hari dalam seminggu harus buka.']);

    expect(savedSetting('closed_weekdays'))->toBe('');

    $page = $this->actingAs($this->pemilik)->followingRedirects()->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '08:00',
        'close_time' => '21:00',
        'max_advance_days' => '30',
        'closed_weekdays' => ['0', '1', '2', '3', '4', '5', '6'],
    ])->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//input[@name="closed_weekdays[]"][@checked]')->length)->toBe(7)
        ->and($dom->query('//input[@id="tutup-1"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//p[@id="hari-tutup-error"]')->length)->toBe(1)
        ->and($dom->query('//fieldset[@aria-describedby="hari-tutup-help hari-tutup-error"]')->length)->toBe(1);
});

it('menolak jam atau hari tutup yang membuat pesanan mendatang bentrok, dengan alasan di atas halaman', function () {
    $area = Scenario::area('A1');
    HttpScenario::booking('2026-12-07 08:00', Stage::Menunggu, null, 'D 1234 AB', 60, ['work_area_id' => $area->id]);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '09:00',
        'close_time' => '21:00',
        'max_advance_days' => '30',
    ])->assertRedirect(route('pemilik.pengaturan'))->assertSessionHas('error');

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '08:00',
        'close_time' => '21:00',
        'max_advance_days' => '30',
        'closed_weekdays' => ['1'],
    ])->assertRedirect(route('pemilik.pengaturan'))->assertSessionHas('error');

    expect(savedSetting('open_time'))->toBe('08:00')->and(savedSetting('closed_weekdays'))->toBe('');

    $page = $this->actingAs($this->pemilik)->followingRedirects()->patch('/pemilik/pengaturan/jam', [
        '_form' => 'jam',
        'open_time' => '09:00',
        'close_time' => '21:00',
        'max_advance_days' => '30',
    ])->assertOk()
        ->assertSeeText('Jam operasional 09:00-21:00 tidak dapat disimpan: ada 1 pesanan mendatang yang bentrok')
        ->assertSeeText('Pindahkan jadwal pesanan itu lebih dulu.');
    $dom = HttpScenario::dom($page->getContent());

    // Penolakan aturan tidak mengembalikan isian: halaman menampilkan nilai yang benar-benar tersimpan.
    expect($dom->query('//*[@data-flash]')->length)->toBe(1)
        ->and($dom->query('//select[@name="open_time"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('08:00')
        ->and($dom->query('//input[@name="closed_weekdays[]"][@checked]')->length)->toBe(0);
});

// Tanggal libur -----------------------------------------------------------------------------------

it('menambah tanggal libur bersama keterangannya, lalu menampilkannya dengan tombol hapus yang bernama', function () {
    Scenario::area('A1');

    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => '2026-12-25', 'note' => '  Natal  '])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Libur Jumat, 25 Des 2026 ditambahkan. Pemesanan pada tanggal itu ditutup.');

    $holiday = Holiday::query()->firstOrFail();

    expect($holiday->date->toDateString())->toBe('2026-12-25')->and($holiday->note)->toBe('Natal');

    $page = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk()
        ->assertSeeText('Jumat, 25 Des 2026')
        ->assertSeeText('Natal');
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//ul[@aria-label="Tanggal libur yang akan datang"]/li')->length)->toBe(1)
        ->and($dom->query('//form[@action="'.route('pemilik.libur.destroy', $holiday).'"]/input[@name="_method"][@value="DELETE"]')->length)->toBe(1)
        ->and(trim(preg_replace('/\s+/', ' ', $dom->query('//form[@action="'.route('pemilik.libur.destroy', $holiday).'"]//button/span[@data-btn-label]')->item(0)->textContent)))->toBe('Hapus libur Jumat, 25 Des 2026');
});

it('menambah libur tanpa keterangan dan menolak tanggal kosong, lewat, atau yang sudah libur', function () {
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => '2026-12-31', 'note' => ''])
        ->assertRedirect(route('pemilik.pengaturan'))->assertSessionHas('ok');

    expect(Holiday::query()->count())->toBe(1)->and(Holiday::query()->first()->note)->toBeNull();

    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => '', 'note' => 'Kosong'])
        ->assertSessionHasErrors(['date' => 'Tanggal libur tidak valid.']);
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => '2026-12-06'])
        ->assertSessionHasErrors(['date' => 'Tanggal libur harus hari ini atau sesudahnya.']);
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => '2026-12-31'])
        ->assertSessionHasErrors(['date' => 'Tanggal itu sudah ditandai libur.']);
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => ['2026-12-30']])
        ->assertSessionHasErrors('date');

    expect(Holiday::query()->count())->toBe(1);

    $page = $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/pengaturan/libur', ['date' => '2026-12-06', 'note' => 'Kemarin'])->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//input[@name="date"][@value="2026-12-06"][@aria-invalid="true"][@aria-describedby="libur-tanggal-error"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="note"][@value="Kemarin"]')->length)->toBe(1);
});

it('menolak libur pada tanggal yang masih punya pesanan mendatang dan tidak menyimpannya', function () {
    $area = Scenario::area('A1');
    HttpScenario::booking('2026-12-08 10:00', Stage::Menunggu, null, 'D 1234 AB', 60, ['work_area_id' => $area->id]);

    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/libur', ['date' => '2026-12-08', 'note' => 'Rapat'])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('error');

    expect(Holiday::query()->count())->toBe(0);

    $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/pengaturan/libur', ['date' => '2026-12-08', 'note' => 'Rapat'])
        ->assertOk()
        ->assertSeeText('Tanggal 8 Des 2026 tidak dapat ditandai libur: ada 1 pesanan mendatang yang bentrok');
});

it('menghapus tanggal libur dan memberi tahu bahwa tanggal itu buka lagi', function () {
    $holiday = Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']);

    $this->actingAs($this->pemilik)->delete('/pemilik/pengaturan/libur/'.$holiday->id)
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Libur Jumat, 25 Des 2026 dihapus. Tanggal itu buka lagi untuk pemesanan.');

    expect(Holiday::query()->count())->toBe(0);

    $this->actingAs($this->pemilik)->delete('/pemilik/pengaturan/libur/'.$holiday->id)->assertNotFound();
});

// Area kerja --------------------------------------------------------------------------------------

it('menambah area baru yang langsung aktif, dan menolak nama kosong, terlalu panjang, atau kembar', function () {
    Scenario::area('A1');

    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/area', ['_form' => 'area-baru', 'name' => ' A3 '])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Area A3 ditambahkan dan langsung dipakai untuk pesanan baru.');

    expect(WorkArea::query()->where('name', 'A3')->value('is_active'))->toBeTruthy();

    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/area', ['_form' => 'area-baru', 'name' => ''])
        ->assertSessionHasErrors(['name' => 'Nama area wajib diisi.']);
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/area', ['_form' => 'area-baru', 'name' => str_repeat('B', 21)])
        ->assertSessionHasErrors('name');
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/area', ['_form' => 'area-baru', 'name' => 'a1'])
        ->assertSessionHasErrors(['name' => 'Nama area sudah dipakai area lain.']);
    $this->actingAs($this->pemilik)->post('/pemilik/pengaturan/area', ['_form' => 'area-baru', 'name' => ['A4']])
        ->assertSessionHasErrors('name');

    expect(WorkArea::query()->count())->toBe(2);
});

it('menandai galat nama hanya pada formulir area yang dikirim: area baru atau satu baris ganti nama', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');

    $baru = $this->actingAs($this->pemilik)->followingRedirects()
        ->post('/pemilik/pengaturan/area', ['_form' => 'area-baru', 'name' => 'A1'])->assertOk();
    $dom = HttpScenario::dom($baru->getContent());

    expect($dom->query('//input[@name="name"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="area-baru-nama"][@aria-invalid="true"][@value="A1"][@aria-describedby="area-baru-nama-error"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="area-nama-'.$a1->id.'"][@value="A1"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="area-nama-'.$a2->id.'"][@value="A2"]')->length)->toBe(1);

    $ganti = $this->actingAs($this->pemilik)->followingRedirects()
        ->patch('/pemilik/pengaturan/area/'.$a2->id, ['_area' => $a2->id, 'name' => 'A1'])->assertOk();
    $dom = HttpScenario::dom($ganti->getContent());

    expect($dom->query('//input[@name="name"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="area-nama-'.$a2->id.'"][@aria-invalid="true"][@value="A1"]')->length)->toBe(1)
        ->and($dom->query('//input[@id="area-nama-'.$a1->id.'"][@value="A1"][@aria-invalid]')->length)->toBe(0)
        ->and($dom->query('//input[@id="area-baru-nama"][@aria-invalid]')->length)->toBe(0)
        ->and($a2->fresh()->name)->toBe('A2');
});

it('mengganti nama area tanpa mengubah pesanannya', function () {
    $area = Scenario::area('A1');
    $booking = HttpScenario::booking('2026-12-07 10:00', Stage::Menunggu, null, 'D 1234 AB', 60, ['work_area_id' => $area->id]);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/area/'.$area->id, ['_area' => $area->id, 'name' => 'Bay 1'])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Nama area diganti menjadi Bay 1.');

    expect($area->fresh()->name)->toBe('Bay 1')->and($booking->fresh()->work_area_id)->toBe($area->id);
});

it('menonaktifkan dan mengaktifkan kembali area yang kosong', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk();
    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//form[@action="'.route('pemilik.area.aktif', $a2).'"]/input[@name="is_active"][@value="0"]')->length)->toBe(1)
        ->and($dom->query('//div[@role="group"][@aria-label="Area A2"]//button[@disabled]')->length)->toBe(0);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/area/'.$a2->id.'/aktif', ['is_active' => '0'])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Area A2 dinonaktifkan. Pesanan baru tidak ditempatkan di area ini.');

    expect($a2->fresh()->is_active)->toBeFalse()->and($a1->fresh()->is_active)->toBeTrue();

    $page = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk()->assertSeeText('Nonaktif');
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//form[@action="'.route('pemilik.area.aktif', $a2).'"]/input[@name="is_active"][@value="1"]')->length)->toBe(1)
        ->and(trim(preg_replace('/\s+/', ' ', $dom->query('//form[@action="'.route('pemilik.area.aktif', $a2).'"]//button/span[@data-btn-label]')->item(0)->textContent)))->toBe('Aktifkan area A2');

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/area/'.$a2->id.'/aktif', ['is_active' => '1'])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('ok', 'Area A2 aktif lagi dan dipakai untuk pesanan baru.');

    expect($a2->fresh()->is_active)->toBeTrue();
});

it('menolak menonaktifkan area yang masih dipakai pesanan mendatang, dengan alasan tertulis di samping tombol yang mati', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2');
    HttpScenario::booking('2026-12-07 10:00', Stage::Menunggu, null, 'D 1234 AB', 60, ['work_area_id' => $a1->id]);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk()
        ->assertSeeText('Area A1 masih dipakai 1 pesanan mendatang');
    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//div[@role="group"][@aria-label="Area A1"]//button[@disabled][@aria-describedby="alasan-area-'.$a1->id.'"]')->length)->toBe(1)
        ->and($dom->query('//p[@id="alasan-area-'.$a1->id.'"]')->length)->toBe(1)
        ->and($dom->query('//form[@action="'.route('pemilik.area.aktif', $a1).'"]')->length)->toBe(0)
        ->and($dom->query('//form[@action="'.route('pemilik.area.aktif', $a2).'"]')->length)->toBe(1);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/area/'.$a1->id.'/aktif', ['is_active' => '0'])
        ->assertRedirect(route('pemilik.pengaturan'))
        ->assertSessionHas('error');

    $this->actingAs($this->pemilik)->followingRedirects()->patch('/pemilik/pengaturan/area/'.$a1->id.'/aktif', ['is_active' => '0'])
        ->assertOk()
        ->assertSeeText('Pindahkan pesanan itu ke area lain lebih dulu.');

    expect($a1->fresh()->is_active)->toBeTrue();
});

it('menolak menonaktifkan area aktif terakhir dan menuliskan alasannya', function () {
    $a1 = Scenario::area('A1');
    $a2 = Scenario::area('A2', false);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengaturan')->assertOk()
        ->assertSeeText('Minimal satu area kerja harus aktif supaya pelanggan masih bisa memesan.');
    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//div[@role="group"][@aria-label="Area A1"]//button[@disabled]')->length)->toBe(1)
        ->and($dom->query('//form[@action="'.route('pemilik.area.aktif', $a2).'"]/input[@value="1"]')->length)->toBe(1);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/area/'.$a1->id.'/aktif', ['is_active' => '0'])
        ->assertSessionHas('error', 'Minimal satu area kerja harus aktif supaya pelanggan masih bisa memesan.');

    expect($a1->fresh()->is_active)->toBeTrue();
});

it('tidak menonaktifkan area bila status tidak dikirim atau tidak dikenal', function () {
    $a1 = Scenario::area('A1');
    Scenario::area('A2');

    foreach ([[], ['is_active' => ''], ['is_active' => 'tidak'], ['is_active' => ['0']]] as $payload) {
        $this->actingAs($this->pemilik)->patch('/pemilik/pengaturan/area/'.$a1->id.'/aktif', $payload)
            ->assertRedirect(route('pemilik.pengaturan'))
            ->assertSessionHas('error', 'Pilih status area: aktif atau nonaktif.');
    }

    expect($a1->fresh()->is_active)->toBeTrue();
});
