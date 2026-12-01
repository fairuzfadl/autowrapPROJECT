<?php

use App\Models\User;

beforeEach(function () {
    $this->withoutVite();
});

it('mengakhiri sesi dan mengarahkan ke /login saat keluar', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $sessionId = session()->getId();
    $token = csrf_token();

    $this->post('/logout')->assertRedirect('/login');

    $this->assertGuest();
    expect(session()->getId())->not->toBe($sessionId)
        ->and(csrf_token())->not->toBe($token);
    $this->get('/kasir/antrean')->assertRedirect('/login');
});

it('mengarahkan tamu yang menekan keluar ke /login', function () {
    $this->post('/logout')->assertRedirect('/login');
});

it('menolak POST /login tanpa token CSRF dengan 419', function () {
    // Di lingkungan testing middleware CSRF dilewati; pura-pura bukan testing agar benar-benar diuji.
    app()->instance('env', 'production');

    $this->post('/login', ['email' => 'kasir@autowrap.test', 'password' => 'password'])
        ->assertStatus(419);
    $this->assertGuest();
});

it('menyisipkan token CSRF di formulir masuk', function () {
    $this->get('/login')->assertSee('name="_token"', false);
});

it('tidak melayani /dev/komponen di luar lingkungan lokal', function () {
    expect(app()->environment('local'))->toBeFalse();

    $this->get('/dev/komponen')->assertNotFound();
});
