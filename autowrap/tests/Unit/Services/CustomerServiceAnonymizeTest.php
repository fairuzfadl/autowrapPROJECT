<?php

use App\Enums\PaymentMethod;
use App\Enums\ReminderStatus;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MessageLog;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Services\CustomerService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\TrackingService;
use App\Services\WarrantyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $this->customers = app(CustomerService::class);
    $this->pemilik = Scenario::pemilik();
    $this->kasir = Scenario::kasir();

    $this->customer = Customer::factory()->withReminderConsent()->create([
        'name' => 'Budi Santoso',
        'whatsapp' => '6281234567890',
    ]);
    $this->vehicle = Vehicle::factory()->create([
        'customer_id' => $this->customer->id,
        'plate_number' => 'D 1234 ABC',
        'car_model' => 'Toyota Fortuner',
    ]);
    $this->booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90), Stage::Selesai, [
        'customer_id' => $this->customer->id,
        'vehicle_id' => $this->vehicle->id,
        'booking_code' => 'BK-261207-7K3P',
    ]);
});

it('Pemilik menganonimkan pelanggan: nama, nomor, dan persetujuan ditimpa, deleted_at terisi (NFR-07, T-310)', function () {
    $result = $this->customers->anonymize($this->customer, $this->pemilik);
    $fresh = Customer::query()->findOrFail($this->customer->id);

    expect($result)->toBe($this->customer) // instans pemanggil ikut tersinkron
        ->and($this->customer->name)->toBe('Dihapus')
        ->and($fresh->name)->toBe(CustomerService::ANONYMIZED_NAME)
        ->and($fresh->whatsapp)->toBe('x'.$this->customer->id)
        ->and($fresh->consent_data)->toBeFalse()
        ->and($fresh->consent_reminder)->toBeFalse()
        ->and($fresh->deleted_at->equalTo(jakarta('2026-12-07 09:00:00')))->toBeTrue();
});

it('plat dan model kendaraan milik pelanggan ikut dikosongkan karena dapat mengidentifikasi pemilik', function () {
    $second = Vehicle::factory()->create(['customer_id' => $this->customer->id, 'plate_number' => 'B 9 XYZ']);

    $this->customers->anonymize($this->customer, $this->pemilik);

    expect($this->vehicle->fresh()->plate_number)->toBe('X-'.$this->vehicle->id)
        ->and($this->vehicle->fresh()->car_model)->toBeNull()
        ->and($second->fresh()->plate_number)->toBe('X-'.$second->id);
});

it('TIDAK DAPAT DIBATALKAN: nilai asli tidak tersisa di tabel pelanggan maupun kendaraan', function () {
    $this->customers->anonymize($this->customer, $this->pemilik);

    expect(Customer::query()->where('name', 'Budi Santoso')->count())->toBe(0)
        ->and(Customer::query()->where('whatsapp', '6281234567890')->count())->toBe(0)
        ->and(Vehicle::query()->where('plate_number', 'D 1234 ABC')->count())->toBe(0)
        ->and(Vehicle::query()->where('car_model', 'Toyota Fortuner')->count())->toBe(0);
});

it('pesanan, nota, pembayaran, garansi, dan catatan pesan tetap utuh sehingga laporan keuangan tidak berubah', function () {
    $invoice = Scenario::invoice($this->booking, $this->kasir);
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Dp, 100000, $this->kasir);
    app(PaymentService::class)->recordPayment($invoice, PaymentMethod::Tunai, 250000, $this->kasir);
    app(WarrantyService::class)->createForBooking($this->booking);
    app(NotificationService::class)->notifyFinished($this->booking);

    $before = [
        'bookings' => DB::table('bookings')->orderBy('id')->get()->all(),
        'invoices' => DB::table('invoices')->orderBy('id')->get()->all(),
        'payments' => DB::table('payments')->orderBy('id')->get()->all(),
        'warranties' => DB::table('warranties')->orderBy('id')->get()->all(),
        'message_logs' => DB::table('message_logs')->orderBy('id')->get()->all(),
    ];

    $this->customers->anonymize($this->customer, $this->pemilik);

    foreach ($before as $table => $rows) {
        expect(DB::table($table)->orderBy('id')->get()->all())->toEqual($rows, "tabel {$table} berubah");
    }

    expect(Booking::query()->whereKey($this->booking->id)->value('customer_id'))->toBe($this->customer->id)
        ->and(Invoice::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(2)
        ->and(Warranty::query()->count())->toBe(1)
        ->and(MessageLog::query()->count())->toBe(1);
});

