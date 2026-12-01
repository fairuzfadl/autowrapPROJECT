<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman awal per peran. Sementara berupa penanda; layar sebenarnya dibangun di sprint berikutnya.
 */
class StaffHomeController extends Controller
{
    public function kasir(Request $request): View
    {
        return $this->placeholder($request, 'Antrean hari ini', 'antrean');
    }

    public function teknisi(Request $request): View
    {
        return $this->placeholder($request, 'Tugas saya', 'tugas');
    }

    public function pemilik(Request $request): View
    {
        return $this->placeholder($request, 'Laporan', 'laporan');
    }

    private function placeholder(Request $request, string $screen, string $active): View
    {
        $user = $request->user();

        return view('staff.placeholder', [
            'screen' => $screen,
            'role' => $user->role->value,
            'active' => $active,
            'userName' => $user->name,
        ]);
    }
}
