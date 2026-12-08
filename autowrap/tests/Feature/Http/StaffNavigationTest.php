<?php

use App\Enums\ReminderStatus;
use App\Models\Customer;
use App\Models\Material;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Navigasi staf sprint S3: Pelanggan (S13), Garansi (S14), Pengingat (S15) dan lencana pengingat
|--------------------------------------------------------------------------
|
| Dari 1024 px: bilah samping memuat semua tujuan. Di bawahnya: bilah bawah dengan tiga tujuan utama dan menu "Lainnya".
| Tiap tujuan ditandai aria-current="page" di kedua bilah; lencana Pengingat menghitung pengingat siap kirim (khusus Kasir).
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 7 Des 2026, 08.30
    Scenario::businessHours();
});

/**
 * Tujuan di satu daftar navigasi sebagai [label, href, aktif, angka lencana atau null], menurut urutan tampil.
 *
 * @return list<array{0: string, 1: string, 2: bool, 3: ?string}>
 */
function navItems(DOMXPath $dom, string $links): array
{
    $items = [];

    foreach ($dom->query($links) as $link) {
        $label = $dom->query('./span[not(@class) or @class="truncate"]', $link)->item(0);
        $badge = $dom->query('.//span[contains(@class, "bg-action") or contains(@class, "bg-danger")][not(@aria-hidden)]', $link)->item(0);

        $items[] = [
            trim($label->textContent),
            $link->getAttribute('href'),
            $link->getAttribute('aria-current') === 'page',
            $badge === null ? null : trim($badge->firstChild->textContent),
        ];
    }

    return $items;
}

/** Bilah samping, bilah bawah (tiga tujuan utama), baki "Lainnya", dan jalur tanpa skrip dari satu halaman. */
function navOf(string $html): array
{
    $dom = HttpScenario::dom($html);

    return [
        'dom' => $dom,
        'sidebar' => navItems($dom, '//aside//nav[@aria-label="Menu utama"]//a'),
        'bar' => navItems($dom, '//nav[@aria-label="Menu utama"][not(ancestor::aside)]//ul[@x-data]/li/a'),
        'tray' => navItems($dom, '//*[@id="menu-lainnya"]//a'),
        'nojs' => navItems($dom, '//nav[@aria-label="Menu lainnya"]//a'),
    ];
}

it('Kasir melihat Pelanggan di bilah utama, Garansi dan Pengingat di Lainnya, dan semuanya di bilah samping', function () {
    $this->actingAs(Scenario::kasir());

    $nav = navOf($this->get('/kasir/antrean')->getContent());

    expect(array_column($nav['sidebar'], 1, 0))->toBe([
        'Antrean' => '/kasir/antrean',
        'Kalender' => '/kalender',
        'Pelanggan' => '/pelanggan',
        'Garansi' => '/garansi',
        'Pengingat' => '/pengingat',
        'Stok menipis' => '/peringatan-stok',
    ])
        ->and(array_column($nav['bar'], 1, 0))->toBe(['Antrean' => '/kasir/antrean', 'Kalender' => '/kalender', 'Pelanggan' => '/pelanggan'])
        ->and(array_column($nav['tray'], 1, 0))->toBe(['Garansi' => '/garansi', 'Pengingat' => '/pengingat', 'Stok menipis' => '/peringatan-stok']);
});

it('Pemilik melihat Pelanggan di Lainnya tetapi tidak Garansi atau Pengingat, yang bukan miliknya', function () {
    $this->actingAs(Scenario::pemilik());

    $nav = navOf($this->get('/pelanggan')->getContent());

    expect(array_column($nav['sidebar'], 0))->toBe(['Laporan', 'Kalender', 'Stok', 'Pelanggan', 'Layanan', 'Pengguna', 'Pengaturan'])
        ->and(array_column($nav['bar'], 0))->toBe(['Laporan', 'Kalender', 'Stok'])
        ->and(array_column($nav['tray'], 1, 0))->toHaveKey('Pelanggan', '/pelanggan')
        ->and(array_column($nav['sidebar'], 0))->not->toContain('Garansi')
        ->and(array_column($nav['sidebar'], 0))->not->toContain('Pengingat');
});

it('Teknisi tidak melihat Pelanggan, Garansi, atau Pengingat', function () {
    $this->actingAs(Scenario::teknisi());

    $nav = navOf($this->get('/teknisi/tugas')->getContent());

    expect(array_column($nav['sidebar'], 0))->toBe(['Tugas saya'])
        ->and($nav['bar'])->toBe([])
        ->and($nav['tray'])->toBe([]);
});