it('pengingat yang masih menunggu menjadi Dilewati; yang sudah Terkirim tidak diubah', function () {
    app(WarrantyService::class)->createForBooking($this->booking);
    $sent = Scenario::reminder('2026-09-01', $this->customer, ReminderStatus::Terkirim);
    $other = Scenario::reminder('2026-12-07'); // pelanggan lain

    $this->customers->anonymize($this->customer, $this->pemilik);

    expect(Reminder::query()->where('booking_id', $this->booking->id)->sole()->status)->toBe(ReminderStatus::Dilewati)
        ->and($sent->fresh()->status)->toBe(ReminderStatus::Terkirim)
        ->and($other->fresh()->status)->toBe(ReminderStatus::Menunggu);
});

it('IDEMPOTEN: menganonimkan dua kali tidak galat dan tidak mengubah apa pun', function () {
    $this->customers->anonymize($this->customer, $this->pemilik);
    $first = Customer::query()->findOrFail($this->customer->id);
    $vehicle = $this->vehicle->fresh();

    $this->travelTo(jakarta('2026-12-20 12:00:00'));
    $again = $this->customers->anonymize(Customer::query()->findOrFail($this->customer->id), $this->pemilik);

    expect($again->deleted_at->equalTo($first->deleted_at))->toBeTrue()
        ->and($again->name)->toBe('Dihapus')
        ->and($again->whatsapp)->toBe($first->whatsapp)
        ->and($this->vehicle->fresh()->plate_number)->toBe($vehicle->plate_number)
        ->and(Customer::query()->count())->toBe(1);
});

it('menganonimkan instans basi yang sudah dianonimkan di tempat lain tetap aman', function () {
    $stale = Customer::query()->findOrFail($this->customer->id);
    $this->customers->anonymize($this->customer, $this->pemilik);

    $result = $this->customers->anonymize($stale, $this->pemilik);

    expect($result->name)->toBe('Dihapus')
        ->and($result->whatsapp)->toBe('x'.$this->customer->id)
        ->and($stale->deleted_at)->not->toBeNull();
});

it('hanya Pemilik yang dapat menganonimkan (Kasir dan Teknisi ditolak, data tidak berubah)', function () {
    foreach ([$this->kasir, Scenario::teknisi()] as $actor) {
        expect(fn () => $this->customers->anonymize($this->customer, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Pemilik');
    }

    $fresh = Customer::query()->findOrFail($this->customer->id);

    expect($fresh->name)->toBe('Budi Santoso')
        ->and($fresh->deleted_at)->toBeNull()
        ->and($this->vehicle->fresh()->plate_number)->toBe('D 1234 ABC');
});

it('pelanggan anonim tidak lagi dapat dihubungi, dicari, atau dilacak lewat kode booking', function () {
    $this->customers->anonymize($this->customer, $this->pemilik);
    $fresh = Customer::query()->findOrFail($this->customer->id);

    expect(app(NotificationService::class)->notifyFinished($this->booking->fresh()))->toBeNull()
        ->and(app(TrackingService::class)->findTrackingToken('BK-261207-7K3P', '7890'))->toBeNull()
        ->and($this->customers->search('Budi'))->toBeEmpty()
        ->and($fresh->consent_reminder)->toBeFalse();
});

it('pelanggan yang datang lagi dengan nomor dan plat yang sama dianggap pelanggan baru, bukan data lama', function () {
    $this->customers->anonymize($this->customer, $this->pemilik);

    $again = $this->customers->findOrCreate('Budi Santoso', '0812-3456-7890', 'D 1234 ABC', true, false);

    expect($again['customer']->id)->not->toBe($this->customer->id)
        ->and($again['customer']->deleted_at)->toBeNull()
        ->and($again['vehicle']->id)->not->toBe($this->vehicle->id)
        ->and($again['vehicle']->customer_id)->toBe($again['customer']->id)
        ->and(Customer::query()->count())->toBe(2);
});

it('mencatat anonimisasi di log hanya dengan id (tanpa nama, nomor, atau plat)', function () {
    Log::spy();

    $this->customers->anonymize($this->customer, $this->pemilik);

    Log::shouldHaveReceived('info')->once()->with('customer.anonymized', [
        'customer_id' => $this->customer->id,
        'actor_id' => $this->pemilik->id,
    ]);
});

it('anonimisasi tidak mengubah pelanggan lain', function () {
    $other = Customer::factory()->withReminderConsent()->create(['name' => 'Siti Rahma', 'whatsapp' => '6281399887766']);
    $otherVehicle = Vehicle::factory()->create(['customer_id' => $other->id, 'plate_number' => 'F 5678 QRS']);

    $this->customers->anonymize($this->customer, $this->pemilik);

    expect($other->fresh()->name)->toBe('Siti Rahma')
        ->and($other->fresh()->deleted_at)->toBeNull()
        ->and($other->fresh()->consent_reminder)->toBeTrue()
        ->and($otherVehicle->fresh()->plate_number)->toBe('F 5678 QRS');
});
