<?php

use App\Enums\ClaimStatus;
use App\Enums\ReminderStatus;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Reminder;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\WarrantyService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->warranties = app(WarrantyService::class);
    $this->kasir = Scenario::kasir();
    // Pesanan Selesai dengan layanan bergaransi 30 hari dan pengingat tiap 90 hari.
    $this->selesai = fn (?int $days = 30, ?int $reminder = 90) => Scenario::pricedBooking(
        350000,
        Scenario::warrantyService($days ?? 0, $reminder),
        Stage::Selesai,
    );
});

// createForBooking -------------------------------------------------------------------------------

it('membuat garansi dari hari Selesai selama warranty_days dan pengingat menurut interval (T-304, FR-15, FR-16)', function () {
    $booking = ($this->selesai)();

    $warranty = $this->warranties->createForBooking($booking);

    expect($warranty)->toBeInstanceOf(Warranty::class)
        ->and($warranty->booking_id)->toBe($booking->id)
        ->and($warranty->start_date->toDateString())->toBe('2026-12-07')
        ->and($warranty->end_date->toDateString())->toBe('2027-01-06');

    $reminder = Reminder::query()->where('booking_id', $booking->id)->sole();

    expect($reminder->due_date->toDateString())->toBe('2027-03-07')
        ->and($reminder->status)->toBe(ReminderStatus::Menunggu)
        ->and($reminder->sent_at)->toBeNull();
});

it('garansi satu tahun berakhir persis satu tahun (365 hari) kemudian', function () {
    $booking = ($this->selesai)(365, 180);

    $warranty = $this->warranties->createForBooking($booking);

    expect($warranty->end_date->toDateString())->toBe('2027-12-07');
    expect(Reminder::query()->sole()->due_date->toDateString())->toBe('2027-06-05');
});

it('hari Selesai dibaca menurut zona Asia/Jakarta, bukan UTC', function () {
    $booking = ($this->selesai)();

    // 18.30 UTC sudah menjadi 01.30 hari berikutnya di Jakarta.
    $warranty = $this->warranties->createForBooking($booking, CarbonImmutable::parse('2026-12-20 18:30:00', 'UTC'));

    expect($warranty->start_date->toDateString())->toBe('2026-12-21')
        ->and($warranty->end_date->toDateString())->toBe('2027-01-20');
});

it('layanan tanpa garansi tidak membuat garansi dan mengembalikan null', function () {
    $booking = ($this->selesai)(0, null);

    expect($this->warranties->createForBooking($booking))->toBeNull()
        ->and(Warranty::query()->count())->toBe(0)
        ->and(Reminder::query()->count())->toBe(0);
});

it('layanan tanpa garansi tetapi berinterval pengingat hanya membuat pengingat', function () {
    $booking = ($this->selesai)(0, 60);

    expect($this->warranties->createForBooking($booking))->toBeNull()
        ->and(Warranty::query()->count())->toBe(0)
        ->and(Reminder::query()->sole()->due_date->toDateString())->toBe('2027-02-05');
});

it('layanan bergaransi tanpa interval pengingat tidak membuat pengingat', function () {
    $booking = ($this->selesai)(30, null);

    $this->warranties->createForBooking($booking);

    expect(Warranty::query()->count())->toBe(1)
        ->and(Reminder::query()->count())->toBe(0);
});

