<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman awal Pemilik. Masih penanda; Laporan (S8) dibangun di sprint berikutnya.
 * Antrean kasir dan Tugas saya teknisi sudah punya controller sendiri (QueueBoardController, TechnicianTaskController).
 */
class StaffHomeController extends Controller
{
    public function pemilik(Request $request): View
    {
        $user = $request->user();

        return view('staff.placeholder', [
            'screen' => 'Laporan',
            'role' => $user->role->value,
            'active' => 'laporan',
            'userName' => $user->name,
        ]);
    }
}
