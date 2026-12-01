<?php

use App\Models\User;
use App\Services\AuthService;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->service = app(AuthService::class);
});

it('mengembalikan pengguna aktif bila email dan kata sandi benar', function () {
    $user = User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    $result = $this->service->attempt('kasir@autowrap.test', 'password', '10.0.0.1');

    expect($result?->is($user))->toBeTrue();
});

it('mengganti ID sesi saat berhasil', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);
    session()->start();
    $before = session()->getId();

    $this->service->attempt('kasir@autowrap.test', 'password', '10.0.0.1');

    expect(session()->getId())->not->toBe($before);
});

it('mengembalikan null untuk kata sandi salah', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    expect($this->service->attempt('kasir@autowrap.test', 'salah', '10.0.0.1'))->toBeNull();
});

it('mengembalikan null untuk email yang tidak terdaftar', function () {
    expect($this->service->attempt('hantu@autowrap.test', 'password', '10.0.0.1'))->toBeNull();
});

it('menolak akun nonaktif walau kata sandinya benar', function () {
    User::factory()->kasir()->inactive()->create(['email' => 'lama@autowrap.test']);

    expect($this->service->attempt('lama@autowrap.test', 'password', '10.0.0.1'))->toBeNull();
});

it('membatasi setelah 5 kegagalan dan menolak walau kata sandi benar', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    foreach (range(1, 5) as $i) {
        expect($this->service->attempt('kasir@autowrap.test', 'salah', '10.0.0.1'))->toBeNull();
    }

    expect($this->service->secondsUntilRetry('kasir@autowrap.test', '10.0.0.1'))->toBeGreaterThan(0)
        ->and($this->service->attempt('kasir@autowrap.test', 'password', '10.0.0.1'))->toBeNull();
});

it('belum membatasi pada 4 kegagalan', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    foreach (range(1, 4) as $i) {
        $this->service->attempt('kasir@autowrap.test', 'salah', '10.0.0.1');
    }

    expect($this->service->secondsUntilRetry('kasir@autowrap.test', '10.0.0.1'))->toBe(0)
        ->and($this->service->attempt('kasir@autowrap.test', 'password', '10.0.0.1'))->not->toBeNull();
});

it('menghitung per pasangan email dan IP, tanpa membedakan huruf besar kecil', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    foreach (range(1, 5) as $i) {
        $this->service->attempt('Kasir@Autowrap.test', 'salah', '10.0.0.1');
    }

    expect($this->service->secondsUntilRetry('kasir@autowrap.test', '10.0.0.1'))->toBeGreaterThan(0)
        ->and($this->service->secondsUntilRetry('kasir@autowrap.test', '10.0.0.2'))->toBe(0)
        ->and($this->service->secondsUntilRetry('lain@autowrap.test', '10.0.0.1'))->toBe(0);
});

it('menghapus hitungan percobaan setelah berhasil', function () {
    User::factory()->kasir()->create(['email' => 'kasir@autowrap.test']);

    foreach (range(1, 4) as $i) {
        $this->service->attempt('kasir@autowrap.test', 'salah', '10.0.0.1');
    }
    $this->service->attempt('kasir@autowrap.test', 'password', '10.0.0.1');

    expect(RateLimiter::attempts('login:kasir@autowrap.test|10.0.0.1'))->toBe(0);
});
