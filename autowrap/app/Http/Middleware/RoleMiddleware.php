<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware('role:kasir,pemilik') (SDD 3.8).
 * Tamu diarahkan ke /login. Akun yang dinonaktifkan saat sedang masuk dikeluarkan pada
 * permintaan berikutnya (TC-11). Peran yang tidak cocok mendapat 403.
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest('/login');
        }

        if (! $user->is_active) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('status', __('auth.session_ended'));
        }

        if (! in_array($user->role->value, $roles, true)) {
            abort(403, __('auth.role_only', ['roles' => $this->roleLabels($roles)]));
        }

        return $next($request);
    }

    /**
     * @param  list<string>  $roles
     */
    private function roleLabels(array $roles): string
    {
        $labels = array_values(array_filter(array_map(
            fn (string $role) => Role::tryFrom($role)?->label(),
            $roles,
        )));

        if (count($labels) <= 2) {
            return implode(' dan ', $labels);
        }

        $last = array_pop($labels);

        return implode(', ', $labels).', dan '.$last;
    }
}
