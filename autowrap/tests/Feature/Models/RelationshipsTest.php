<?php

use App\Enums\BookingSource;
use App\Enums\CarSize;
use App\Enums\ClaimStatus;
use App\Enums\MessageChannel;
use App\Enums\MessageType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PhotoType;
use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Enums\Stage;
use App\Enums\StockMovementType;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\BookingSlot;
use App\Models\BookingStageLog;
use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MessageLog;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\StockMovement;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WorkArea;
use App\Support\TokenGenerator;
use Illuminate\Support\Facades\Hash;

describe('Booking', function () {
    it('belongsTo customer, vehicle, service, workArea, technician, creator', function () {
        $technician = User::factory()->teknisi()->create();
        $cashier = User::factory()->kasir()->create();

        $booking = Booking::factory()->create([
            'technician_id' => $technician->id,
            'created_by' => $cashier->id,
        ]);

        expect($booking->customer)->toBeInstanceOf(Customer::class)
            ->and($booking->vehicle)->toBeInstanceOf(Vehicle::class)
            ->and($booking->service)->toBeInstanceOf(Service::class)
            ->and($booking->workArea)->toBeInstanceOf(WorkArea::class)
            ->and($booking->technician->is($technician))->toBeTrue()
            ->and($booking->creator->is($cashier))->toBeTrue()
            ->and($booking->vehicle->customer_id)->toBe($booking->customer_id);
    });

    it('technician dan creator boleh null', function () {
        $booking = Booking::factory()->create();

        expect($booking->technician)->toBeNull()
            ->and($booking->creator)->toBeNull();
    });

    it('hasMany slots, stageLogs, photos, reminders, stockMovements, messageLogs', function () {
        $booking = Booking::factory()->create();
        $user = User::factory()->kasir()->create();
        $material = Material::factory()->create();

        BookingSlot::create(['booking_id' => $booking->id, 'work_area_id' => $booking->work_area_id, 'slot_start' => '2026-12-02 10:00:00']);
        BookingSlot::create(['booking_id' => $booking->id, 'work_area_id' => $booking->work_area_id, 'slot_start' => '2026-12-02 10:30:00']);
        BookingStageLog::create(['booking_id' => $booking->id, 'from_stage' => null, 'to_stage' => Stage::Menunggu, 'changed_by' => $user->id]);
        BookingPhoto::create(['booking_id' => $booking->id, 'type' => PhotoType::Sebelum, 'file_path' => 'photos/a.jpg', 'uploaded_by' => $user->id]);
        Reminder::create(['booking_id' => $booking->id, 'due_date' => '2027-03-01']);
        StockMovement::create(['material_id' => $material->id, 'type' => StockMovementType::Keluar, 'qty' => 30, 'booking_id' => $booking->id]);
        MessageLog::create(['customer_id' => $booking->customer_id, 'booking_id' => $booking->id, 'type' => MessageType::Selesai, 'channel' => MessageChannel::Tautan, 'status' => 'siap']);

        expect($booking->slots)->toHaveCount(2)
            ->and($booking->stageLogs)->toHaveCount(1)
            ->and($booking->photos)->toHaveCount(1)
            ->and($booking->reminders)->toHaveCount(1)
            ->and($booking->stockMovements)->toHaveCount(1)
            ->and($booking->messageLogs)->toHaveCount(1);
    });

    it('hasOne invoice dan warranty', function () {
        $booking = Booking::factory()->create();
        $cashier = User::factory()->kasir()->create();

        expect($booking->invoice)->toBeNull()->and($booking->warranty)->toBeNull();

        $invoice = Invoice::create([
            'booking_id' => $booking->id,
            'invoice_number' => 'INV-261201-0001',
            'total' => 100000,
            'issued_by' => $cashier->id,
            'issued_at' => now(),
            'public_token' => TokenGenerator::make32(),
        ]);
        $warranty = Warranty::create(['booking_id' => $booking->id, 'start_date' => '2026-12-01', 'end_date' => '2027-12-01']);

        $booking->refresh();

        expect($booking->invoice->is($invoice))->toBeTrue()
            ->and($booking->warranty->is($warranty))->toBeTrue();
    });

    it('meng-cast kolom ke enum dan desimal', function () {
        $booking = Booking::factory()->create([
            'car_size' => CarSize::Besar,
            'source' => BookingSource::Walkin,
            'stage' => Stage::Qc,
            'price' => 1234567.5,
        ])->fresh();

        expect($booking->car_size)->toBe(CarSize::Besar)
            ->and($booking->source)->toBe(BookingSource::Walkin)
            ->and($booking->stage)->toBe(Stage::Qc)
            ->and($booking->price)->toBe('1234567.50')
            ->and($booking->start_at)->toBeInstanceOf(DateTimeInterface::class)
            ->and($booking->end_at->greaterThan($booking->start_at))->toBeTrue();
    });

    it('tahap bawaan pesanan baru adalah menunggu', function () {
        $booking = new Booking;

        expect($booking->stage)->toBe(Stage::Menunggu);
    });

    it('tracking_token tidak ikut serialisasi tetapi tetap dapat dibaca', function () {
        $booking = Booking::factory()->create();

        expect($booking->toArray())->not->toHaveKey('tracking_token')
            ->and(strlen($booking->tracking_token))->toBe(32);
    });
});

