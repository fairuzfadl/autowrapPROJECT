<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Presenters\CalendarPresenter;
use App\Http\Presenters\CalendarState;
use App\Http\Presenters\LocalTime;
use App\Services\CalendarService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * S9 Kalender (FR-05.1, FR-05.2, UC-09): jadwal per area kerja untuk satu hari atau satu pekan. Kasir dan Pemilik (rute dan
 * CalendarService); Teknisi hanya melihat tugasnya sendiri di S7. Hanya membaca, jadi semuanya tautan dan formulir GET.
 * Blok pesanan menaut ke detail pesanan hanya untuk Kasir: halaman detail (S11) memang milik Kasir.
 */
class CalendarController extends Controller
{
    public function __construct(private readonly CalendarService $calendar) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $now = LocalTime::now();
        $state = CalendarState::fromRequest($request, $now);
        $problems = [];

        try {
            $view = $state->load($this->calendar, $user);
        } catch (ValidationException $e) {
            // Tanggal dari URL yang tidak sah (salah ketik atau URL buatan): tampilkan hari ini beserta alasannya.
            $problems = collect($e->errors())->flatten()->all();
            $state = $state->fallback($now);
            $view = $state->load($this->calendar, $user);
        }

        return view('staff.kalender', [
            'userName' => $user->name,
            'role' => $user->role->value,
            'view' => $view,
            'state' => $state,
            'today' => $now,
            'problems' => $problems,
            'data' => $state->isWeek()
                ? CalendarPresenter::week($view, $state)
                : CalendarPresenter::day($view, $state, $now, $user->role === Role::Kasir),
        ]);
    }
}
