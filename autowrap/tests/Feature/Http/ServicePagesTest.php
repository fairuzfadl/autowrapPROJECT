<?php

use App\Enums\CarSize;
use App\Models\Material;
use App\Models\Service;
use App\Models\ServicePrice;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S17 Layanan dan harga (T-409, FR-11, UC-14)
|--------------------------------------------------------------------------
|
| Hanya Pemilik. Layanan tidak dihapus, hanya dinonaktifkan; perubahan harga dan durasi hanya berlaku untuk pesanan baru.
| Matriks akses semua rute ada di RouteAccessTest; di sini isi halaman dan tiap perubahan (jalan baik dan pelanggaran aturan).
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->pemilik = Scenario::pemilik();
});

/** Layanan lengkap dengan harga tiga ukuran. @param array<string, mixed> $attributes */
function layanan(string $name = 'Poles Body', array $attributes = [], int $kecil = 85000, int $sedang = 100000, int $besar = 120000): Service
{
    $service = Service::factory()->create(['name' => $name, 'duration_minutes' => 90, 'warranty_days' => 30, 'reminder_interval_days' => 90, 'is_active' => true, ...$attributes]);

    foreach ([CarSize::Kecil->value => $kecil, CarSize::Sedang->value => $sedang, CarSize::Besar->value => $besar] as $size => $price) {
        ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => $size, 'price' => $price]);
    }

    return $service;
}

/** Isian formulir yang sah; $override menimpa per kunci. @param array<string, mixed> $override @return array<string, mixed> */
function isianLayanan(array $override = []): array
{
    return [
        'name' => 'Coating Kaca',
        'duration_minutes' => '120',
        'warranty_days' => '180',
        'reminder_interval_days' => '90',
        'prices' => ['kecil' => '500000', 'sedang' => '600000', 'besar' => '750000'],
        'is_active' => '1',
        'materials' => [],
        ...$override,
    ];
}

// Akses -------------------------------------------------------------------------------------------

it('menolak tamu, Kasir, dan Teknisi dari halaman layanan', function () {
    $service = layanan();
    $urls = ['/pemilik/layanan', '/pemilik/layanan/baru', '/pemilik/layanan/'.$service->id.'/ubah'];

    foreach ($urls as $url) {
        $this->get($url)->assertRedirect('/login');
    }

    foreach ($urls as $url) {
        $this->actingAs(Scenario::kasir())->get($url)->assertForbidden();
        $this->actingAs(Scenario::teknisi())->get($url)->assertForbidden();
    }

    $this->actingAs(Scenario::kasir())->post('/pemilik/layanan', isianLayanan())->assertForbidden();
    $this->actingAs(Scenario::kasir())->patch('/pemilik/layanan/'.$service->id.'/aktif', ['is_active' => '0'])->assertForbidden();
    expect(Service::query()->count())->toBe(1)->and($service->fresh()->is_active)->toBeTrue();
});

// Daftar ------------------------------------------------------------------------------------------

it('menampilkan layanan menurut nama dengan durasi, harga tiga ukuran, garansi, status, dan catatan pesanan baru', function () {
    layanan('Poles Body');
    layanan('Coating Kaca', ['duration_minutes' => 45, 'warranty_days' => 0, 'reminder_interval_days' => null, 'is_active' => false], 500000, 600000, 750000);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/layanan')
        ->assertOk()
        ->assertSee('<title>Layanan dan harga - 317 Autowrap</title>', false)
        ->assertSeeText('Perubahan harga dan durasi hanya berlaku untuk pesanan baru.')
        ->assertSeeInOrder(['Coating Kaca', 'Poles Body'])
        ->assertSeeText('1 jam 30 menit')
        ->assertSeeText('45 menit')
        ->assertSeeText('Rp85.000')
        ->assertSeeText('Rp750.000')
        ->assertSeeText('Garansi 30 hari')
        ->assertSeeText('Tanpa garansi')
        ->assertSeeText('Pengingat tiap 90 hari')
        ->assertSeeText('Tanpa pengingat')
        ->assertSeeText('Aktif')
        ->assertSeeText('Nonaktif')
        ->assertSeeText('Layanan baru');

    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//table//th[@scope="col"]')->length)->toBe(5)
        ->and($dom->query('//table//th[@scope="row"]')->length)->toBe(2);
});

