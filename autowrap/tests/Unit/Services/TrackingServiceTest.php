<?php

use App\Enums\Stage;
use App\Models\Customer;
use App\Services\TrackingService;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->tracking = app(TrackingService::class);
    $this->customer = Customer::factory()->create(['whatsapp' => '6281234567890']); // 4 digit terakhir: 7890
    $this->booking = Scenario::pricedBooking(attributes: [
        'customer_id' => $this->customer->id,
        'booking_code' => 'BK-261207-7K3P',
        'tracking_token' => 'AbCdEfGhIjKlMnOpQrStUvWxYz012345',
    ]);
});

it('mengembalikan token pelacakan bila kode booking dan 4 digit terakhir WhatsApp cocok (T-311, FR-23.3)', function () {
    expect($this->tracking->findTrackingToken('BK-261207-7K3P', '7890'))->toBe('AbCdEfGhIjKlMnOpQrStUvWxYz012345');
});

it('kode booking tidak peka huruf besar/kecil dan toleran terhadap spasi atau tanda hubung yang hilang', function (string $code) {
    expect($this->tracking->findTrackingToken($code, '7890'))->toBe($this->booking->tracking_token);
})->with([
    'huruf kecil' => ['bk-261207-7k3p'],
    'campuran' => ['Bk-261207-7K3p'],
    'spasi sebagai pemisah' => ['BK 261207 7K3P'],
    'tanpa pemisah' => ['BK2612077K3P'],
    'spasi di tepi' => ['  bk-261207-7k3p  '],
]);

it('4 digit boleh diketik dengan spasi atau tanda hubung', function (string $digits) {
    expect($this->tracking->findTrackingToken('BK-261207-7K3P', $digits))->toBe($this->booking->tracking_token);
})->with(['78 90', '78-90', ' 7890 ']);

it('nomor tersimpan dalam format lain tetap dibandingkan lewat 4 digit terakhirnya', function () {
    $this->customer->update(['whatsapp' => '+62 812-3456-7890']);

    expect($this->tracking->findTrackingToken('BK-261207-7K3P', '7890'))->toBe($this->booking->tracking_token);
});

it('semua kegagalan menghasilkan null tanpa membedakan penyebabnya', function (string $code, string $digits) {
    expect($this->tracking->findTrackingToken($code, $digits))->toBeNull();
})->with([
    'digit salah' => ['BK-261207-7K3P', '7891'],
    'kode tidak ada' => ['BK-261207-ZZZZ', '7890'],
    'kode kosong' => ['', '7890'],
    'kode bukan kode booking' => ['halo', '7890'],
    'kode terlalu pendek' => ['BK-1-2', '7890'],
    'kode dengan karakter berlebih' => ['BK-261207-7K3P-X', '7890'],
    'digit kosong' => ['BK-261207-7K3P', ''],
    'digit kurang dari 4' => ['BK-261207-7K3P', '890'],
    'digit lebih dari 4' => ['BK-261207-7K3P', '67890'],
    'nomor lengkap bukan 4 digit' => ['BK-261207-7K3P', '081234567890'],
    'huruf menggantikan digit' => ['BK-261207-7K3P', '78a0'],
]);

it('pelanggan yang sudah dianonimkan tidak pernah cocok walau nomor penggantinya berakhir dengan digit yang sama', function () {
    $this->customer->forceFill(['whatsapp' => 'x7890', 'deleted_at' => now()])->save();

    expect($this->tracking->findTrackingToken('BK-261207-7K3P', '7890'))->toBeNull();
});

it('pesanan Batal tetap dapat dicek karena halaman status menampilkan keadaannya', function () {
    $this->booking->update(['stage' => Stage::Batal]);

    expect($this->tracking->findTrackingToken('BK-261207-7K3P', '7890'))->toBe($this->booking->tracking_token);
});

it('token yang dikembalikan sama persis, termasuk huruf besar/kecil, dan tidak tertukar antar pesanan', function () {
    $other = Customer::factory()->create(['whatsapp' => '6281200001111']);
    $otherBooking = Scenario::pricedBooking(attributes: ['customer_id' => $other->id, 'booking_code' => 'BK-261207-AAAA']);

    expect($this->tracking->findTrackingToken('BK-261207-AAAA', '1111'))->toBe($otherBooking->tracking_token)
        ->and($this->tracking->findTrackingToken('BK-261207-AAAA', '7890'))->toBeNull()
        ->and($this->tracking->findTrackingToken('BK-261207-7K3P', '1111'))->toBeNull();
});
