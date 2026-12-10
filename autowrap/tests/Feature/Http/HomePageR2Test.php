<?php

use App\Enums\CarSize;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\WorkArea;
use App\Services\ServiceCatalogService;
use App\Services\WorkAreaService;
use App\Support\BusinessSettings;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));

    $settings = app(BusinessSettings::class);
    $settings->set('business_name', '317 Autowrap');
    $settings->set('open_time', '08:00');
    $settings->set('close_time', '21:00');
    $settings->set('closed_weekdays', '');
    $settings->set('address', 'Jl. Baros No. 317, Cimahi');
    $settings->set('map_url', 'https://maps.google.com/?q=317+Autowrap+Cimahi');
    $settings->set('whatsapp', '6281200000000');

    app(ServiceCatalogService::class)->forgetPublicCache();
    app(WorkAreaService::class)->forgetCache();
});

it('menampilkan seluruh komponen Beranda R2 (FR-23.1 s.d. FR-23.4, T-501)', function () {
    WorkArea::factory()->create(['name' => 'A1', 'is_active' => true]);
    $service = Service::factory()->create([
        'name' => 'Coating Keramik',
        'duration_minutes' => 180,
        'is_active' => true,
    ]);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Kecil, 'price' => '1500000.00']);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Sedang, 'price' => '1800000.00']);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Besar, 'price' => '2100000.00']);

    $this->get('/')
        ->assertOk()
        // FR-23.1: katalog layanan, durasi, harga mulai
        ->assertSee('Layanan Kami')
        ->assertSee('Coating Keramik')
        ->assertSee('3 jam')
        ->assertSee('Rp1.500.000')
        // FR-23.2: panduan 4 langkah
        ->assertSee('Cara Memesan')
        ->assertSee('Pilih layanan dan ukuran mobil')
        ->assertSee('Terima kode booking')
        // FR-23.3: form cek status booking (kode + 4 digit WA)
        ->assertSee('Cek Status Pesanan')
        ->assertSee('4 digit terakhir WhatsApp')
        // FR-23.4: jam buka, alamat, dan tautan peta dari pengaturan
        ->assertSee('Setiap hari, 08.00–21.00 WIB')
        ->assertSee('Jl. Baros No. 317, Cimahi')
        ->assertSee('Lihat di peta')
        ->assertSee('https://maps.google.com/?q=317+Autowrap+Cimahi', false);
});

it('menampilkan hari tutup mingguan di beranda bila Pemilik mengaturnya (T-501, FR-23.4)', function () {
    app(BusinessSettings::class)->set('closed_weekdays', [0]); // Minggu

    $this->get('/')
        ->assertOk()
        ->assertSee('Buka 08.00–21.00 WIB')
        ->assertSee('Tutup: Minggu');
});
