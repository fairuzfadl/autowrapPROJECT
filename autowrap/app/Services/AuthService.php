<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Verifikasi login staf (SDD 3.6 dan 3.8): hash, akun aktif, dan pembatasan percobaan.
 * Controller memanggil Auth::login() setelah attempt() mengembalikan pengguna.
 */
class AuthService
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Hash bcrypt tetap, hanya agar akun yang tidak ada tetap memakan waktu verifikasi yang sama
     * dengan kata sandi salah (menutup celah menebak email dari waktu respons).
     */
    private const DUMMY_HASH = '$2y$12$x1lU2.F33yRVVV2m5t7TeOh3wSJYyy5JIbqLn3M7D6MaRoMEaS4MW';

    /**
     * Mengembalikan pengguna bila email dan kata sandi cocok dan akunnya aktif.
     * Null untuk semua kegagalan, termasuk akun nonaktif dan percobaan yang sedang dibatasi,
     * supaya pemanggil tidak bisa membedakan penyebabnya. Pakai secondsUntilRetry() lebih dulu
     * bila pesan "terlalu banyak percobaan" perlu ditampilkan.
     */
    public function attempt(string $email, string $password, string $ip): ?User
    {
        $key = $this->throttleKey($email, $ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return null;
        }

        $user = User::query()->where('email', $email)->where('is_active', true)->first();

        if ($user === null) {
            Hash::check($password, self::DUMMY_HASH);
        }

        if ($user === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            return null;
        }

        RateLimiter::clear($key);
        session()->regenerate();

        return $user;
    }

    /**
     * Sisa detik sampai percobaan berikutnya boleh dilakukan (0 bila tidak sedang dibatasi).
     */
    public function secondsUntilRetry(string $email, string $ip): int
    {
        $key = $this->throttleKey($email, $ip);

        return RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)
            ? max(1, RateLimiter::availableIn($key))
            : 0;
    }

    private function throttleKey(string $email, string $ip): string
    {
        return 'login:'.Str::lower(trim($email)).'|'.$ip;
    }
}
