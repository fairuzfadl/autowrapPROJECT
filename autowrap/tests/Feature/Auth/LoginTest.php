<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->withoutVite();
});

it('menampilkan formulir masuk staf', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Masuk staf')
        ->assertSee('autocomplete="username"', false)
        ->assertSee('autocomplete="current-password"', false)
        ->assertSee('Lupa kata sandi? Minta Pemilik mengatur ulang.')
        ->assertDontSee('Daftar');
});

it('mengarahkan tiap peran ke halaman awalnya setelah masuk', function (string $state, string $home) {
    $user = User::factory()->{$state}()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect($home);

    $this->assertAuthenticatedAs($user);
    $this->get($home)->assertOk();
})->with([
    'kasir' => ['kasir', '/kasir/antrean'],
    'teknisi' => ['teknisi', '/teknisi/tugas'],
    'pemilik' => ['pemilik', '/pemilik/laporan'],
]);

it('memakai pesan galat yang sama untuk kata sandi salah, email asing, dan akun nonaktif', function (string $email, string $password) {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);
    User::factory()->kasir()->inactive()->create(['email' => 'lama@autowrap.test']);

    $this->from('/login')
        ->post('/login', ['email' => $email, 'password' => $password])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => 'Email atau kata sandi salah.']);

    $this->assertGuest();
})->with([
    'kata sandi salah' => ['kasir@autowrap.test', 'salah'],
    'email tidak terdaftar' => ['hantu@autowrap.test', 'password'],
    'akun nonaktif' => ['lama@autowrap.test', 'password'],
]);

it('menampilkan alert galat, mempertahankan email, dan tidak mengisi ulang kata sandi', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    $this->from('/login')->post('/login', ['email' => 'kasir@autowrap.test', 'password' => 'salah']);

    $this->get('/login')
        ->assertOk()
        ->assertSee('Email atau kata sandi salah.')
        ->assertSee('role="alert"', false)
        ->assertSee('value="kasir@autowrap.test"', false)
        ->assertSee('aria-describedby="galat-login"', false)
        ->assertDontSee('value="salah"', false);
});

it('menolak isian kosong atau email tidak benar dengan pesan Indonesia', function () {
    $this->from('/login')
        ->post('/login', ['email' => '', 'password' => ''])
        ->assertSessionHasErrors([
            'email' => 'Isi email.',
            'password' => 'Isi kata sandi.',
        ]);

    $this->from('/login')
        ->post('/login', ['email' => 'bukan-email', 'password' => 'x'])
        ->assertSessionHasErrors(['email' => 'Isi email dengan alamat yang benar, contoh nama@contoh.com.']);
});

it('membatasi setelah 5 kegagalan dengan pesan tersendiri', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    foreach (range(1, 5) as $i) {
        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'salah'])
            ->assertSessionHasErrors(['login' => 'Email atau kata sandi salah.']);
    }

    // Percobaan ke-6 memakai kata sandi benar, tetap ditolak.
    $this->from('/login')
        ->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/login');

    expect(session('errors')->first('login'))->toMatch('/^Terlalu banyak percobaan\. Coba lagi dalam \d+ detik\.$/');
    $this->assertGuest();
});

it('bisa masuk lagi setelah masa pembatasan lewat', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
    }

    $this->travel(61)->seconds();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/kasir/antrean');
    $this->assertAuthenticatedAs($user);
});

it('tidak menyisakan hitungan percobaan setelah login berhasil', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    expect(RateLimiter::attempts('login:kasir@autowrap.test|127.0.0.1'))->toBe(0);
});

it('mengarahkan pengguna yang sudah masuk dari /login ke halaman awalnya', function (string $state, string $home) {
    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->get('/login')->assertRedirect($home);
})->with([
    'kasir' => ['kasir', '/kasir/antrean'],
    'teknisi' => ['teknisi', '/teknisi/tugas'],
    'pemilik' => ['pemilik', '/pemilik/laporan'],
]);

it('tidak menyediakan halaman daftar', function () {
    $this->get('/register')->assertNotFound();
});

it('menyediakan beranda sementara dengan tautan Masuk staf', function () {
    $this->get('/')->assertOk()->assertSee('Masuk staf')->assertSee('href="/login"', false);
});