it('menyarankan membuat layanan pertama ketika belum ada layanan', function () {
    $this->actingAs($this->pemilik)->get('/pemilik/layanan')
        ->assertOk()
        ->assertSeeText('Belum ada layanan.');
});

// Layanan baru ------------------------------------------------------------------------------------

it('menampilkan formulir layanan baru dengan durasi 1 jam, satu baris takaran kosong, dan pilihan bahan bersatuan', function () {
    Material::factory()->create(['name' => 'Cairan Coating', 'unit' => 'ml']);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/layanan/baru')
        ->assertOk()
        ->assertSee('<title>Layanan baru - 317 Autowrap</title>', false)
        ->assertSeeText('Takaran bahan per pesanan')
        ->assertSeeText('Cairan Coating (ml)');

    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//select[@name="duration_minutes"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('60')
        ->and($dom->query('//select[@name="duration_minutes"]/option')->length)->toBe(24)
        ->and($dom->query('//input[@name="prices[kecil]"][@inputmode="numeric"]')->length)->toBe(1)
        ->and($dom->query('//div[@x-ref="list"]/div[@data-material-row]')->length)->toBe(1)
        ->and($dom->query('//template[@x-ref="template"]')->length)->toBe(1)
        ->and($dom->query('//input[@type="checkbox"][@name="is_active"][@checked]')->length)->toBe(1)
        ->and($dom->query('//input[@type="hidden"][@name="is_active"][@value="0"]')->length)->toBe(1)
        ->and($dom->query('//div[@data-js-only]/button[contains(., "Tambah takaran")]')->length)->toBe(1);
});

it('membuat layanan dengan harga tiga ukuran dan takaran bahan, mengabaikan baris takaran yang kosong', function () {
    $coating = Material::factory()->create(['name' => 'Cairan Coating', 'unit' => 'ml']);
    $kain = Material::factory()->create(['name' => 'Kain Mikrofiber', 'unit' => 'pcs']);

    $this->actingAs($this->pemilik)->post('/pemilik/layanan', isianLayanan([
        'materials' => [
            0 => ['material_id' => (string) $coating->id, 'qty' => '2,5'],
            1 => ['material_id' => '', 'qty' => ''],
            3 => ['material_id' => (string) $kain->id, 'qty' => '1'],
        ],
    ]))->assertRedirect('/pemilik/layanan')
        ->assertSessionHas('ok', 'Layanan Coating Kaca ditambahkan. Layanan ini berlaku untuk pesanan baru.');

    $service = Service::query()->where('name', 'Coating Kaca')->firstOrFail()->load(['prices', 'materials']);

    expect($service->priceMap())->toBe(['kecil' => 500000, 'sedang' => 600000, 'besar' => 750000])
        ->and($service->duration_minutes)->toBe(120)
        ->and($service->warranty_days)->toBe(180)
        ->and($service->reminder_interval_days)->toBe(90)
        ->and($service->is_active)->toBeTrue()
        ->and($service->materials->pluck('pivot.qty_per_service', 'id')->all())->toBe([$coating->id => '2.50', $kain->id => '1.00']);
});

it('membuat layanan nonaktif tanpa garansi dan pengingat bila kolomnya dikosongkan', function () {
    $this->actingAs($this->pemilik)->post('/pemilik/layanan', isianLayanan(['warranty_days' => '', 'reminder_interval_days' => '', 'is_active' => '0']))
        ->assertRedirect('/pemilik/layanan');

    $service = Service::query()->where('name', 'Coating Kaca')->firstOrFail();
    expect($service->warranty_days)->toBe(0)->and($service->reminder_interval_days)->toBeNull()->and($service->is_active)->toBeFalse();
});