it('tiap halaman S3 menandai tujuannya sendiri dengan aria-current di bilah samping dan bilah bawah', function (string $role, string $path, string $label, string $where) {
    $user = $role === 'pemilik' ? Scenario::pemilik() : Scenario::kasir();
    $this->actingAs($user);
    $customer = Customer::factory()->create();

    $nav = navOf($this->get(str_replace('{id}', (string) $customer->id, $path))->getContent());
    $dom = $nav['dom'];

    $current = fn (array $items): array => array_column(array_filter($items, fn (array $item): bool => $item[2]), 0);

    // Tujuan di bilah bawah ada di bilah utama atau di baki Lainnya; tombol Lainnya ikut ditandai (penanda atas) saat di baki.
    $moreMarked = $dom->query('//nav[not(ancestor::aside)]//button[@aria-controls="menu-lainnya"]/span[@aria-hidden="true"]')->length;

    // Jalur tanpa skrip (disembunyikan CSS bila skrip hidup) mengulang isi baki Lainnya, jadi ikut menandai tujuan di baki.
    expect($current($nav['sidebar']))->toBe([$label])
        ->and($current($nav['bar']))->toBe($where === 'bar' ? [$label] : [])
        ->and($current($nav['tray']))->toBe($where === 'tray' ? [$label] : [])
        ->and($current($nav['nojs']))->toBe($where === 'tray' ? [$label] : [])
        ->and($moreMarked)->toBe($where === 'tray' ? 1 : 0)
        ->and($dom->query('//*[@aria-current="page"]')->length)->toBe($where === 'tray' ? 3 : 2);
})->with([
    'Kasir, daftar pelanggan' => ['kasir', '/pelanggan', 'Pelanggan', 'bar'],
    'Kasir, profil pelanggan' => ['kasir', '/pelanggan/{id}', 'Pelanggan', 'bar'],
    'Kasir, garansi' => ['kasir', '/garansi', 'Garansi', 'tray'],
    'Kasir, pengingat' => ['kasir', '/pengingat', 'Pengingat', 'tray'],
    'Pemilik, daftar pelanggan' => ['pemilik', '/pelanggan', 'Pelanggan', 'tray'],
    'Pemilik, profil pelanggan' => ['pemilik', '/pelanggan/{id}', 'Pelanggan', 'tray'],
]);

it('lencana Pengingat menghitung pengingat siap kirim dan tidak muncul bila tidak ada', function () {
    $this->actingAs(Scenario::kasir());

    $kosong = navOf($this->get('/kasir/antrean')->getContent());
    expect(array_column($kosong['sidebar'], 3, 0)['Pengingat'])->toBeNull()
        ->and(array_column($kosong['tray'], 3, 0)['Pengingat'])->toBeNull()
        ->and($kosong['dom']->query('//button[@aria-controls="menu-lainnya"]//span[contains(@class, "bg-action") or contains(@class, "bg-danger")][not(@aria-hidden)]')->length)->toBe(0);

    Scenario::reminder('2026-12-07');
    Scenario::reminder('2026-12-02');

    $nav = navOf($this->get('/kasir/antrean')->getContent());
    $badge = fn (string $xpath): string => preg_replace('/\s+/', ' ', trim($nav['dom']->query($xpath)->item(0)->textContent));

    expect(array_column($nav['sidebar'], 3, 0)['Pengingat'])->toBe('2')
        ->and(array_column($nav['tray'], 3, 0)['Pengingat'])->toBe('2')
        ->and($badge('//aside//a[@href="/pengingat"]//span[contains(@class, "bg-action")]'))->toBe('2 pengingat siap kirim')
        ->and($badge('//button[@aria-controls="menu-lainnya"]//span[contains(@class, "bg-action")][not(@aria-hidden)]'))->toBe('2 butuh perhatian');
});

it('lencana hanya menghitung yang menunggu, jatuh tempo, dan disetujui pelanggannya', function () {
    $this->actingAs(Scenario::kasir());

    Scenario::reminder('2026-12-07');
    Scenario::reminder('2026-12-08');
    Scenario::reminder('2026-12-07', Customer::factory()->create(['consent_reminder' => false]));
    Scenario::reminder('2026-12-07', status: ReminderStatus::Dilewati);
    Scenario::reminder('2026-12-07', status: ReminderStatus::Terkirim);

    $nav = navOf($this->get('/kasir/antrean')->getContent());

    expect(array_column($nav['sidebar'], 3, 0)['Pengingat'])->toBe('1');
});