it('IDEMPOTEN: Selesai berulang tidak menggandakan garansi dan pengingat serta tidak menggeser tanggal', function () {
    $booking = ($this->selesai)();

    $first = $this->warranties->createForBooking($booking);
    $this->travelTo(jakarta('2026-12-20 09:00:00'));
    $second = $this->warranties->createForBooking($booking);

    expect($second->id)->toBe($first->id)
        ->and($second->start_date->toDateString())->toBe('2026-12-07')
        ->and(Warranty::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(Reminder::query()->where('booking_id', $booking->id)->count())->toBe(1);
});

it('dua instans pesanan basi yang sama-sama membuat garansi tetap menghasilkan satu garansi dan satu pengingat', function () {
    $booking = ($this->selesai)();
    $a = Booking::query()->findOrFail($booking->id);
    $b = Booking::query()->findOrFail($booking->id);

    $this->warranties->createForBooking($a);
    $this->warranties->createForBooking($b);

    expect(Warranty::query()->count())->toBe(1)
        ->and(Reminder::query()->count())->toBe(1);
});

it('basis data menolak garansi kedua untuk pesanan yang sama (UNIQUE booking_id)', function () {
    $booking = ($this->selesai)();
    $this->warranties->createForBooking($booking);

    expect(fn () => Warranty::query()->create([
        'booking_id' => $booking->id,
        'start_date' => '2026-12-08',
        'end_date' => '2027-01-07',
    ]))->toThrow(QueryException::class);
});

it('pesanan yang sudah tidak ada ditolak dengan BookingRuleViolation', function () {
    $booking = ($this->selesai)();
    Booking::query()->whereKey($booking->id)->delete();

    expect(fn () => $this->warranties->createForBooking($booking))->toThrow(BookingRuleViolation::class)
        ->and(fn () => $this->warranties->removeForBooking($booking))->toThrow(BookingRuleViolation::class);
});

// removeForBooking (mundur dari Selesai) -----------------------------------------------------------

it('mundur dari Selesai mencabut garansi dan pengingat yang menunggu', function () {
    $booking = ($this->selesai)();
    $this->warranties->createForBooking($booking);

    $this->warranties->removeForBooking($booking);

    expect(Warranty::query()->count())->toBe(0)
        ->and(Reminder::query()->count())->toBe(0);
});

it('garansi yang sudah punya keluhan tidak dihapus saat mundur, hanya pengingat yang menunggu', function () {
    $booking = ($this->selesai)();
    $warranty = $this->warranties->createForBooking($booking);
    $this->warranties->addClaim($warranty, 'Cat mengelupas di kap mesin', $this->kasir);

    $this->warranties->removeForBooking($booking);

    expect(Warranty::query()->whereKey($warranty->id)->exists())->toBeTrue()
        ->and(WarrantyClaim::query()->where('warranty_id', $warranty->id)->count())->toBe(1)
        ->and(Reminder::query()->count())->toBe(0);
});

it('pengingat yang sudah Terkirim atau Dilewati tetap sebagai riwayat dan tidak dibuat ulang pada Selesai berikutnya', function (ReminderStatus $status) {
    $booking = ($this->selesai)();
    $this->warranties->createForBooking($booking);
    Reminder::query()->where('booking_id', $booking->id)->update(['status' => $status->value]);

    $this->warranties->removeForBooking($booking);
    $this->warranties->createForBooking($booking);

    $reminder = Reminder::query()->where('booking_id', $booking->id)->sole();

    expect($reminder->status)->toBe($status);
})->with([
    'Terkirim' => [ReminderStatus::Terkirim],
    'Dilewati' => [ReminderStatus::Dilewati],
]);

it('mencabut berulang atau pada pesanan tanpa garansi tidak menimbulkan galat', function () {
    $booking = ($this->selesai)();

    $this->warranties->removeForBooking($booking);
    $this->warranties->createForBooking($booking);
    $this->warranties->removeForBooking($booking);
    $this->warranties->removeForBooking($booking);

    expect(Warranty::query()->count())->toBe(0);
});

it('garansi dibuat setelah mundur lalu Selesai kedua: satu garansi dengan tanggal baru', function () {
    $booking = ($this->selesai)();

    $this->warranties->createForBooking($booking);              // Selesai pertama (7 Des)
    $this->travelTo(jakarta('2026-12-08 10:00:00'));
    $this->warranties->removeForBooking($booking);              // Kasir mundur ke QC
    $this->travelTo(jakarta('2026-12-10 09:00:00'));
    $warranty = $this->warranties->createForBooking($booking);  // Selesai kedua (10 Des)

    expect(Warranty::query()->where('booking_id', $booking->id)->count())->toBe(1)
        ->and($warranty->start_date->toDateString())->toBe('2026-12-10')
        ->and($warranty->end_date->toDateString())->toBe('2027-01-09')
        ->and(Reminder::query()->where('booking_id', $booking->id)->sole()->due_date->toDateString())->toBe('2027-03-10');
});

it('Selesai kedua setelah mundur mempertahankan garansi yang sudah punya keluhan dengan tanggal semula', function () {
    $booking = ($this->selesai)();
    $warranty = $this->warranties->createForBooking($booking);
    $this->warranties->addClaim($warranty, 'Ada gelembung di bumper', $this->kasir);

    $this->warranties->removeForBooking($booking);
    $this->travelTo(jakarta('2026-12-10 09:00:00'));
    $again = $this->warranties->createForBooking($booking);

    expect($again->id)->toBe($warranty->id)
        ->and($again->start_date->toDateString())->toBe('2026-12-07')
        ->and(Warranty::query()->count())->toBe(1);
});

// isExpired --------------------------------------------------------------------------------------

it('garansi masih berlaku pada hari terakhir dan kedaluwarsa sehari sesudahnya', function (string $today, bool $expired) {
    $warranty = $this->warranties->createForBooking(($this->selesai)()); // berlaku 7 Des 2026 s.d. 6 Jan 2027

    expect($this->warranties->isExpired($warranty, jakarta($today)))->toBe($expired);
})->with([
    'hari pertama' => ['2026-12-07 00:00', false],
    'sehari sebelum akhir' => ['2027-01-05 23:59', false],
    'hari terakhir pagi' => ['2027-01-06 00:00', false],
    'hari terakhir malam' => ['2027-01-06 23:59', false],
    'sehari sesudah akhir' => ['2027-01-07 00:00', true],
    'jauh sesudahnya' => ['2028-01-01 12:00', true],
]);

it('isExpired membaca hari menurut Asia/Jakarta walau waktu diberikan dalam UTC', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());

    // 18.00 UTC tanggal 6 Jan = 01.00 tanggal 7 Jan di Jakarta.
    expect($this->warranties->isExpired($warranty, CarbonImmutable::parse('2027-01-06 18:00:00', 'UTC')))->toBeTrue();
});

