<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingStageController;
use App\Http\Controllers\KasirBookingController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\QueueBoardController;
use App\Http\Controllers\SlotRailController;
use App\Http\Controllers\StaffHomeController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\TechnicianTaskController;
use App\Http\Controllers\WalkInController;
use Illuminate\Support\Facades\Route;

// Halaman publik pelanggan (FR-23, FR-01 s.d. FR-03, FR-08).
Route::get('/', [PublicController::class, 'home'])->name('beranda');
Route::get('/booking', [BookingController::class, 'create'])->name('booking.create');
Route::get('/booking/slots', [BookingController::class, 'slots'])->name('booking.slots');
Route::post('/booking', [BookingController::class, 'store'])->name('booking.store');
Route::get('/booking/{kode}/konfirmasi', [BookingController::class, 'confirmation'])->name('booking.konfirmasi');

// S4 Status pengerjaan: akses hanya dengan tracking_token (FR-08). Foto disajikan lewat token yang sama.
Route::get('/status/{trackingToken}', [StatusController::class, 'show'])->name('status.show');
Route::get('/status/{trackingToken}/data', [StatusController::class, 'data'])->name('status.data');
Route::get('/status/{trackingToken}/foto/{photo}', [StatusController::class, 'photo'])
    ->whereNumber('photo')
    ->name('status.foto');

// Login staf (FR-22.1). Pembatasan percobaan ada di AuthService.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Kasir: antrean hari ini (S6), walk-in (S10), detail pesanan (S11) dan aksi per pesanan (FR-04, FR-06).
Route::middleware('role:kasir')->group(function () {
    Route::get('/kasir/antrean', [QueueBoardController::class, 'index'])->name('kasir.antrean');
    Route::get('/kasir/antrean/data', [QueueBoardController::class, 'data'])->name('kasir.antrean.data');
    Route::post('/kasir/walk-in', [WalkInController::class, 'store'])->name('kasir.walkin.store');
    Route::get('/kasir/jam-kosong', [SlotRailController::class, 'show'])->name('kasir.jam-kosong');
    Route::get('/kasir/pesanan/{booking}', [KasirBookingController::class, 'show'])->name('kasir.pesanan.show');

    Route::patch('/bookings/{booking}/technician', [KasirBookingController::class, 'technician'])->name('bookings.technician');
    Route::patch('/bookings/{booking}/schedule', [KasirBookingController::class, 'schedule'])->name('bookings.schedule');
    Route::patch('/bookings/{booking}/area', [KasirBookingController::class, 'area'])->name('bookings.area');
    Route::patch('/bookings/{booking}/cancel', [KasirBookingController::class, 'cancel'])->name('bookings.cancel');
});

// Teknisi: tugas saya (S7, FR-07).
Route::middleware('role:teknisi')->group(function () {
    Route::get('/teknisi/tugas', [TechnicianTaskController::class, 'index'])->name('teknisi.tugas');
    Route::get('/teknisi/tugas/data', [TechnicianTaskController::class, 'data'])->name('teknisi.tugas.data');
});

// Tahap dan foto: Kasir dan Teknisi. Hak per pesanan (teknisi hanya tugasnya) ditegakkan di Service.
Route::middleware('role:kasir,teknisi')->group(function () {
    Route::patch('/bookings/{booking}/stage', [BookingStageController::class, 'update'])->name('bookings.stage');
    Route::post('/bookings/{booking}/photos', [PhotoController::class, 'store'])->name('bookings.photos.store');
    Route::delete('/photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy');
});

// Foto privat: hanya lewat rute ini (staf), atau rute status dengan token (pelanggan).
Route::get('/photos/{photo}', [PhotoController::class, 'show'])->middleware('role:kasir,teknisi,pemilik')->name('photos.show');

// Halaman awal Pemilik (FR-22.2). Isinya menyusul di sprint berikutnya.
Route::get('/pemilik/laporan', [StaffHomeController::class, 'pemilik'])->middleware('role:pemilik')->name('pemilik.laporan');

if (app()->environment('local')) {
    Route::view('/dev/komponen', 'dev.components');
}
