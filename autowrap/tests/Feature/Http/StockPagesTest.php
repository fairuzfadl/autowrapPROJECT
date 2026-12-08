<?php

use App\Enums\StockMovementType;
use App\Models\Material;
use App\Models\Service;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S16 Stok (T-408, FR-18, FR-19.1, FR-19.2, UC-15)
|--------------------------------------------------------------------------
|
| Pemilik mengelola bahan; Kasir hanya membaca daftar peringatan; Teknisi tidak punya halaman stok. Matriks akses semua
| rute ada di RouteAccessTest; di sini isi halaman, tiap perubahan (jalan baik dan satu pelanggaran aturan), dan lencana menu.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->pemilik = Scenario::pemilik();
});

function bahan(string $name = 'Cairan Coating', string $stock = '1000.00', string $min = '200.00', string $unit = 'ml'): Material
{
    return Material::factory()->create(['name' => $name, 'unit' => $unit, 'stock_qty' => $stock, 'min_stock' => $min]);
}

// Akses -------------------------------------------------------------------------------------------

it('menolak tamu, Kasir, dan Teknisi dari halaman stok Pemilik', function () {
    $material = bahan();

    $urls = ['/pemilik/stok', '/pemilik/stok/'.$material->id];

    foreach ($urls as $url) {
        $this->get($url)->assertRedirect('/login');
    }

    foreach ($urls as $url) {
        $this->actingAs(Scenario::kasir())->get($url)->assertForbidden();
        $this->actingAs(Scenario::teknisi())->get($url)->assertForbidden();
    }

    $this->actingAs(Scenario::kasir())->post('/pemilik/stok/'.$material->id.'/masuk', ['qty' => '5'])->assertForbidden();
    $this->actingAs(Scenario::kasir())->delete('/pemilik/stok/'.$material->id)->assertForbidden();
    expect(StockMovement::query()->count())->toBe(0)->and(Material::query()->count())->toBe(1);
});

it('memberi Kasir daftar peringatan stok yang hanya dibaca, Pemilik dialihkan ke S16, Teknisi ditolak', function () {
    $this->get('/peringatan-stok')->assertRedirect('/login');
    $this->actingAs(Scenario::teknisi())->get('/peringatan-stok')->assertForbidden();
    $this->actingAs($this->pemilik)->get('/peringatan-stok')->assertRedirect(route('pemilik.stok', ['saring' => 'menipis']));

    bahan('Cairan Coating', '120.00', '500.00');
    bahan('Kain Mikrofiber', '40.00', '30.00', 'pcs');

    $response = $this->actingAs(Scenario::kasir())->get('/peringatan-stok')
        ->assertOk()
        ->assertSee('<title>Stok menipis - 317 Autowrap</title>', false)
        ->assertSeeText('Cairan Coating')
        ->assertSeeText('Kurang 380 ml')
        ->assertSeeText('Menipis')
        ->assertDontSeeText('Kain Mikrofiber')
        ->assertDontSeeText('Stok masuk')
        ->assertDontSeeText('Bahan baru');

    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//main//form')->length)->toBe(0)
        ->and($dom->query('//main//a[contains(@href, "/pemilik/stok")]')->length)->toBe(0);
});

it('menjelaskan kepada Kasir bahwa tidak ada bahan di bawah batas minimum', function () {
    bahan();

    $this->actingAs(Scenario::kasir())->get('/peringatan-stok')
        ->assertOk()
        ->assertSeeText('Tidak ada bahan di bawah batas minimum.');
});

// Daftar ------------------------------------------------------------------------------------------

it('menampilkan semua bahan menurut nama dengan stok, batas minimum, dan status tertulis', function () {
    bahan('Wax Mobil', '900.00', '200.00', 'gram');
    bahan('Cairan Coating', '120.00', '500.00');
    bahan('Kain Mikrofiber', '-3.00', '10.00', 'pcs');
    $service = Service::factory()->create();
    DB::table('service_materials')->insert(['service_id' => $service->id, 'material_id' => Material::query()->where('name', 'Wax Mobil')->value('id'), 'qty_per_service' => '50.00', 'created_at' => now(), 'updated_at' => now()]);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/stok')
        ->assertOk()
        ->assertSee('<title>Stok bahan - 317 Autowrap</title>', false)
        ->assertSeeInOrder(['Cairan Coating', 'Kain Mikrofiber', 'Wax Mobil'])
        ->assertSeeText('900 gram')
        ->assertSeeText('Cukup')
        ->assertSeeText('Menipis')
        ->assertSeeText('Minus')
        ->assertSeeText('Kurang 380 ml')
        ->assertSeeText('1 layanan')
        ->assertSeeText('Belum dipakai');

    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//table//th[@scope="col"]')->length)->toBeGreaterThanOrEqual(6)
        ->and($dom->query('//table//th[@scope="row"]')->length)->toBe(3)
        ->and($dom->query('//button[@name="saring"][@aria-pressed="true"]')->item(0)->getAttribute('value'))->toBe('semua');
});