it('menolak layanan baru yang tidak sah dengan semua galat sekaligus dan menjaga isian di formulir', function () {
    layanan('Poles Body');
    $material = Material::factory()->create(['name' => 'Cairan Coating', 'unit' => 'ml']);

    $this->actingAs($this->pemilik)->post('/pemilik/layanan', isianLayanan([
        'name' => 'Poles Body',
        'duration_minutes' => '10',
        'prices' => ['kecil' => '85.000', 'sedang' => '', 'besar' => '750000'],
        'materials' => [['material_id' => (string) $material->id, 'qty' => 'banyak']],
    ]))->assertRedirect('/pemilik/layanan/baru')
        ->assertSessionHasErrors(['name', 'duration_minutes', 'prices.kecil', 'prices.sedang', 'materials.0.qty']);

    expect(Service::query()->count())->toBe(1);

    $page = $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/layanan', isianLayanan([
        'name' => 'Poles Body',
        'prices' => ['kecil' => '85.000', 'sedang' => '', 'besar' => '750000'],
        'materials' => [['material_id' => (string) $material->id, 'qty' => 'banyak']],
    ]))->assertOk()->assertSeeText('Perubahan belum tersimpan');

    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//input[@name="name"][@value="Poles Body"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="prices[kecil]"][@value="85.000"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="prices[besar]"][@value="750000"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="prices[kecil]"]/@aria-describedby')->item(0)->value)->toContain('harga-kecil-error')
        ->and($dom->query('//select[@name="materials[0][material_id]"]/option[@selected]')->item(0)->getAttribute('value'))->toBe((string) $material->id)
        ->and($dom->query('//input[@name="materials[0][qty]"][@value="banyak"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="materials[0][qty]"]/@aria-describedby')->item(0)->value)->toContain('takaran-0-qty-error')
        ->and($dom->query('//div[@x-ref="list"]/div[@data-material-row]')->length)->toBe(2);
});

it('menunjuk galat takaran ke baris yang dikirim walau baris kosong di atasnya dibuang', function () {
    $material = Material::factory()->create(['name' => 'Cairan Coating', 'unit' => 'ml']);

    $this->actingAs($this->pemilik)->post('/pemilik/layanan', isianLayanan([
        'materials' => [
            0 => ['material_id' => '', 'qty' => ''],
            4 => ['material_id' => (string) $material->id, 'qty' => '0'],
            7 => ['material_id' => '', 'qty' => '3'],
        ],
    ]))->assertSessionHasErrors(['materials.4.qty', 'materials.7.material_id'])
        ->assertSessionDoesntHaveErrors(['materials.0.qty', 'materials.1.qty']);
});

it('menolak bahan yang dipilih dua kali dan larik yang bukan baris takaran', function () {
    $material = Material::factory()->create();

    $this->actingAs($this->pemilik)->post('/pemilik/layanan', isianLayanan([
        'materials' => [
            ['material_id' => (string) $material->id, 'qty' => '1'],
            ['material_id' => (string) $material->id, 'qty' => '2'],
        ],
    ]))->assertSessionHasErrors(['materials.1.material_id' => 'Bahan ini sudah ada di daftar takaran.']);

    $this->actingAs($this->pemilik)->post('/pemilik/layanan', ['name' => ['x'], 'duration_minutes' => ['60'], 'prices' => 'murah', 'materials' => 'banyak'])
        ->assertSessionHasErrors(['name', 'duration_minutes', 'prices.kecil']);

    expect(Service::query()->count())->toBe(0);
});

// Ubah layanan ------------------------------------------------------------------------------------

