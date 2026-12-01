<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
});

/**
 * Menonaktifkan akun lewat query, lalu melepas guard yang menyimpan pengguna di memori
 * (tes memakai satu aplikasi untuk banyak permintaan; di produksi tiap permintaan baru).
 */
function deactivateBetweenRequests(User $user): void
{
    User::query()->whereKey($user->id)->update(['is_active' => false]);
    auth()->forgetGuards();
}

it('mengarahkan tamu dari halaman staf ke /login', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/kasir/antrean', '/teknisi/tugas', '/pemilik/laporan']);

it('menolak teknisi di laporan Pemilik dengan 403 dan tombol kembali ke Tugas saya', function () {
    $this->actingAs(User::factory()->teknisi()->create())
        ->get('/pemilik/laporan')
        ->assertForbidden()
        ->assertSee('Halaman ini khusus Pemilik.')
        ->assertSee('href="/teknisi/tugas"', false)
        ->assertSee('Kembali ke Tugas saya');
});

it('menolak peran lain di halaman yang bukan miliknya', function (string $state, string $path, string $message) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get($path)
        ->assertForbidden()
        ->assertSee($message);
})->with([
    'kasir ke teknisi' => ['kasir', '/teknisi/tugas', 'Halaman ini khusus Teknisi.'],
    'kasir ke pemilik' => ['kasir', '/pemilik/laporan', 'Halaman ini khusus Pemilik.'],
    'pemilik ke kasir' => ['pemilik', '/kasir/antrean', 'Halaman ini khusus Kasir.'],
    'pemilik ke teknisi' => ['pemilik', '/teknisi/tugas', 'Halaman ini khusus Teknisi.'],
    'teknisi ke kasir' => ['teknisi', '/kasir/antrean', 'Halaman ini khusus Kasir.'],
]);

it('mengarahkan tombol 403 kasir ke antrean', function () {
    $this->actingAs(User::factory()->kasir()->create())
        ->get('/pemilik/laporan')
        ->assertForbidden()
        ->assertSee('Kembali ke Antrean')
        ->assertSee('href="/kasir/antrean"', false);
});

it('mengizinkan tiap peran membuka halaman awalnya', function (string $state, string $path) {
    $this->actingAs(User::factory()->{$state}()->create())->get($path)->assertOk();
})->with([
    ['kasir', '/kasir/antrean'],
    ['teknisi', '/teknisi/tugas'],
    ['pemilik', '/pemilik/laporan'],
]);

it('menyebut semua peran yang diizinkan pada rute berperan ganda', function () {
    Route::get('/uji/ganda', fn () => 'ok')->middleware(['web', 'role:kasir,pemilik']);

    $this->actingAs(User::factory()->kasir()->create())->get('/uji/ganda')->assertOk();
    $this->actingAs(User::factory()->pemilik()->create())->get('/uji/ganda')->assertOk();
    $this->actingAs(User::factory()->teknisi()->create())
        ->get('/uji/ganda')
        ->assertForbidden()
        ->assertSee('Halaman ini khusus Kasir dan Pemilik.');
});

it('mengeluarkan akun yang dinonaktifkan saat sedang masuk (TC-11)', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/kasir/antrean');
    $this->get('/kasir/antrean')->assertOk();

    deactivateBetweenRequests($user);

    $this->get('/kasir/antrean')->assertRedirect('/login');
    $this->assertGuest();

    $this->get('/login')
        ->assertOk()
        ->assertSee('Sesi Anda berakhir. Silakan masuk lagi.');
});

it('menghalangi akun yang sudah nonaktif masuk lagi', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    deactivateBetweenRequests($user);
    $this->get('/kasir/antrean');

    $this->from('/login')
        ->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['login' => 'Email atau kata sandi salah.']);
    $this->assertGuest();
});

it('menampilkan nama pengguna dan tombol keluar di halaman awal', function () {
    $this->actingAs(User::factory()->kasir()->create(['name' => 'Sari Uji']))
        ->get('/kasir/antrean')
        ->assertSee('Sari Uji')
        ->assertSee('action="/logout"', false)
        ->assertSee('Layar ini akan dibuat di sprint berikutnya.');
});
