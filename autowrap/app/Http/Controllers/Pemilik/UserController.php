<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Concerns\ReadsFormText;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Controllers\Controller;
use App\Http\Presenters\UserPresenter;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S18 Pengguna (FR-22.3, UC-17): daftar akun staf, akun baru, ubah nama dan email, ubah peran, nonaktifkan atau aktifkan,
 * dan atur ulang kata sandi. Aturan akun (akun sendiri, Pemilik aktif terakhir, Teknisi yang memegang pesanan) dijaga
 * UserService; halaman hanya menampilkan alasannya di samping tombol yang dinonaktifkan. Hanya Pemilik.
 */
class UserController extends Controller
{
    use ReadsFormText;
    use RespondsToDomainFailures;

    public function __construct(private readonly UserService $users) {}

    public function index(Request $request): View
    {
        $actor = $request->user();

        return view('pemilik.pengguna.index', [
            'userName' => $actor->name,
            'rows' => $this->users->list($actor)->map(fn (User $user): array => UserPresenter::row($user, $actor))->all(),
            'roles' => UserPresenter::roleOptions(),
        ]);
    }

    public function show(Request $request, User $user): View
    {
        $actor = $request->user();

        return view('pemilik.pengguna.show', [
            'userName' => $actor->name,
            'account' => UserPresenter::row($this->users->list($actor)->firstWhere('id', $user->id) ?? $user, $actor),
            'roles' => UserPresenter::roleOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.pengguna'), function () use ($request): RedirectResponse {
            $user = $this->users->create($this->formText($request, ['name', 'email', 'role', 'password']), $request->user());

            return redirect()->route('pemilik.pengguna')
                ->with('ok', 'Akun '.$user->name.' ('.$user->role->label().') dibuat. Sampaikan email dan kata sandi awalnya kepada yang bersangkutan.');
        });
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        return $this->guarded($this->showUrl($user, 'data-akun'), function () use ($request, $user): RedirectResponse {
            $updated = $this->users->update($user, $this->formText($request, ['name', 'email']), $request->user());

            return redirect($this->showUrl($updated))->with('ok', 'Data akun '.$updated->name.' diperbarui.');
        });
    }

    public function role(Request $request, User $user): RedirectResponse
    {
        return $this->guarded($this->showUrl($user, 'peran'), function () use ($request, $user): RedirectResponse {
            $updated = $this->users->changeRole($user, $this->singleText($request->input('role')), $request->user());

            return redirect($this->showUrl($updated))->with('ok', 'Peran '.$updated->name.' sekarang '.$updated->role->label().'.');
        });
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        return $this->guarded($this->showUrl($user, 'status'), function () use ($request, $user): RedirectResponse {
            $updated = $this->users->deactivate($user, $request->user());

            return redirect($this->showUrl($updated))
                ->with('ok', 'Akun '.$updated->name.' dinonaktifkan. '.$updated->name.' tidak bisa masuk lagi sampai diaktifkan.');
        });
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        $updated = $this->users->activate($user, $request->user());

        return redirect($this->showUrl($updated))->with('ok', 'Akun '.$updated->name.' aktif lagi dan bisa masuk.');
    }

    public function password(Request $request, User $user): RedirectResponse
    {
        return $this->guarded($this->showUrl($user, 'kata-sandi'), function () use ($request, $user): RedirectResponse {
            $updated = $this->users->resetPassword($user, $this->singleText($request->input('password')), $request->user());

            return redirect($this->showUrl($updated))->with('ok', $updated->id === $request->user()->id
                ? 'Kata sandi Anda diganti.'
                : 'Kata sandi '.$updated->name.' diatur ulang. Sesinya diakhiri, jadi '.$updated->name.' masuk lagi dengan kata sandi baru.');
        });
    }

    private function showUrl(User $user, ?string $fragment = null): string
    {
        return route('pemilik.pengguna.show', $user).($fragment === null ? '' : '#'.$fragment);
    }
}
