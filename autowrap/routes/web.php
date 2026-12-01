<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\StaffHomeController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'public.placeholder')->name('beranda');

// Login staf (FR-22.1). Pembatasan percobaan ada di AuthService.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Halaman awal per peran (FR-22.2). Isinya menyusul di sprint berikutnya.
Route::get('/kasir/antrean', [StaffHomeController::class, 'kasir'])->middleware('role:kasir')->name('kasir.antrean');
Route::get('/teknisi/tugas', [StaffHomeController::class, 'teknisi'])->middleware('role:teknisi')->name('teknisi.tugas');
Route::get('/pemilik/laporan', [StaffHomeController::class, 'pemilik'])->middleware('role:pemilik')->name('pemilik.laporan');

if (app()->environment('local')) {
    Route::view('/dev/komponen', 'dev.components');
}
