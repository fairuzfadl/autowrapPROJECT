<?php

use App\Enums\CarSize;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\WorkArea;
use App\Support\BusinessSettings;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));

    app(BusinessSettings::class)->set('open_time', '08:00');
    app(BusinessSettings::class)->set('close_time', '21:00');
    app(BusinessSettings::class)->set('max_advance_days', '30');
    app(BusinessSettings::class)->set('closed_weekdays', '');
    app(BusinessSettings::class)->set('whatsapp', '6281200000000');
});

function seedBookingFixture(int $areas = 1): array
{
    $createdAreas = [];
    for ($i = 1; $i <= $areas; $i++) {
        $createdAreas[] = WorkArea::factory()->create(['name' => 'A'.$i, 'is_active' => true]);
    }

    $service = Service::factory()->create([
        'name' => 'Poles Body',
        'duration_minutes' => 120,
        'is_active' => true,
    ]);

    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Kecil, 'price' => '350000.00']);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Sedang, 'price' => '450000.00']);
    ServicePrice::query()->create(['service_id' => $service->id, 'car_size' => CarSize::Besar, 'price' => '550000.00']);

    return ['service' => $service, 'areas' => $createdAreas];
}

it('menampilkan S1 Beranda versi R1 dengan daftar layanan, harga mulai, dan tombol Booking sekarang (T-110, FR-23.1)', function () {
    seedBookingFixture();

    $this->get('/')
        ->assertOk()
        ->assertSee('Booking sekarang')
        ->assertSee('Poles Body')
        ->assertSee('Rp350.000');
});

it('mengembalikan JSON daftar jam kosong pada GET /booking/slots (T-108, FR-02)', function () {
    ['service' => $service] = seedBookingFixture();

    $response = $this->getJson(route('booking.slots', [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
    ]));

    $response->assertOk()
        ->assertJsonPath('is_closed', false)
        ->assertJsonPath('all_full', false)
        ->assertJsonPath('duration_minutes', 120)
        ->assertJsonPath('slots_needed', 4)
        ->assertJsonPath('price', 450000);

    $times = array_column($response->json('slots'), 'time');
    expect($times)->toContain('08:00', '19:00')
        ->and($times)->not->toContain('19:30');
});

it('menyelesaikan alur UC-01 dari pemesanan hingga konfirmasi S3 (T-107, T-109, T-111)', function () {
    ['service' => $service] = seedBookingFixture();

    $this->get('/booking')
        ->assertOk()
        ->assertSee('Pesan Layanan')
        ->assertSee('Poles Body');

    $response = $this->post('/booking', [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Budi Santoso',
        'whatsapp' => '081234567890',
        'plate_number' => 'D 1234 ABC',
        'consent_data' => '1',
        'consent_reminder' => '1',
    ]);

    $booking = Booking::query()->first();
    expect($booking)->not->toBeNull();

    $response->assertRedirect(route('booking.konfirmasi', ['kode' => $booking->booking_code]));

    // Mengikuti redirect ke S3 Konfirmasi
    $this->get(route('booking.konfirmasi', ['kode' => $booking->booking_code]))
        ->assertOk()
        ->assertSee('Pesanan Anda berhasil disimpan')
        ->assertSee($booking->booking_code)
        ->assertSee('D 1234 ABC')
        ->assertSee('Rp450.000')
        ->assertSee('Lihat status pengerjaan')
        ->assertSee('Simpan tautan ke WhatsApp saya');
});

it('menampilkan pesan galat bahasa Indonesia tanpa menghapus isian lain (T-106, FR-01.5)', function () {
    ['service' => $service] = seedBookingFixture();

    $response = $this->from('/booking')->post('/booking', [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Budi Santoso',
        'whatsapp' => '12345', // salah format
        'plate_number' => '', // kosong
        // consent_data tidak dicentang
    ]);

    $response->assertRedirect('/booking')
        ->assertSessionHasErrors(['whatsapp', 'plate_number', 'consent_data'])
        ->assertSessionHasInput('name', 'Budi Santoso');
});

it('menampilkan panel bentrok beserta 3 saran jam terdekat saat jam sudah terisi (TC-01, T-111)', function () {
    ['service' => $service] = seedBookingFixture(1);

    // Pesanan pertama berhasil mengambil 10:00 pada satu-satunya area kerja
    $this->post('/booking', [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Pemesan Satu',
        'whatsapp' => '081200000001',
        'plate_number' => 'D 1111 AA',
        'consent_data' => '1',
    ])->assertRedirect();

    // Pesanan kedua di jam yang sama ditolak + dapat 3 saran jam terdekat, isian dipertahankan
    $second = $this->from('/booking')->post('/booking', [
        'service_id' => $service->id,
        'car_size' => CarSize::Sedang->value,
        'date' => '2026-12-08',
        'time' => '10:00',
        'name' => 'Pemesan Dua',
        'whatsapp' => '081200000002',
        'plate_number' => 'D 2222 BB',
        'consent_data' => '1',
    ]);

    $second->assertRedirect(route('booking.create'))
        ->assertSessionHas('slot_taken')
        ->assertSessionHasInput('name', 'Pemesan Dua')
        ->assertSessionHasInput('plate_number', 'D 2222 BB');

    $slotTaken = session('slot_taken');
    expect($slotTaken['requested_time'])->toBe('10:00')
        ->and($slotTaken['nearest_slots'])->toHaveCount(3);
});

it('menolak akses S3 Konfirmasi tanpa sesi pemesan yang sah (SDD 3.7)', function () {
    ['service' => $service] = seedBookingFixture();
    $booking = Booking::factory()->create(['service_id' => $service->id]);

    $this->get(route('booking.konfirmasi', ['kode' => $booking->booking_code]))
        ->assertNotFound();
});
