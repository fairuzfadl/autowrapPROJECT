<?php

use App\Enums\CarSize;
use App\Enums\PhotoType;
use App\Enums\Role;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkArea;
use Illuminate\Support\Facades\Storage;

it('menyertakan header keamanan dasar pada respons web (T-505, NFR-06)', function () {
    $this->get('/')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
});

it('meng-escape masukan berisi skrip XSS pada data pelanggan dan antrean (T-505, NFR-06)', function () {
    $kasir = User::factory()->create(['role' => Role::Kasir, 'is_active' => true]);
    $xssName = '<script>alert("xss")</script>';
    $customer = Customer::factory()->create(['name' => $xssName, 'whatsapp' => '6281234567891']);
    Vehicle::factory()->create(['customer_id' => $customer->id, 'plate_number' => 'D 9999 XX']);

    $response = $this->actingAs($kasir)->get(route('pelanggan.show', $customer));
    $response->assertOk()
        ->assertDontSee($xssName, false)
        ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
});

it('tahan terhadap masukan SQL injection pada pencarian pelanggan dan cek status (T-505, NFR-06)', function () {
    $kasir = User::factory()->create(['role' => Role::Kasir, 'is_active' => true]);
    Customer::factory()->create(['name' => 'Aman', 'whatsapp' => '6281299998888']);

    $this->actingAs($kasir)
        ->get(route('pelanggan.index', ['q' => "' OR 1=1 --"]))
        ->assertOk()
        ->assertDontSee('Aman');

    $this->post(route('status.cek'), [
        'kode' => "' OR '1'='1",
        'digit' => '1234',
    ])->assertRedirect();
});

it('mencegah IDOR antar teknisi pada tahap pengerjaan dan foto privat (T-505, TC-04, TC-05)', function () {
    Storage::fake('private_photos');
    $teknisiA = User::factory()->create(['role' => Role::Teknisi, 'is_active' => true]);
    $teknisiB = User::factory()->create(['role' => Role::Teknisi, 'is_active' => true]);

    $bookingA = Booking::factory()->create([
        'technician_id' => $teknisiA->id,
        'stage' => Stage::Menunggu,
        'start_at' => jakarta('2026-12-09 10:00'),
        'end_at' => jakarta('2026-12-09 11:00'),
    ]);

    Storage::disk('private_photos')->put('bookings/'.$bookingA->id.'/before.jpg', 'fake-jpg');
    $photo = BookingPhoto::query()->create([
        'booking_id' => $bookingA->id,
        'type' => PhotoType::Sebelum,
        'file_path' => 'bookings/'.$bookingA->id.'/before.jpg',
        'uploaded_by' => $teknisiA->id,
    ]);

    // Teknisi B tidak boleh memajukan tahap mobil milik Teknisi A
    $this->actingAs($teknisiB)
        ->patch(route('bookings.stage', $bookingA), ['action' => 'advance'])
        ->assertForbidden();

    // Teknisi B tidak boleh melihat atau menghapus foto mobil milik Teknisi A
    $this->actingAs($teknisiB)
        ->get(route('photos.show', $photo))
        ->assertForbidden();

    $this->actingAs($teknisiB)
        ->delete(route('photos.destroy', $photo))
        ->assertForbidden();

    // Tamu tidak boleh mengakses foto privat staf
    auth()->logout();
    $this->get(route('photos.show', $photo))
        ->assertRedirect('/login');
});

it('mencegah akses lintas peran pada seluruh area Pemilik dan Kasir (T-505, FR-22.2)', function () {
    $kasir = User::factory()->create(['role' => Role::Kasir, 'is_active' => true]);
    $teknisi = User::factory()->create(['role' => Role::Teknisi, 'is_active' => true]);
    $customer = Customer::factory()->create();

    // Kasir ditolak di halaman Pemilik dan anonimisasi
    $this->actingAs($kasir)->get(route('pemilik.laporan'))->assertForbidden();
    $this->actingAs($kasir)->get(route('pemilik.pengguna'))->assertForbidden();
    $this->actingAs($kasir)->get(route('pemilik.pengaturan'))->assertForbidden();
    $this->actingAs($kasir)->post(route('pelanggan.anonimkan', $customer))->assertForbidden();

    // Teknisi ditolak di halaman Kasir dan Pemilik
    $this->actingAs($teknisi)->get(route('kasir.antrean'))->assertForbidden();
    $this->actingAs($teknisi)->get(route('pelanggan.index'))->assertForbidden();
    $this->actingAs($teknisi)->get(route('kalender'))->assertForbidden();
    $this->actingAs($teknisi)->get(route('pemilik.laporan'))->assertForbidden();
});

it('membatasi percobaan cek status beranda hingga 5 kali per menit (T-505, T-311)', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('status.cek'), [
            'kode' => 'BK-261209-XXXX',
            'digit' => '0000',
        ])->assertRedirect();
    }

    $this->post(route('status.cek'), [
        'kode' => 'BK-261209-XXXX',
        'digit' => '0000',
    ])->assertTooManyRequests();
});

it('tidak mengandung keluaran Blade mentah tanpa escaping di seluruh view (T-505)', function () {
    $viewsDir = resource_path('views');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsDir));
    $rawMatches = [];

    foreach ($iterator as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
            $content = (string) file_get_contents($file->getPathname());
            if (str_contains($content, '{!!')) {
                $rawMatches[] = $file->getPathname();
            }
        }
    }

    expect($rawMatches)->toBe([]);
});