it('lencana berkurang setelah pengingat ditandai terkirim atau dilewati', function () {
    $this->actingAs(Scenario::kasir());
    $a = Scenario::reminder('2026-12-07');
    $b = Scenario::reminder('2026-12-07');

    $this->post(route('pengingat.lewati', $a, false))->assertSessionHas('ok');
    expect(array_column(navOf($this->get('/pengingat')->getContent())['sidebar'], 3, 0)['Pengingat'])->toBe('1');

    $this->post(route('pengingat.terkirim', $b, false))->assertSessionHas('ok');
    expect(array_column(navOf($this->get('/pengingat')->getContent())['sidebar'], 3, 0)['Pengingat'])->toBeNull();
});

it('Lainnya menjumlahkan lencana isinya dan memerah bila ada yang mendesak (stok menipis)', function () {
    $this->actingAs(Scenario::kasir());
    Scenario::reminder('2026-12-07');
    Scenario::reminder('2026-12-07');

    $html = (string) $this->blade('<x-layouts.staff title="Uji" role="kasir" active="antrean" :badge="3"><p>isi</p></x-layouts.staff>');
    $nav = navOf($html);
    $more = $nav['dom']->query('//button[@aria-controls="menu-lainnya"]//span[contains(@class, "bg-danger")][not(@aria-hidden)]');

    expect($more->length)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', trim($more->item(0)->textContent)))->toBe('5 butuh perhatian')
        ->and(array_column($nav['sidebar'], 3, 0))->toMatchArray(['Pengingat' => '2', 'Stok menipis' => '3'])
        ->and($nav['dom']->query('//aside//a[@href="/pengingat"]//span[contains(@class, "bg-action")]')->length)->toBe(1)
        ->and($nav['dom']->query('//aside//a[@href="/peringatan-stok"]//span[contains(@class, "bg-danger")]')->length)->toBe(1);
});

it('hanya Kasir yang menghitung pengingat: Pemilik dan Teknisi tidak menjalankan query pengingat', function () {
    Scenario::reminder('2026-12-07');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs(Scenario::pemilik())->get('/pelanggan')->assertOk();
    $this->actingAs(Scenario::teknisi())->get('/teknisi/tugas')->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '`reminders`'));
    DB::disableQueryLog();

    expect($queries)->toHaveCount(0);
});

it('Kasir menjalankan satu query hitung untuk lencana per halaman', function () {
    Scenario::reminder('2026-12-07');
    $this->actingAs(Scenario::kasir());
    $this->get('/pelanggan')->assertOk(); // pemanasan

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get('/pelanggan')->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '`reminders`'));
    DB::disableQueryLog();

    expect($queries)->toHaveCount(1);
});

/*
|--------------------------------------------------------------------------
| Tanpa skrip: "Lainnya" dan menu akun adalah menu Alpine, jadi tujuannya dan Keluar dipindah ke jalur tautan biasa
|--------------------------------------------------------------------------
|
| nav "Menu lainnya" selalu ada di HTML; app.css menampilkannya hanya saat browser melaporkan skrip mati dan lebarnya di
| bawah 1024 px (bilah samping sudah memuat semuanya di atasnya). Browser yang belum mengenal fitur media scripting tetap
| memakai menu Alpine seperti sebelumnya.
|
*/

it('tanpa skrip, jalur Menu lainnya mengulang isi baki Lainnya lengkap dengan lencana dan tanda halaman aktif', function () {
    $this->actingAs(Scenario::kasir());
    Scenario::reminder('2026-12-07');

    $nav = navOf($this->get('/pengingat')->getContent());

    expect($nav['nojs'])->toBe([
        ['Garansi', '/garansi', false, null],
        ['Pengingat', '/pengingat', true, '1'],
        ['Stok menipis', '/peringatan-stok', false, null],
    ])
        ->and($nav['nojs'])->toBe($nav['tray']);
});

it('jalur tanpa skrip Pemilik memuat Pelanggan, Layanan, Pengguna, dan Pengaturan', function () {
    $this->actingAs(Scenario::pemilik());

    $nav = navOf($this->get('/pelanggan')->getContent());

    expect(array_column($nav['nojs'], 1, 0))->toBe([
        'Pelanggan' => '/pelanggan',
        'Layanan' => '/pemilik/layanan',
        'Pengguna' => '/pemilik/pengguna',
        'Pengaturan' => '/pemilik/pengaturan',
    ])
        ->and($nav['nojs'])->toBe($nav['tray']);
});