describe('Customer dan Vehicle', function () {
    it('Customer hasMany vehicles, bookings, subscriptions, messageLogs', function () {
        $customer = Customer::factory()->create();
        Vehicle::factory()->count(2)->create(['customer_id' => $customer->id]);
        Booking::factory()->create(['customer_id' => $customer->id]);

        $package = SubscriptionPackage::create(['name' => 'Paket 4x Cuci', 'visit_quota' => 4, 'validity_days' => 90, 'price' => 300000]);
        CustomerSubscription::create([
            'customer_id' => $customer->id,
            'package_id' => $package->id,
            'remaining_visits' => 4,
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-01',
        ]);
        MessageLog::create(['customer_id' => $customer->id, 'type' => MessageType::Pengingat, 'channel' => MessageChannel::Api, 'status' => 'terkirim', 'sent_at' => now()]);

        // 2 kendaraan dibuat langsung + 1 dari pabrik pesanan (kendaraan ikut pelanggan yang sama)
        expect($customer->vehicles)->toHaveCount(3)
            ->and($customer->bookings)->toHaveCount(1)
            ->and($customer->subscriptions)->toHaveCount(1)
            ->and($customer->messageLogs)->toHaveCount(1);
    });

    it('Vehicle belongsTo customer dan hasMany bookings', function () {
        $booking = Booking::factory()->create();
        $vehicle = $booking->vehicle;

        expect($vehicle->customer->is($booking->customer))->toBeTrue()
            ->and($vehicle->bookings)->toHaveCount(1);
    });

    it('Customer: consent di-cast boolean dan deleted_at datetime nullable', function () {
        $customer = Customer::factory()->create(['consent_reminder' => true])->fresh();

        expect($customer->consent_data)->toBeTrue()
            ->and($customer->consent_reminder)->toBeTrue()
            ->and($customer->deleted_at)->toBeNull();

        $customer->update(['deleted_at' => now()]);

        expect($customer->fresh()->deleted_at)->toBeInstanceOf(DateTimeInterface::class);
    });
});

describe('Service, harga, dan bahan', function () {
    it('Service hasMany prices dan bookings', function () {
        $service = Service::factory()->create();

        foreach (CarSize::cases() as $i => $size) {
            ServicePrice::create(['service_id' => $service->id, 'car_size' => $size, 'price' => 100000 + $i * 25000]);
        }
        Booking::factory()->create(['service_id' => $service->id]);

        expect($service->prices)->toHaveCount(3)
            ->and($service->prices->firstWhere('car_size', CarSize::Besar)->price)->toBe('150000.00')
            ->and($service->bookings)->toHaveCount(1)
            ->and($service->prices->first()->service->is($service))->toBeTrue();
    });

    it('Service belongsToMany materials dengan takaran qty_per_service di pivot (dan sebaliknya)', function () {
        $service = Service::factory()->create();
        [$wax, $shampoo] = Material::factory()->count(2)->create();

        $service->materials()->attach([
            $wax->id => ['qty_per_service' => 30],
            $shampoo->id => ['qty_per_service' => 100.5],
        ]);

        $service->load('materials');

        expect($service->materials)->toHaveCount(2)
            ->and($service->materials->firstWhere('id', $wax->id)->pivot->qty_per_service)->toBe('30.00')
            ->and($service->materials->firstWhere('id', $shampoo->id)->pivot->qty_per_service)->toBe('100.50')
            ->and($wax->services)->toHaveCount(1)
            ->and($wax->services->first()->is($service))->toBeTrue();
    });

    it('Material hasMany stockMovements dan meng-cast stok desimal', function () {
        $material = Material::factory()->create(['stock_qty' => 1500.5, 'min_stock' => 200]);
        StockMovement::create(['material_id' => $material->id, 'type' => StockMovementType::Masuk, 'qty' => 500]);

        expect($material->stockMovements)->toHaveCount(1)
            ->and($material->fresh()->stock_qty)->toBe('1500.50')
            ->and($material->stockMovements->first()->type)->toBe(StockMovementType::Masuk)
            ->and($material->stockMovements->first()->material->is($material))->toBeTrue();
    });
});