it('isExpired memakai hari ini bila tanggal tidak diberikan', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());

    expect($this->warranties->isExpired($warranty))->toBeFalse();

    $this->travelTo(jakarta('2027-01-07 08:00:00'));

    expect($this->warranties->isExpired($warranty))->toBeTrue();
});

// addClaim dan updateClaim -----------------------------------------------------------------------

it('Kasir mencatat keluhan berstatus Baru dan merapikan spasi tepi (UC-11, FR-15.2)', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());

    $claim = $this->warranties->addClaim($warranty, "  Cat mengelupas di pintu kiri.\n ", $this->kasir);

    expect($claim->warranty_id)->toBe($warranty->id)
        ->and($claim->complaint)->toBe('Cat mengelupas di pintu kiri.')
        ->and($claim->status)->toBe(ClaimStatus::Baru)
        ->and($claim->handling_note)->toBeNull()
        ->and($warranty->claims()->count())->toBe(1);
});

it('keluhan pada garansi yang sudah kedaluwarsa tetap dapat dicatat', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());
    $this->travelTo(jakarta('2027-02-01 09:00:00'));

    expect($this->warranties->isExpired($warranty))->toBeTrue();

    $claim = $this->warranties->addClaim($warranty, 'Ada goresan baru', $this->kasir);

    expect($claim->exists)->toBeTrue();
});

it('menolak keluhan kosong atau lebih dari 2000 karakter dengan galat isian complaint', function (string $complaint) {
    $warranty = $this->warranties->createForBooking(($this->selesai)());

    try {
        $this->warranties->addClaim($warranty, $complaint, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('complaint');
    }

    expect(WarrantyClaim::query()->count())->toBe(0);
})->with([
    'kosong' => [''],
    'hanya spasi' => ["  \n\t "],
    '2001 karakter' => [str_repeat('a', 2001)],
]);

it('keluhan tepat 2000 karakter diterima (batas)', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());

    $claim = $this->warranties->addClaim($warranty, str_repeat('é', 2000), $this->kasir);

    expect(mb_strlen($claim->complaint))->toBe(2000);
});

it('hanya Kasir yang dapat mencatat keluhan atau mengubah statusnya', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());
    $claim = $this->warranties->addClaim($warranty, 'Keluhan', $this->kasir);

    foreach ([Scenario::pemilik(), Scenario::teknisi()] as $actor) {
        expect(fn () => $this->warranties->addClaim($warranty, 'Keluhan lain', $actor))
            ->toThrow(AuthorizationException::class)
            ->and(fn () => $this->warranties->updateClaim($claim, ClaimStatus::Selesai, 'Beres', $actor))
            ->toThrow(AuthorizationException::class);
    }

    expect(WarrantyClaim::query()->count())->toBe(1)
        ->and($claim->fresh()->status)->toBe(ClaimStatus::Baru);
});

it('Kasir memproses keluhan: Baru, Diproses, Selesai dengan catatan, dan dapat membukanya kembali', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());
    $claim = $this->warranties->addClaim($warranty, 'Cat memudar', $this->kasir);

    $this->warranties->updateClaim($claim, ClaimStatus::Diproses, 'Mobil dijadwalkan masuk Kamis.', $this->kasir);
    expect($claim->fresh()->status)->toBe(ClaimStatus::Diproses)
        ->and($claim->fresh()->handling_note)->toBe('Mobil dijadwalkan masuk Kamis.');

    $this->warranties->updateClaim($claim, ClaimStatus::Selesai, '  Dipoles ulang tanpa biaya.  ', $this->kasir);
    expect($claim->fresh()->status)->toBe(ClaimStatus::Selesai)
        ->and($claim->fresh()->handling_note)->toBe('Dipoles ulang tanpa biaya.');

    $this->warranties->updateClaim($claim, ClaimStatus::Diproses, null, $this->kasir);
    expect($claim->fresh()->status)->toBe(ClaimStatus::Diproses)
        ->and($claim->fresh()->handling_note)->toBeNull();
});