it('jalur tanpa skrip memuat nama akun dan Keluar sebagai formulir POST ber-CSRF untuk semua peran', function (string $role) {
    $this->actingAs(match ($role) {
        'kasir' => Scenario::kasir(),
        'pemilik' => Scenario::pemilik(),
        default => Scenario::teknisi(),
    });

    $html = (string) $this->blade('<x-layouts.staff title="Uji" role="'.$role.'" active="antrean"><x-slot:user>Sari Uji</x-slot:user><p>isi</p></x-layouts.staff>');
    $dom = navOf($html)['dom'];
    $strip = '//nav[@aria-label="Menu lainnya"]';

    expect($dom->query($strip)->length)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', trim($dom->query($strip)->item(0)->textContent)))->toContain('Masuk sebagai Sari Uji')
        ->and($dom->query($strip.'//form[@method="POST"][@action="/logout"]//input[@type="hidden"][@name="_token"]')->length)->toBe(1)
        ->and($dom->query($strip.'//form[@action="/logout"]//button[@type="submit"]')->length)->toBe(1);
})->with(['kasir', 'teknisi', 'pemilik']);

it('Teknisi tanpa skrip: jalur Menu lainnya tidak punya tautan, hanya Keluar, karena menu akun di bilah atas butuh skrip', function () {
    $this->actingAs(Scenario::teknisi());

    $nav = navOf($this->get('/teknisi/tugas')->getContent());
    $dom = $nav['dom'];

    expect($nav['nojs'])->toBe([])
        ->and($dom->query('//nav[@aria-label="Menu lainnya"]//form[@action="/logout"]')->length)->toBe(1)
        ->and($dom->query('//header//div[@data-js-only][.//button[@aria-controls="menu-akun"]]')->length)->toBe(1);
});

it('Lainnya dan menu akun hanya untuk skrip: keduanya membawa data-js-only, tautan bilah bawah dan jalur tanpa skrip tidak', function () {
    $this->actingAs(Scenario::kasir());

    $dom = navOf($this->get('/kasir/antrean')->getContent())['dom'];

    expect($dom->query('//ul[@x-data]/li[@data-js-only][.//button[@aria-controls="menu-lainnya"]]')->length)->toBe(1)
        ->and($dom->query('//ul[@x-data]/li[not(@data-js-only)]/a')->length)->toBe(3)
        ->and($dom->query('//header//div[@data-js-only][.//button[@aria-controls="menu-akun"]]')->length)->toBe(1)
        ->and($dom->query('//nav[@aria-label="Menu lainnya"]/ancestor-or-self::*[@data-js-only]')->length)->toBe(0)
        ->and($dom->query('//nav[@aria-label="Menu lainnya"]//*[@data-js-only]')->length)->toBe(0);
});

it('app.css menampilkan jalur tanpa skrip hanya saat skrip mati dan di bawah 1024 px', function () {
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toMatch('/\.nojs-menu\s*\{\s*display:\s*none;\s*\}/')
        ->and($css)->toMatch('/@media \(scripting: none\) and \(max-width: 1023\.98px\) \{\s*\.nojs-menu\s*\{\s*display:\s*block;\s*\}\s*\}/');
});

/*
|--------------------------------------------------------------------------
| Navigasi staf sprint S4: Kalender (S9), Stok (S16) dengan lencana, Layanan (S17), Pengguna (S18), Pengaturan (S19)
|--------------------------------------------------------------------------
|
| Item menu semua peran sudah terdaftar di layout sejak S3 (diuji di atas). Yang baru: lencana Stok dihitung dari bahan di
| bawah minimum (StaffNav::lowStockCount, satu COUNT per halaman, hanya Kasir dan Pemilik), dan tiap halaman S4 menandai
| tujuannya sendiri.
|
*/