describe('WorkArea dan User', function () {
    it('WorkArea hasMany bookings dan slots', function () {
        $area = WorkArea::factory()->create();
        $booking = Booking::factory()->create(['work_area_id' => $area->id]);
        BookingSlot::create(['booking_id' => $booking->id, 'work_area_id' => $area->id, 'slot_start' => '2026-12-02 09:00:00']);

        expect($area->bookings)->toHaveCount(1)
            ->and($area->slots)->toHaveCount(1)
            ->and($area->slots->first()->workArea->is($area))->toBeTrue()
            ->and($area->slots->first()->booking->is($booking))->toBeTrue();
    });

    it('User: role di-cast ke enum Role, password tersimpan sebagai bcrypt', function () {
        $user = User::create([
            'name' => 'Uji',
            'email' => 'uji@autowrap.test',
            'password' => 'rahasia-uji',
            'role' => Role::Teknisi,
        ])->fresh();

        expect($user->role)->toBe(Role::Teknisi)
            ->and($user->is_active)->toBeTrue()
            ->and($user->password)->toStartWith('$2y$')
            ->and(Hash::check('rahasia-uji', $user->password))->toBeTrue()
            ->and($user->toArray())->not->toHaveKey('password');
    });

    it('User hasMany assignedBookings dan createdBookings', function () {
        $technician = User::factory()->teknisi()->create();
        $cashier = User::factory()->kasir()->create();

        Booking::factory()->count(2)->create(['technician_id' => $technician->id, 'created_by' => $cashier->id]);

        expect($technician->assignedBookings)->toHaveCount(2)
            ->and($cashier->createdBookings)->toHaveCount(2)
            ->and($cashier->assignedBookings)->toHaveCount(0);
    });
});

describe('Log tahap dan foto', function () {
    it('BookingStageLog: relasi, cast enum, changed_at otomatis terisi', function () {
        $booking = Booking::factory()->create();
        $user = User::factory()->kasir()->create();

        $log = BookingStageLog::create([
            'booking_id' => $booking->id,
            'from_stage' => Stage::Menunggu,
            'to_stage' => Stage::Dikerjakan,
            'changed_by' => $user->id,
            'reason' => null,
        ])->fresh();

        expect($log->from_stage)->toBe(Stage::Menunggu)
            ->and($log->to_stage)->toBe(Stage::Dikerjakan)
            ->and($log->changed_at)->not->toBeNull()
            ->and($log->booking->is($booking))->toBeTrue()
            ->and($log->changedBy->is($user))->toBeTrue();
    });

    it('BookingStageLog boleh tanpa pelaku (pesanan online)', function () {
        $booking = Booking::factory()->create();

        $log = BookingStageLog::create(['booking_id' => $booking->id, 'to_stage' => Stage::Menunggu])->fresh();

        expect($log->from_stage)->toBeNull()
            ->and($log->changedBy)->toBeNull();
    });

    it('BookingPhoto: relasi dan cast enum', function () {
        $booking = Booking::factory()->create();
        $user = User::factory()->teknisi()->create();

        $photo = BookingPhoto::create(['booking_id' => $booking->id, 'type' => PhotoType::Sesudah, 'file_path' => 'photos/b.jpg', 'uploaded_by' => $user->id])->fresh();

        expect($photo->type)->toBe(PhotoType::Sesudah)
            ->and($photo->booking->is($booking))->toBeTrue()
            ->and($photo->uploader->is($user))->toBeTrue()
            ->and($photo->created_at)->not->toBeNull();
    });
});

