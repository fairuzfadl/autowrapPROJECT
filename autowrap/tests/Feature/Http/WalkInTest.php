<?php

use App\Enums\BookingSource;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Customer;
use App\Support\BusinessSettings;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S10 Walk-in (T-209, FR-04.1, UC-08)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
    $this->area = Scenario::area('A1');
    $this->service = Scenario::service(60);
});

/** Isian walk-in yang sah; $overrides menimpa sebagian. */
function walkInForm(array $overrides = []): array
{
    return [
        'service_id' => test()->service->id,
        'car_size' => 'sedang',
        'plate_number' => 'D 7777 ZZ',
        'whatsapp' => '081234567890',
        ...$overrides,
    ];
}

it('mencatat walk-in di slot berikutnya lalu kembali ke papan pada barisnya dengan pesan hasil', function () {
    $response = $this->post('/kasir/walk-in', walkInForm());

    $booking = Booking::query()->firstOrFail();
    $response
        ->assertRedirect('/kasir/antrean#baris-'.$booking->id)
        ->assertSessionHas('ok', 'Walk-in D 7777 ZZ dicatat. Mulai 08.30 di area A1.')
        ->assertSessionHas('flash_row', $booking->id);

    expect($booking->source)->toBe(BookingSource::Walkin)
        ->and($booking->stage)->toBe(Stage::Menunggu)
        ->and($booking->created_by)->toBe($this->kasir->id)
        ->and($booking->start_at->format('Y-m-d H:i'))->toBe('2026-12-07 08:30')
        ->and($booking->technician_id)->toBeNull();
});

it('papan menampilkan pesan hasil dan mengilatkan baris walk-in yang baru', function () {
    $this->followingRedirects()
        ->post('/kasir/walk-in', walkInForm())
        ->assertOk()
        ->assertSee('Walk-in D 7777 ZZ dicatat. Mulai 08.30 di area A1.')
        ->assertSee('D 7777 ZZ')
        ->assertSee('animate-stage-flash', false);
});

it('memakai jam pilihan kasir (saran jam atau Ubah jam) bukan slot otomatis', function () {
    $this->post('/kasir/walk-in', walkInForm(['time' => '09:30']))
        ->assertSessionHas('ok', 'Walk-in D 7777 ZZ dicatat. Mulai 09.30 di area A1.');

    expect(Booking::query()->firstOrFail()->start_at->format('H:i'))->toBe('09:30');
});

it('menganggap jam kosong sebagai otomatis', function () {
    $this->post('/kasir/walk-in', walkInForm(['time' => '']))
        ->assertSessionHas('ok', 'Walk-in D 7777 ZZ dicatat. Mulai 08.30 di area A1.');
});

it('nama opsional: dipakai bila diisi, "Pelanggan" bila kosong; plat dan nomor dinormalkan', function () {
    $this->post('/kasir/walk-in', walkInForm(['name' => 'Siti Rahma', 'plate_number' => 'd 7777 zz']));
    $this->post('/kasir/walk-in', walkInForm(['plate_number' => 'B 1 AA', 'whatsapp' => '081211110000', 'time' => '10:00']));

    $named = Customer::query()->where('whatsapp', '6281234567890')->firstOrFail();
    $anonymous = Customer::query()->where('whatsapp', '6281211110000')->firstOrFail();

    expect($named->name)->toBe('Siti Rahma')
        ->and($named->vehicles()->firstOrFail()->plate_number)->toBe('D 7777 ZZ')
        ->and($anonymous->name)->toBe('Pelanggan');
});

it('menolak isian kosong dengan pesan Indonesia, mengingat dialog yang harus dibuka lagi, dan tidak membuat pesanan', function () {
    $this->from('/kasir/antrean')
        ->post('/kasir/walk-in', ['_dialog' => 'walk-in'])
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHasErrors([
            'service_id' => 'Pilih layanan terlebih dahulu.',
            'car_size' => 'Pilih ukuran mobil terlebih dahulu.',
            'plate_number' => 'Isi plat nomor, contoh D 1234 ABC.',
            'whatsapp' => 'Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.',
        ])
        ->assertSessionHasInput('_dialog', 'walk-in');

    expect(Booking::query()->count())->toBe(0);
});