it('menyaring daftar menjadi bahan yang menipis dan menghitungnya di kartu ringkasan', function () {
    bahan('Wax Mobil', '900.00', '200.00', 'gram');
    bahan('Cairan Coating', '120.00', '500.00');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/stok?saring=menipis')
        ->assertOk()
        ->assertSeeText('Cairan Coating')
        ->assertDontSeeText('Wax Mobil');

    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//button[@name="saring"][@value="menipis"][@aria-pressed="true"]')->length)->toBe(1)
        ->and(trim($dom->query('//button[@name="saring"][@value="semua"]')->item(0)->textContent))->toContain('2')
        ->and(trim($dom->query('//button[@name="saring"][@value="menipis"]')->item(0)->textContent))->toContain('1');

    $this->actingAs($this->pemilik)->get('/pemilik/stok?saring=apa-saja')->assertOk()->assertSeeText('Wax Mobil');
});

it('menyarankan langkah berikutnya ketika daftar kosong', function () {
    $this->actingAs($this->pemilik)->get('/pemilik/stok')->assertOk()->assertSeeText('Belum ada bahan.');

    bahan();
    $this->actingAs($this->pemilik)->get('/pemilik/stok?saring=menipis')
        ->assertOk()
        ->assertSeeText('Tidak ada bahan di bawah batas minimum.')
        ->assertSeeText('Lihat semua bahan');
});

// Bahan baru --------------------------------------------------------------------------------------

it('menambah bahan baru dengan stok awal yang tercatat sebagai stok masuk', function () {
    $this->actingAs($this->pemilik)->post('/pemilik/stok', [
        'name' => 'Cairan Pembersih Kaca',
        'unit' => 'ml',
        'min_stock' => '500',
        'initial_stock' => '2,5',
    ])->assertRedirect('/pemilik/stok')->assertSessionHas('ok', 'Bahan Cairan Pembersih Kaca ditambahkan. Stok sekarang 2,5 ml.');

    $material = Material::query()->where('name', 'Cairan Pembersih Kaca')->firstOrFail();
    $movement = StockMovement::query()->where('material_id', $material->id)->firstOrFail();

    expect($material->stock_qty)->toBe('2.50')
        ->and($material->min_stock)->toBe('500.00')
        ->and($movement->type)->toBe(StockMovementType::Masuk)
        ->and($movement->note)->toBe('Stok awal')
        ->and($movement->created_by)->toBe($this->pemilik->id);

    $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/stok', ['name' => 'Wax', 'unit' => 'gram'])
        ->assertOk()
        ->assertSeeText('Bahan Wax ditambahkan. Stok sekarang 0 gram.');
});

it('menolak bahan baru yang namanya sudah ada dan mengembalikan isiannya ke formulir yang terbuka', function () {
    bahan('Cairan Coating');

    $response = $this->actingAs($this->pemilik)->from('/pemilik/stok')
        ->post('/pemilik/stok', ['_form' => 'baru', 'name' => 'Cairan Coating', 'unit' => 'liter', 'min_stock' => 'banyak'])
        ->assertRedirect('/pemilik/stok')
        ->assertSessionHasErrors(['name' => 'Nama bahan sudah dipakai bahan lain.', 'min_stock']);

    expect(Material::query()->count())->toBe(1);

    $page = $this->actingAs($this->pemilik)->withSession($response->baseResponse->getSession()->all())->get('/pemilik/stok')->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//details[@id="bahan-baru"][@open]')->length)->toBe(1)
        ->and($dom->query('//input[@name="name"][@value="Cairan Coating"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="unit"][@value="liter"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="name"]/@aria-describedby')->item(0)->value)->toContain('baru-name-error')
        ->and($page->getContent())->toContain('Nama bahan sudah dipakai bahan lain.');
});

// Satu bahan --------------------------------------------------------------------------------------

