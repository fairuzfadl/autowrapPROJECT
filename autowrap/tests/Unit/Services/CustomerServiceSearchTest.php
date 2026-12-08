<?php

use App\Enums\Stage;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Services\CustomerService;
use App\Services\WarrantyService;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->customers = app(CustomerService::class);

    $this->budi = Customer::factory()->create(['name' => 'Budi Santoso', 'whatsapp' => '6281234567890']);
    Vehicle::factory()->create(['customer_id' => $this->budi->id, 'plate_number' => 'D 1234 ABC']);
    Vehicle::factory()->create(['customer_id' => $this->budi->id, 'plate_number' => 'B 9 XYZ']);

    $this->siti = Customer::factory()->create(['name' => 'Siti Rahma', 'whatsapp' => '6281399887766']);
    Vehicle::factory()->create(['customer_id' => $this->siti->id, 'plate_number' => 'F 5678 QRS']);
});

// search -----------------------------------------------------------------------------------------

it('mencari pelanggan lewat potongan nama tanpa memperhatikan huruf besar/kecil (FR-14.1, T-307)', function (string $term) {
    expect($this->customers->search($term)->pluck('id')->all())->toBe([$this->budi->id]);
})->with(['budi', 'SANTOSO', 'di san']);

it('mencari lewat nomor WhatsApp: awalan 0 dibaca 62, potongan tengah juga cocok', function (string $term) {
    expect($this->customers->search($term)->pluck('id')->all())->toBe([$this->budi->id]);
})->with(['0812-3456-7890', '081234567890', '+62 812 3456 7890', '6281234567890', '3456', '7890']);

it('nomor kurang dari 3 digit tidak dipakai mencari WhatsApp', function () {
    // "08" akan cocok dengan kedua nomor bila dipakai; tidak ada nama atau plat yang memuat "08".
    expect($this->customers->search('08'))->toBeEmpty();
});

it('mencari lewat plat tanpa memperhatikan spasi, tanda hubung, dan huruf besar/kecil', function (string $term, int|string $owner) {
    $expected = $owner === 'budi' ? $this->budi->id : $this->siti->id;

    expect($this->customers->search($term)->pluck('id')->all())->toBe([$expected]);
})->with([
    'tanpa spasi' => ['d1234abc', 'budi'],
    'huruf besar dengan spasi' => ['D 1234 ABC', 'budi'],
    'potongan' => ['1234 ab', 'budi'],
    'dengan tanda hubung' => ['d-1234', 'budi'],
    'plat lain milik pelanggan yang sama' => ['b9xyz', 'budi'],
    'pelanggan lain' => ['f 5678', 'siti'],
]);

it('istilah yang memuat huruf tidak dipakai mencari WhatsApp (plat "D 1234 AB" tidak menjaring nomor berisi 1234)', function () {
    // WhatsApp Budi 6281234567890 memuat "1234", tetapi istilah ini jelas sebuah plat.
    expect($this->customers->search('F 1234 AB'))->toBeEmpty()
        ->and($this->customers->search('1234')->pluck('id')->all())->toBe([$this->budi->id]);
});

it('pelanggan yang cocok lewat dua jalur hanya muncul satu kali', function () {
    Vehicle::factory()->create(['customer_id' => $this->budi->id, 'plate_number' => 'Z 1 BUD']);

    expect($this->customers->search('bud')->pluck('id')->all())->toBe([$this->budi->id]);
});

it('karakter khusus LIKE dicocokkan apa adanya dan tidak menjadi wildcard', function (string $term) {
    expect($this->customers->search($term))->toBeEmpty();
})->with(['%', '_', 'B%', '\\']);

it('pelanggan yang sudah dianonimkan tidak ikut hasil pencarian', function () {
    $this->customers->anonymize($this->budi, Scenario::pemilik());

    expect($this->customers->search('Budi'))->toBeEmpty()
        ->and($this->customers->search('081234567890'))->toBeEmpty()
        ->and($this->customers->search('D 1234 ABC'))->toBeEmpty()
        ->and($this->customers->search('Dihapus'))->toBeEmpty();
});