it('menolak isian yang salah format dengan kalimat dari 04-UIUX-FLOW', function (array $override, string $field, string $message) {
    $this->from('/kasir/antrean')
        ->post('/kasir/walk-in', walkInForm($override))
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHasErrors([$field => $message]);

    expect(Booking::query()->count())->toBe(0);
})->with([
    'WhatsApp tanpa awalan 08 atau 62' => [['whatsapp' => '12345'], 'whatsapp', 'Nomor WhatsApp harus diawali 08 atau 62, contoh 081234567890.'],
    'plat terlalu pendek' => [['plate_number' => 'A'], 'plate_number', 'Isi plat nomor, contoh D 1234 ABC.'],
    'ukuran tidak dikenal' => [['car_size' => 'raksasa'], 'car_size', 'Pilih ukuran mobil yang tersedia.'],
    'layanan tidak ada' => [['service_id' => 99999], 'service_id', 'Layanan yang dipilih tidak tersedia.'],
    'format jam salah' => [['time' => '25:99'], 'time', 'Format jam tidak valid, contoh 14:30.'],
    'nama lebih dari 100 karakter' => [['name' => str_repeat('a', 101)], 'name', 'Nama maksimal 100 karakter.'],
]);

it('menolak layanan yang nonaktif', function () {
    $this->service->update(['is_active' => false]);

    $this->from('/kasir/antrean')
        ->post('/kasir/walk-in', walkInForm())
        ->assertSessionHasErrors(['service_id' => 'Layanan yang dipilih tidak tersedia.']);
});

it('aturan jam dari service tampil sebagai galat isian dan membuka lagi lembar walk-in', function (string $time, string $message) {
    $this->from('/kasir/antrean')
        ->post('/kasir/walk-in', walkInForm(['time' => $time]))
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHasErrors(['time' => $message])
        ->assertSessionHas('open_dialog', 'walk-in');
})->with([
    'bukan kelipatan 30 menit' => ['09:15', 'Jam harus kelipatan 30 menit.'],
    'sebelum slot berikutnya' => ['08:00', 'Jam walk-in paling awal 08.30.'],
]);

it('jam penuh: pesan, hingga 3 saran jam, isian tetap, dan tidak ada pesanan baru (TC-15)', function () {
    Scenario::booking($this->service, '2026-12-07 09:00'); // area A1 satu-satunya: 09.00-10.00

    $response = $this->post('/kasir/walk-in', walkInForm(['_dialog' => 'walk-in']));

    $response
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHas('open_dialog', 'walk-in')
        ->assertSessionHasInput('plate_number', 'D 7777 ZZ')
        ->assertSessionHasInput('whatsapp', '081234567890')
        ->assertSessionHas('slot_taken', fn (array $taken): bool => $taken['context'] === 'walkin'
            && $taken['requested'] === '08:30'
            && $taken['message'] === 'Semua area kerja penuh pada jam 08.30. Pilih salah satu jam kosong terdekat hari ini.'
            && $taken['times'] === ['10:00', '10:30', '11:00']);

    expect(Booking::query()->count())->toBe(1);
});

it('lembar walk-in menampilkan jam penuh dan saran jam sebagai tombol kirim ulang dengan isian yang sama', function () {
    Scenario::booking($this->service, '2026-12-07 09:00');

    $this->followingRedirects()
        ->post('/kasir/walk-in', walkInForm(['_dialog' => 'walk-in']))
        ->assertOk()
        ->assertSee('Jam tersebut penuh')
        ->assertSee('Semua area kerja penuh pada jam 08.30.')
        ->assertSee('name="time" value="10:00"', false)
        ->assertSee('name="time" value="10:30"', false)
        ->assertSee('name="time" value="11:00"', false)
        ->assertSee('value="D 7777 ZZ"', false)
        ->assertSee('value="081234567890"', false);
});

it('memilih saran jam mencatat walk-in pada jam itu', function () {
    Scenario::booking($this->service, '2026-12-07 09:00');

    $this->post('/kasir/walk-in', walkInForm(['time' => '10:00']))
        ->assertSessionHas('ok', 'Walk-in D 7777 ZZ dicatat. Mulai 10.00 di area A1.');

    expect(Booking::query()->count())->toBe(2);
});

it('menjelaskan bila tidak ada jam kosong lagi hari ini', function () {
    $this->travelTo(jakarta('2026-12-07 20:30:00')); // layanan 60 menit dari 20.30 melewati jam tutup 21.00

    $this->post('/kasir/walk-in', walkInForm())
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHas('slot_taken', fn (array $taken): bool => $taken['times'] === []
            && $taken['message'] === 'Tidak ada jam kosong lagi hari ini untuk layanan ini.');
});

it('bengkel tutup hari ini: pesan aturan di papan, bukan galat 500', function () {
    app(BusinessSettings::class)->set('closed_weekdays', '1'); // Senin

    $this->post('/kasir/walk-in', walkInForm())
        ->assertRedirect('/kasir/antrean')
        ->assertSessionHas('error', 'Bengkel tutup hari ini, pesanan walk-in tidak dapat dicatat.');

    expect(Booking::query()->count())->toBe(0);
});