it('mengisi formulir ubah dengan nilai tersimpan: harga polos, takaran berkoma, dan durasi di luar kelipatan 30', function () {
    $service = layanan('Poles Body', ['duration_minutes' => 45]);
    $material = Material::factory()->create(['name' => 'Cairan Coating', 'unit' => 'ml']);
    $service->materials()->attach($material->id, ['qty_per_service' => '1250.50']);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/layanan/'.$service->id.'/ubah')
        ->assertOk()
        ->assertSee('<title>Ubah Poles Body - 317 Autowrap</title>', false)
        ->assertSeeText('Perubahan harga dan durasi hanya berlaku untuk pesanan baru.');

    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//input[@name="name"]/@value')->item(0)->value)->toBe('Poles Body')
        ->and($dom->query('//select[@name="duration_minutes"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('45')
        ->and($dom->query('//input[@name="prices[kecil]"]/@value')->item(0)->value)->toBe('85000')
        ->and($dom->query('//input[@name="prices[besar]"]/@value')->item(0)->value)->toBe('120000')
        ->and($dom->query('//input[@name="warranty_days"]/@value')->item(0)->value)->toBe('30')
        ->and($dom->query('//input[@name="reminder_interval_days"]/@value')->item(0)->value)->toBe('90')
        ->and($dom->query('//input[@name="materials[0][qty]"]/@value')->item(0)->value)->toBe('1250,5')
        ->and($dom->query('//div[@x-ref="list"]/div[@data-material-row]')->length)->toBe(2);
});

it('mengubah layanan dan takarannya tanpa mengubah harga pesanan yang sudah ada', function () {
    $service = layanan('Poles Body');
    $booking = Scenario::rawBookingAt('2026-12-07 10:00', 60, ['service_id' => $service->id, 'price' => 100000]);
    $lama = Material::factory()->create(['name' => 'Lama']);
    $baru = Material::factory()->create(['name' => 'Baru']);
    $service->materials()->attach($lama->id, ['qty_per_service' => '5.00']);

    $this->actingAs($this->pemilik)->patch('/pemilik/layanan/'.$service->id, isianLayanan([
        'name' => 'Poles Body Premium',
        'duration_minutes' => '150',
        'prices' => ['kecil' => '90000', 'sedang' => '110000', 'besar' => '130000'],
        'materials' => [['material_id' => (string) $baru->id, 'qty' => '7']],
    ]))->assertRedirect('/pemilik/layanan')
        ->assertSessionHas('ok', 'Layanan Poles Body Premium diperbarui. Perubahan berlaku untuk pesanan baru.');

    $fresh = $service->fresh()->load(['prices', 'materials']);

    expect($fresh->name)->toBe('Poles Body Premium')
        ->and($fresh->duration_minutes)->toBe(150)
        ->and($fresh->priceMap())->toBe(['kecil' => 90000, 'sedang' => 110000, 'besar' => 130000])
        ->and($fresh->materials->pluck('id')->all())->toBe([$baru->id])
        ->and($booking->fresh()->price)->toBe('100000.00');
});

it('mengosongkan takaran bila semua barisnya dikosongkan', function () {
    $service = layanan('Poles Body');
    $material = Material::factory()->create();
    $service->materials()->attach($material->id, ['qty_per_service' => '5.00']);

    $this->actingAs($this->pemilik)->patch('/pemilik/layanan/'.$service->id, isianLayanan([
        'name' => 'Poles Body',
        'materials' => [['material_id' => '', 'qty' => '']],
    ]))->assertRedirect('/pemilik/layanan');

    expect($service->fresh()->materials()->count())->toBe(0);
});

it('menolak perubahan layanan yang memakai nama layanan lain dan mengembalikan ke formulir ubah', function () {
    layanan('Poles Body');
    $coating = layanan('Coating Kaca');

    $this->actingAs($this->pemilik)->patch('/pemilik/layanan/'.$coating->id, isianLayanan(['name' => 'Poles Body']))
        ->assertRedirect('/pemilik/layanan/'.$coating->id.'/ubah')
        ->assertSessionHasErrors(['name' => 'Nama layanan sudah dipakai layanan lain.']);

    expect($coating->fresh()->name)->toBe('Coating Kaca');
});

it('menonaktifkan dan mengaktifkan lagi layanan lewat tombol di daftar, dengan pesan yang menyebut akibatnya', function () {
    $service = layanan('Poles Body');

    $this->actingAs($this->pemilik)->patch('/pemilik/layanan/'.$service->id.'/aktif', ['is_active' => '0'])
        ->assertRedirect('/pemilik/layanan')
        ->assertSessionHas('ok', 'Layanan Poles Body dinonaktifkan. Layanan ini tidak tampil di pemesanan baru, pesanan yang ada tidak berubah.');
    expect($service->fresh()->is_active)->toBeFalse();

    $this->actingAs($this->pemilik)->followingRedirects()->patch('/pemilik/layanan/'.$service->id.'/aktif', ['is_active' => '1'])
        ->assertOk()
        ->assertSeeText('Layanan Poles Body aktif lagi dan tampil di pemesanan baru.');
    expect($service->fresh()->is_active)->toBeTrue();
});

it('menolak tombol aktif tanpa status yang jelas', function () {
    $service = layanan('Poles Body');

    $this->actingAs($this->pemilik)->patch('/pemilik/layanan/'.$service->id.'/aktif', ['is_active' => 'mungkin'])
        ->assertRedirect('/pemilik/layanan')
        ->assertSessionHas('error', 'Pilih status layanan: aktif atau nonaktif.');
    $this->actingAs($this->pemilik)->patch('/pemilik/layanan/'.$service->id.'/aktif')->assertSessionHas('error');

    expect($service->fresh()->is_active)->toBeTrue();
});