it('kata kunci kosong memberi pelanggan terbaru lebih dulu dan menghormati batas jumlah', function () {
    $newest = Customer::factory()->create(['name' => 'Zaki Terbaru']);

    expect($this->customers->search('')->pluck('id')->all())->toBe([$newest->id, $this->siti->id, $this->budi->id])
        ->and($this->customers->search('   ', 2)->pluck('id')->all())->toBe([$newest->id, $this->siti->id]);
});

it('hasil pencarian berurut menurut nama lalu id dan memuat kendaraan', function () {
    Customer::factory()->create(['name' => 'Budi Anwar']);

    $result = $this->customers->search('budi');

    expect($result->pluck('name')->all())->toBe(['Budi Anwar', 'Budi Santoso'])
        ->and($result->last()->relationLoaded('vehicles'))->toBeTrue()
        ->and($result->last()->vehicles->pluck('plate_number')->all())->toBe(['D 1234 ABC', 'B 9 XYZ']);
});

it('setiap baris membawa jumlah pesanan dan jam mulai kunjungan terakhir', function () {
    Scenario::pricedBooking(attributes: ['customer_id' => $this->budi->id, 'start_at' => jakarta('2026-11-01 10:00'), 'end_at' => jakarta('2026-11-01 11:00')]);
    Scenario::pricedBooking(attributes: ['customer_id' => $this->budi->id, 'start_at' => jakarta('2026-12-05 14:00'), 'end_at' => jakarta('2026-12-05 15:00')]);

    $budi = $this->customers->search('budi')->sole();
    $siti = $this->customers->search('siti')->sole();

    expect($budi->bookings_count)->toBe(2)
        ->and($budi->last_visit_at)->toBe('2026-12-05 14:00:00')
        ->and($siti->bookings_count)->toBe(0)
        ->and($siti->last_visit_at)->toBeNull();
});

// profile ----------------------------------------------------------------------------------------

it('profil memuat kendaraan dan riwayat pesanan terbaru dulu beserta layanan, nota, dan garansi (T-307, FR-14.3)', function () {
    $old = Scenario::pricedBooking(350000, Scenario::warrantyService(30, null), Stage::Diambil, [
        'customer_id' => $this->budi->id,
        'start_at' => jakarta('2026-10-01 10:00'),
        'end_at' => jakarta('2026-10-01 11:00'),
    ]);
    $new = Scenario::pricedBooking(250000, null, Stage::Batal, [
        'customer_id' => $this->budi->id,
        'start_at' => jakarta('2026-12-05 10:00'),
        'end_at' => jakarta('2026-12-05 11:00'),
    ]);
    $invoice = Scenario::invoice($old);
    app(WarrantyService::class)->createForBooking($old, jakarta('2026-10-01 12:00'));

    $profile = $this->customers->profile(Customer::query()->findOrFail($this->budi->id));

    expect($profile->vehicles->pluck('plate_number')->all())->toContain('D 1234 ABC', 'B 9 XYZ')
        ->and($profile->vehicles->pluck('id')->all())->toBe($profile->vehicles->pluck('id')->sort()->values()->all())
        ->and($profile->bookings->pluck('id')->all())->toBe([$new->id, $old->id])
        ->and($profile->bookings[0]->stage)->toBe(Stage::Batal)
        ->and($profile->bookings[1]->relationLoaded('service'))->toBeTrue()
        ->and($profile->bookings[1]->relationLoaded('vehicle'))->toBeTrue()
        ->and($profile->bookings[1]->invoice->id)->toBe($invoice->id)
        ->and($profile->bookings[1]->warranty->relationLoaded('claims'))->toBeTrue()
        ->and($profile->bookings[0]->invoice)->toBeNull()
        ->and($profile->bookings[0]->warranty)->toBeNull();
});

it('profil pelanggan tanpa pesanan memberi daftar pesanan kosong', function () {
    $profile = $this->customers->profile($this->siti);

    expect($profile->bookings)->toBeEmpty()
        ->and($profile->vehicles)->toHaveCount(1);
});