it('lencana Stok menghitung bahan di bawah minimum untuk Pemilik dan Kasir, dan tidak tampil bila tidak ada', function () {
    $pemilik = Scenario::pemilik();
    $kasir = Scenario::kasir();

    $kosong = navOf($this->actingAs($pemilik)->get('/pemilik/laporan')->getContent());
    expect(array_column($kosong['sidebar'], 3, 0)['Stok'])->toBeNull()
        ->and(array_column($kosong['bar'], 3, 0)['Stok'])->toBeNull();

    // Di bawah minimum: dua bahan. Tepat di batas dan di atas batas tidak dihitung.
    Material::factory()->create(['stock_qty' => '10.00', 'min_stock' => '50.00']);
    Material::factory()->create(['stock_qty' => '-2.00', 'min_stock' => '5.00']);
    Material::factory()->create(['stock_qty' => '50.00', 'min_stock' => '50.00']);
    Material::factory()->create(['stock_qty' => '500.00', 'min_stock' => '50.00']);

    $nav = navOf($this->actingAs($pemilik)->get('/pemilik/laporan')->getContent());
    $badge = preg_replace('/\s+/', ' ', trim($nav['dom']->query('//aside//a[@href="/pemilik/stok"]//span[contains(@class, "bg-danger")]')->item(0)->textContent));

    expect(array_column($nav['sidebar'], 3, 0)['Stok'])->toBe('2')
        ->and(array_column($nav['bar'], 3, 0)['Stok'])->toBe('2')
        ->and($badge)->toBe('2 bahan menipis');

    // Kasir: tujuannya "Stok menipis" ada di Lainnya, jadi Lainnya ikut memerah dengan angka yang sama.
    $nav = navOf($this->actingAs($kasir)->get('/kasir/antrean')->getContent());
    $more = $nav['dom']->query('//button[@aria-controls="menu-lainnya"]//span[contains(@class, "bg-danger")][not(@aria-hidden)]');

    expect(array_column($nav['sidebar'], 3, 0)['Stok menipis'])->toBe('2')
        ->and(array_column($nav['tray'], 3, 0)['Stok menipis'])->toBe('2')
        ->and(array_column($nav['nojs'], 3, 0)['Stok menipis'])->toBe('2')
        ->and($more->length)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', trim($more->item(0)->textContent)))->toBe('2 butuh perhatian');
});

it('lencana Stok memakai satu query hitung per halaman untuk Kasir dan Pemilik, dan tidak ada untuk Teknisi', function () {
    Material::factory()->create(['stock_qty' => '10.00', 'min_stock' => '50.00']);

    $count = function (User $user, string $url): int {
        $this->actingAs($user)->get($url)->assertOk(); // pemanasan

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get($url)->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, '`materials`'));
        DB::disableQueryLog();

        return $queries->count();
    };

    expect($count(Scenario::pemilik(), '/pelanggan'))->toBe(1)
        ->and($count(Scenario::kasir(), '/pelanggan'))->toBe(1)
        ->and($count(Scenario::teknisi(), '/teknisi/tugas'))->toBe(0);
});

it('tiap halaman S4 menandai tujuannya sendiri di bilah samping dan di bilah bawah atau baki Lainnya', function (string $role, string $path, string $label, string $where) {
    $this->actingAs($role === 'pemilik' ? Scenario::pemilik() : Scenario::kasir());

    $nav = navOf($this->get($path)->getContent());
    $current = fn (array $items): array => array_column(array_filter($items, fn (array $item): bool => $item[2]), 0);

    expect($current($nav['sidebar']))->toBe([$label])
        ->and($current($nav['bar']))->toBe($where === 'bar' ? [$label] : [])
        ->and($current($nav['tray']))->toBe($where === 'tray' ? [$label] : [])
        ->and($current($nav['nojs']))->toBe($where === 'tray' ? [$label] : []);
})->with([
    'Pemilik, laporan' => ['pemilik', '/pemilik/laporan', 'Laporan', 'bar'],
    'Pemilik, kalender' => ['pemilik', '/kalender', 'Kalender', 'bar'],
    'Pemilik, stok' => ['pemilik', '/pemilik/stok', 'Stok', 'bar'],
    'Pemilik, layanan' => ['pemilik', '/pemilik/layanan', 'Layanan', 'tray'],
    'Pemilik, pengguna' => ['pemilik', '/pemilik/pengguna', 'Pengguna', 'tray'],
    'Pemilik, pengaturan' => ['pemilik', '/pemilik/pengaturan', 'Pengaturan', 'tray'],
    'Kasir, kalender' => ['kasir', '/kalender', 'Kalender', 'bar'],
    'Kasir, stok menipis' => ['kasir', '/peringatan-stok', 'Stok menipis', 'tray'],
]);
