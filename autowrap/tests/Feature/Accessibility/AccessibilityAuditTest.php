<?php

use App\Enums\CarSize;
use App\Enums\Role;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Models\WorkArea;

/**
 * Audit aksesibilitas WCAG 2.2 AA & struktur responsif (T-506, 04-UIUX-FLOW bagian 7 & 9).
 */
function assertAccessibleHtmlShell(string $html): void
{
    expect($html)
        ->toContain('lang="id"')
        ->toContain('href="#konten"')
        ->toContain('id="konten"')
        ->toContain('<main');

    // Tepat satu <h1> per halaman untuk hierarki heading yang jelas.
    $h1Count = preg_match_all('/<h1\b/i', $html);
    expect($h1Count)->toBe(1);
}

it('memenuhi struktur aksesibilitas WCAG pada halaman publik S1 dan S2 (T-506)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create(['name' => 'Poles Body', 'duration_minutes' => 120, 'is_active' => true]);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Kecil, 'price' => '350000.00']);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Sedang, 'price' => '450000.00']);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Besar, 'price' => '550000.00']);

    $homeHtml = $this->get('/')->assertOk()->getContent();
    assertAccessibleHtmlShell($homeHtml);

    $bookingHtml = $this->get('/booking')->assertOk()->getContent();
    assertAccessibleHtmlShell($bookingHtml);
    expect($bookingHtml)->toContain('role="radiogroup"');
});

it('memenuhi struktur aksesibilitas pada seluruh layar Kasir, Teknisi, dan Pemilik (T-506)', function () {
    $kasir = User::factory()->create(['role' => Role::Kasir, 'is_active' => true]);
    $teknisi = User::factory()->create(['role' => Role::Teknisi, 'is_active' => true]);
    $pemilik = User::factory()->create(['role' => Role::Pemilik, 'is_active' => true]);

    $kasirRoutes = [
        route('kasir.antrean'),
        route('kalender'),
        route('pelanggan.index'),
        route('garansi.index'),
        route('pengingat.index'),
        route('stok.peringatan'),
    ];

    foreach ($kasirRoutes as $url) {
        $html = $this->actingAs($kasir)->get($url)->assertOk()->getContent();
        assertAccessibleHtmlShell($html);
    }

    $teknisiHtml = $this->actingAs($teknisi)->get(route('teknisi.tugas'))->assertOk()->getContent();
    assertAccessibleHtmlShell($teknisiHtml);

    $pemilikRoutes = [
        route('pemilik.laporan'),
        route('pemilik.stok'),
        route('pemilik.layanan'),
        route('pemilik.pengguna'),
        route('pemilik.pengaturan'),
        route('kalender'),
    ];

    foreach ($pemilikRoutes as $url) {
        $html = $this->actingAs($pemilik)->get($url)->assertOk()->getContent();
        assertAccessibleHtmlShell($html);
    }
});