describe('Nota, pembayaran, garansi, pengingat', function () {
    it('Invoice hasMany payments dan belongsTo booking dan issuer', function () {
        $booking = Booking::factory()->create();
        $cashier = User::factory()->kasir()->create();

        $invoice = Invoice::create([
            'booking_id' => $booking->id,
            'invoice_number' => 'INV-261201-0002',
            'total' => 350000,
            'issued_by' => $cashier->id,
            'issued_at' => now(),
            'public_token' => TokenGenerator::make32(),
        ]);

        Payment::create(['invoice_id' => $invoice->id, 'method' => PaymentMethod::Dp, 'amount' => 100000, 'status' => PaymentStatus::Berhasil, 'paid_at' => now(), 'recorded_by' => $cashier->id]);
        Payment::create(['invoice_id' => $invoice->id, 'method' => PaymentMethod::Qris, 'amount' => 250000, 'status' => PaymentStatus::Menunggu, 'gateway_ref' => 'ref-1']);

        $invoice->refresh();

        expect($invoice->payments)->toHaveCount(2)
            ->and($invoice->booking->is($booking))->toBeTrue()
            ->and($invoice->issuer->is($cashier))->toBeTrue()
            ->and($invoice->total)->toBe('350000.00')
            ->and($invoice->toArray())->not->toHaveKey('public_token')
            ->and($invoice->payments->first()->method)->toBe(PaymentMethod::Dp)
            ->and($invoice->payments->first()->status)->toBe(PaymentStatus::Berhasil)
            ->and($invoice->payments->first()->recorder->is($cashier))->toBeTrue()
            ->and($invoice->payments->last()->recorder)->toBeNull()
            ->and($invoice->payments->first()->invoice->is($invoice))->toBeTrue();
    });

    it('Warranty hasMany claims dengan status bawaan baru', function () {
        $booking = Booking::factory()->create();
        $warranty = Warranty::create(['booking_id' => $booking->id, 'start_date' => '2026-12-01', 'end_date' => '2027-12-01']);

        $claim = WarrantyClaim::create(['warranty_id' => $warranty->id, 'complaint' => 'Coating mengelupas di kap mesin'])->fresh();

        expect($warranty->claims)->toHaveCount(1)
            ->and($warranty->booking->is($booking))->toBeTrue()
            ->and($claim->status)->toBe(ClaimStatus::Baru)
            ->and($claim->warranty->is($warranty))->toBeTrue()
            ->and($warranty->end_date->format('Y-m-d'))->toBe('2027-12-01');
    });

    it('Reminder: relasi, cast, status bawaan menunggu', function () {
        $booking = Booking::factory()->create();
        $cashier = User::factory()->kasir()->create();

        $reminder = Reminder::create(['booking_id' => $booking->id, 'due_date' => '2027-03-01'])->fresh();

        expect($reminder->status)->toBe(ReminderStatus::Menunggu)
            ->and($reminder->due_date->format('Y-m-d'))->toBe('2027-03-01')
            ->and($reminder->sender)->toBeNull()
            ->and($reminder->booking->is($booking))->toBeTrue();

        $reminder->update(['status' => ReminderStatus::Terkirim, 'sent_at' => now(), 'sent_by' => $cashier->id]);

        expect($reminder->fresh()->sender->is($cashier))->toBeTrue();
    });

    it('MessageLog: relasi dan cast enum', function () {
        $booking = Booking::factory()->create();

        $log = MessageLog::create([
            'customer_id' => $booking->customer_id,
            'booking_id' => $booking->id,
            'type' => MessageType::Selesai,
            'channel' => MessageChannel::Tautan,
            'status' => 'siap',
        ])->fresh();

        expect($log->type)->toBe(MessageType::Selesai)
            ->and($log->channel)->toBe(MessageChannel::Tautan)
            ->and($log->customer->is($booking->customer))->toBeTrue()
            ->and($log->booking->is($booking))->toBeTrue();
    });
});

describe('Langganan (R4)', function () {
    it('SubscriptionPackage hasMany subscriptions; CustomerSubscription belongsTo customer dan package', function () {
        $customer = Customer::factory()->create();
        $package = SubscriptionPackage::create(['name' => 'Paket 4x Cuci', 'visit_quota' => 4, 'validity_days' => 90, 'price' => 300000]);

        $subscription = CustomerSubscription::create([
            'customer_id' => $customer->id,
            'package_id' => $package->id,
            'remaining_visits' => 4,
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-01',
        ]);

        expect($package->subscriptions)->toHaveCount(1)
            ->and($package->fresh()->price)->toBe('300000.00')
            ->and($subscription->customer->is($customer))->toBeTrue()
            ->and($subscription->package->is($package))->toBeTrue()
            ->and($subscription->fresh()->end_date->format('Y-m-d'))->toBe('2027-03-01');
    });
});
