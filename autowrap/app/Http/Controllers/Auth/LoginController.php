<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, AuthService $auth): RedirectResponse
    {
        $email = $request->validated('email');
        $password = $request->validated('password');
        $ip = (string) $request->ip();

        $seconds = $auth->secondsUntilRetry($email, $ip);

        if ($seconds > 0) {
            return $this->failed(__('auth.throttle', ['seconds' => $seconds]));
        }

        $user = $auth->attempt($email, $password, $ip);

        if ($user === null) {
            // Percobaan ini bisa jadi yang ke-5; pembatasan baru berlaku mulai percobaan berikutnya.
            return $this->failed(__('auth.failed'));
        }

        Auth::login($user);

        return redirect($user->role->homeRoute());
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function failed(string $message): RedirectResponse
    {
        return back()
            ->onlyInput('email')
            ->withErrors(['login' => $message]);
    }
}