it('catatan penanganan lebih dari 2000 karakter ditolak dengan galat isian handling_note', function () {
    $warranty = $this->warranties->createForBooking(($this->selesai)());
    $claim = $this->warranties->addClaim($warranty, 'Cat memudar', $this->kasir);

    try {
        $this->warranties->updateClaim($claim, ClaimStatus::Diproses, str_repeat('x', 2001), $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('handling_note');
    }

    expect($claim->fresh()->status)->toBe(ClaimStatus::Baru);
});

// listWarranties ---------------------------------------------------------------------------------

it('daftar garansi memuat relasi, menandai kedaluwarsa, dan mengurutkan yang terbaru dulu (S14)', function () {
    $old = Scenario::pricedBooking(350000, Scenario::warrantyService(30, null), Stage::Selesai);
    $this->warranties->createForBooking($old, jakarta('2026-10-01 09:00:00')); // berakhir 31 Okt 2026
    $recent = ($this->selesai)();
    $this->warranties->createForBooking($recent);                              // berakhir 6 Jan 2027

    $list = $this->warranties->listWarranties();

    expect($list)->toHaveCount(2)
        ->and($list->pluck('booking_id')->all())->toBe([$recent->id, $old->id])
        ->and($list[0]->is_expired)->toBeFalse()
        ->and($list[1]->is_expired)->toBeTrue()
        ->and($list[0]->relationLoaded('claims'))->toBeTrue()
        ->and($list[0]->booking->relationLoaded('vehicle'))->toBeTrue()
        ->and($list[0]->booking->relationLoaded('service'))->toBeTrue()
        ->and($list[0]->booking->relationLoaded('customer'))->toBeTrue();
});

it('daftar garansi dapat disaring Aktif atau Kedaluwarsa dan hari terakhir masih Aktif', function () {
    $old = Scenario::pricedBooking(350000, Scenario::warrantyService(30, null), Stage::Selesai);
    $this->warranties->createForBooking($old, jakarta('2026-11-07 09:00:00')); // berakhir 7 Des 2026 (hari ini)
    $older = Scenario::pricedBooking(350000, Scenario::warrantyService(30, null), Stage::Selesai);
    $this->warranties->createForBooking($older, jakarta('2026-10-01 09:00:00')); // berakhir 31 Okt 2026

    $active = $this->warranties->listWarranties(expired: false);
    $expired = $this->warranties->listWarranties(expired: true);

    expect($active->pluck('booking_id')->all())->toBe([$old->id])
        ->and($expired->pluck('booking_id')->all())->toBe([$older->id])
        ->and($this->warranties->listWarranties())->toHaveCount(2);
});

it('daftar garansi dapat dicari lewat plat (tanpa spasi), nama, atau WhatsApp pelanggan', function () {
    $customer = Customer::factory()->create(['name' => 'Siti Rahma', 'whatsapp' => '6281399887766']);
    $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate_number' => 'B 4321 XYZ']);
    $target = Scenario::pricedBooking(350000, Scenario::warrantyService(30, null), Stage::Selesai, [
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
    ]);
    $this->warranties->createForBooking($target);
    // Pelanggan lain bernama tetap agar nama acak pabrik tidak kebetulan memuat "siti" atau "rahma".
    $other = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90), Stage::Selesai, [
        'customer_id' => Customer::factory()->create(['name' => 'Andi Wijaya'])->id,
    ]);
    $this->warranties->createForBooking($other);

    foreach (['b4321xyz', 'B 4321', 'siti', 'RAHMA', '0813-9988', '81399887766'] as $term) {
        expect($this->warranties->listWarranties($term)->pluck('booking_id')->all())->toBe([$target->id], "kata kunci: {$term}");
    }

    expect($this->warranties->listWarranties('tidak-ada'))->toBeEmpty()
        ->and($this->warranties->listWarranties('   '))->toHaveCount(2);
});

it('daftar garansi menghormati batas jumlah baris', function () {
    foreach (range(1, 3) as $ignored) {
        $this->warranties->createForBooking(($this->selesai)());
    }

    expect($this->warranties->listWarranties(limit: 2))->toHaveCount(2);
});