it('menampilkan bahan dengan stok, riwayat terbaru dulu, dan alasan hapus yang terbaca', function () {
    $material = bahan('Cairan Coating', '0.00', '500.00');
    app(InventoryService::class)->addStock($material, '300', $this->pemilik, 'Faktur 114');
    app(InventoryService::class)->addStock($material, '250,5', $this->pemilik);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/stok/'.$material->id)
        ->assertOk()
        ->assertSee('<title>Cairan Coating - Stok bahan - 317 Autowrap</title>', false)
        ->assertSeeText('Stok sekarang')
        ->assertSeeText('550,5 ml')
        ->assertSeeText('+250,5 ml')
        ->assertSeeText('+300 ml')
        ->assertSeeText('Faktur 114')
        ->assertSeeInOrder(['+250,5 ml', '+300 ml'])
        ->assertSeeText('sudah punya riwayat stok, jadi tidak dapat dihapus');

    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//button[@disabled][@aria-describedby="alasan-hapus"]')->length)->toBe(1)
        ->and($dom->query('//form/input[@name="_method"][@value="DELETE"]')->length)->toBe(0)
        ->and($dom->query('//input[@name="min_stock"]/@value')->item(0)->value)->toBe('500');
});

it('menambah stok dengan pecahan koma dan mencatatnya di riwayat atas nama Pemilik', function () {
    $material = bahan('Cairan Coating', '100.00', '50.00');

    $this->actingAs($this->pemilik)->post('/pemilik/stok/'.$material->id.'/masuk', ['qty' => '2,5', 'note' => 'Faktur 77'])
        ->assertRedirect('/pemilik/stok/'.$material->id)
        ->assertSessionHas('ok', 'Stok Cairan Coating bertambah 2,5 ml. Stok sekarang 102,5 ml.');

    $movement = StockMovement::query()->where('material_id', $material->id)->firstOrFail();
    expect($material->fresh()->stock_qty)->toBe('102.50')
        ->and($movement->type)->toBe(StockMovementType::Masuk)
        ->and($movement->note)->toBe('Faktur 77')
        ->and($movement->created_by)->toBe($this->pemilik->id);

    $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/stok/'.$material->id.'/masuk', ['qty' => '10'])
        ->assertOk()
        ->assertSeeText('Stok Cairan Coating bertambah 10 ml. Stok sekarang 112,5 ml.');
});

it('menolak stok masuk nol, huruf, atau larik tanpa mengubah saldo, dan menampilkan alasannya di kolomnya', function () {
    $material = bahan('Cairan Coating', '100.00', '50.00');

    foreach (['0', 'abc', '-5', '', '1,234'] as $qty) {
        $this->actingAs($this->pemilik)->post('/pemilik/stok/'.$material->id.'/masuk', ['qty' => $qty])
            ->assertRedirect('/pemilik/stok/'.$material->id.'#stok-masuk')
            ->assertSessionHasErrors('qty');
    }

    $this->actingAs($this->pemilik)->post('/pemilik/stok/'.$material->id.'/masuk', ['qty' => ['5'], 'note' => ['x']])
        ->assertSessionHasErrors('qty');

    expect($material->fresh()->stock_qty)->toBe('100.00')->and(StockMovement::query()->count())->toBe(0);

    $page = $this->actingAs($this->pemilik)->followingRedirects()
        ->post('/pemilik/stok/'.$material->id.'/masuk', ['qty' => 'abc', 'note' => 'Faktur 9'])
        ->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//input[@name="qty"][@value="abc"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="note"][@value="Faktur 9"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="qty"]/@aria-describedby')->item(0)->value)->toContain('qty-error');
});

it('mengubah nama, satuan, dan batas minimum tanpa menyentuh saldo, dan menganggap batas kosong sebagai 0', function () {
    $material = bahan('Cairan Coating', '100.00', '50.00');

    $this->actingAs($this->pemilik)->patch('/pemilik/stok/'.$material->id, ['name' => 'Cairan Coating Premium', 'unit' => 'liter', 'min_stock' => '1,5'])
        ->assertRedirect('/pemilik/stok/'.$material->id)
        ->assertSessionHas('ok', 'Bahan Cairan Coating Premium diperbarui.');

    $fresh = $material->fresh();
    expect($fresh->name)->toBe('Cairan Coating Premium')
        ->and($fresh->unit)->toBe('liter')
        ->and($fresh->min_stock)->toBe('1.50')
        ->and($fresh->stock_qty)->toBe('100.00');

    $this->actingAs($this->pemilik)->patch('/pemilik/stok/'.$material->id, ['name' => 'Cairan Coating Premium', 'unit' => 'liter', 'min_stock' => ''])
        ->assertRedirect('/pemilik/stok/'.$material->id);
    expect($material->fresh()->min_stock)->toBe('0.00');
});

