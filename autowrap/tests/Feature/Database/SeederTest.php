<?php

use App\Enums\Role;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkArea;
use App\Support\BusinessSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('mengisi pengaturan usaha 08:00-21:00, slot 30 menit, maks 30 hari', function () {
    $settings = new BusinessSettings;
    $settings->forget();

    expect($settings->openTime())->toBe('08:00')
        ->and($settings->closeTime())->toBe('21:00')
        ->and($settings->slotMinutes())->toBe(30)
        ->and($settings->maxAdvanceDays())->toBe(30)
        ->and($settings->closedWeekdays())->toBe([])
        ->and($settings->businessName())->toBe('317 Autowrap')
        ->and(BusinessSetting::count())->toBe(8);
});

it('membuat 6 area kerja A1-A6 aktif', function () {
    expect(WorkArea::orderBy('id')->pluck('name')->all())->toBe(['A1', 'A2', 'A3', 'A4', 'A5', 'A6'])
        ->and(WorkArea::where('is_active', true)->count())->toBe(6);
});

it('membuat 4 akun staf demo dengan peran benar dan kata sandi bcrypt', function () {
    $expected = [
        'pemilik@autowrap.test' => Role::Pemilik,
        'kasir@autowrap.test' => Role::Kasir,
        'teknisi@autowrap.test' => Role::Teknisi,
        'teknisi2@autowrap.test' => Role::Teknisi,
    ];

    expect(User::count())->toBe(4);

    foreach ($expected as $email => $role) {
        $user = User::where('email', $email)->firstOrFail();

        expect($user->role)->toBe($role)
            ->and($user->is_active)->toBeTrue()
            ->and($user->password)->toStartWith('$2y$')
            ->and(Hash::check('password', $user->password))->toBeTrue();
    }
});

it('membuat 5 layanan dengan harga untuk 3 ukuran mobil', function () {
    expect(Service::count())->toBe(5)
        ->and(ServicePrice::count())->toBe(15);

    foreach (Service::all() as $service) {
        expect($service->prices)->toHaveCount(3)
            ->and($service->duration_minutes)->toBeGreaterThan(0);
    }

    $durations = Service::pluck('duration_minutes', 'name')->all();
    expect($durations)->toMatchArray([
        'Cuci + Wax' => 60,
        'Poles Body' => 180,
        'Coating Ceramic' => 360,
        'Interior Detailing' => 120,
        'Cuci Mesin' => 60,
    ]);
});

it('Coating Ceramic dan Poles Body punya garansi dan interval pengingat', function () {
    $coating = Service::where('name', 'Coating Ceramic')->firstOrFail();
    $poles = Service::where('name', 'Poles Body')->firstOrFail();

    expect($coating->warranty_days)->toBeGreaterThan(0)
        ->and($coating->reminder_interval_days)->toBeGreaterThan(0)
        ->and($poles->warranty_days)->toBeGreaterThan(0)
        ->and($poles->reminder_interval_days)->toBeGreaterThan(0);
});

it('membuat 4 bahan dan takaran per layanan', function () {
    expect(Material::orderBy('name')->pluck('name')->all())
        ->toBe(['Coating ceramic', 'Polish compound', 'Sabun shampoo', 'Wax'])
        ->and(DB::table('service_materials')->count())->toBe(8);

    $wax = Service::where('name', 'Cuci + Wax')->firstOrFail()
        ->materials()->where('materials.name', 'Wax')->firstOrFail();

    expect($wax->pivot->qty_per_service)->toBe('30.00');
});

it('tidak ada bahan di bawah stok minimum pada data awal', function () {
    expect(Material::whereColumn('stock_qty', '<', 'min_stock')->count())->toBe(0);
});

it('membuat pelanggan dan kendaraan demo', function () {
    expect(Customer::count())->toBe(3)
        ->and(Vehicle::count())->toBe(3)
        ->and(Customer::where('whatsapp', 'not like', '62%')->count())->toBe(0);
});

it('idempoten: menjalankan seeder dua kali tidak menggandakan baris', function () {
    $before = [
        User::count(), WorkArea::count(), Service::count(), ServicePrice::count(),
        Material::count(), DB::table('service_materials')->count(), Customer::count(),
        Vehicle::count(), BusinessSetting::count(),
    ];

    $this->seed(DatabaseSeeder::class);

    $after = [
        User::count(), WorkArea::count(), Service::count(), ServicePrice::count(),
        Material::count(), DB::table('service_materials')->count(), Customer::count(),
        Vehicle::count(), BusinessSetting::count(),
    ];

    expect($after)->toBe($before);
});

it('menjalankan ulang seeder tidak mereset saldo stok yang sudah berubah', function () {
    $wax = Material::where('name', 'Wax')->firstOrFail();
    $wax->update(['stock_qty' => 123]);

    $this->seed(DatabaseSeeder::class);

    expect($wax->fresh()->stock_qty)->toBe('123.00');
});