it('menolak perubahan bahan yang nama atau satuannya tidak sah dan menjaga isian di formulir ubah', function () {
    $material = bahan('Cairan Coating');
    bahan('Wax Mobil');

    $this->actingAs($this->pemilik)->patch('/pemilik/stok/'.$material->id, ['name' => 'Wax Mobil', 'unit' => '', 'min_stock' => '10'])
        ->assertRedirect('/pemilik/stok/'.$material->id.'#ubah-bahan')
        ->assertSessionHasErrors(['name' => 'Nama bahan sudah dipakai bahan lain.', 'unit']);

    expect($material->fresh()->name)->toBe('Cairan Coating');

    $page = $this->actingAs($this->pemilik)->followingRedirects()
        ->patch('/pemilik/stok/'.$material->id, ['name' => 'Wax Mobil', 'unit' => 'ml', 'min_stock' => '10'])
        ->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//form[@action="'.route('pemilik.stok.update', $material).'"]//input[@name="name"][@value="Wax Mobil"][@aria-invalid="true"]')->length)->toBe(1);
});

it('menghapus bahan yang belum pernah dipakai lewat dialog konfirmasi yang menyebut akibatnya', function () {
    $material = bahan('Bahan Percobaan', '0.00', '0.00');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/stok/'.$material->id)->assertOk();
    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//dialog[@role="alertdialog"][@data-nojs-show]')->length)->toBe(1)
        ->and($dom->query('//dialog//form[@action="'.route('pemilik.stok.destroy', $material).'"]/input[@name="_method"][@value="DELETE"]')->length)->toBe(1)
        ->and($dom->query('//button[@data-js-only][contains(., "Hapus bahan")]')->length)->toBe(1);
    $response->assertSeeText('Hapus bahan Bahan Percobaan?')->assertSeeText('Tindakan ini tidak dapat dibatalkan.');

    $this->actingAs($this->pemilik)->delete('/pemilik/stok/'.$material->id)
        ->assertRedirect('/pemilik/stok')
        ->assertSessionHas('ok', 'Bahan Bahan Percobaan dihapus.');

    expect(Material::query()->find($material->id))->toBeNull();
});

it('menolak menghapus bahan yang punya riwayat atau dipakai layanan, dengan alasan di halaman bahan', function () {
    $dipakai = bahan('Cairan Coating', '0.00', '0.00');
    app(InventoryService::class)->addStock($dipakai, '5', $this->pemilik);

    $this->actingAs($this->pemilik)->delete('/pemilik/stok/'.$dipakai->id)
        ->assertRedirect('/pemilik/stok/'.$dipakai->id.'#hapus-bahan')
        ->assertSessionHas('error');

    $takaran = bahan('Wax Mobil', '0.00', '0.00');
    $service = Service::factory()->create(['name' => 'Poles Body']);
    DB::table('service_materials')->insert(['service_id' => $service->id, 'material_id' => $takaran->id, 'qty_per_service' => '10.00', 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($this->pemilik)->followingRedirects()->delete('/pemilik/stok/'.$takaran->id)
        ->assertOk()
        ->assertSeeText('dipakai pada takaran layanan Poles Body');

    expect(Material::query()->count())->toBe(2);
});

// Lencana menu ------------------------------------------------------------------------------------

it('menampilkan jumlah bahan menipis pada menu Stok Pemilik dan Stok menipis Kasir, tidak pada Teknisi', function () {
    bahan('Wax Mobil', '900.00', '200.00', 'gram');
    bahan('Cairan Coating', '120.00', '500.00');
    bahan('Kain Mikrofiber', '3.00', '10.00', 'pcs');

    $pemilik = $this->actingAs($this->pemilik)->get('/pemilik/laporan')->assertOk()->assertSee('2<span class="sr-only"> bahan menipis</span>', false);
    $kasir = $this->actingAs(Scenario::kasir())->get('/kasir/antrean')->assertOk()->assertSee('2<span class="sr-only"> bahan menipis</span>', false);
    $teknisi = $this->actingAs(Scenario::teknisi())->get('/teknisi/tugas')->assertOk()->assertDontSee('bahan menipis');

    // Satu kali di sidebar, satu kali di bilah bawah atau menu Lainnya.
    expect(substr_count($pemilik->getContent(), 'bahan menipis</span>'))->toBeGreaterThanOrEqual(2)
        ->and(substr_count($kasir->getContent(), 'bahan menipis</span>'))->toBeGreaterThanOrEqual(2);
});

it('tidak menampilkan lencana stok ketika semua bahan di atas batas minimum', function () {
    bahan('Wax Mobil', '900.00', '200.00', 'gram');

    $this->actingAs($this->pemilik)->get('/pemilik/laporan')->assertOk()->assertDontSee('bahan menipis');
});
