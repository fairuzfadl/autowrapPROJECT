<?php

use Illuminate\Support\Facades\Route;

/*
 * Laravel mendaftarkan rute bawaan GET|PUT /storage/{path} (storage.local) untuk disk "local" bila `serve` aktif.
 * Disk itu menyimpan foto pengerjaan dan nota, yang hanya boleh disajikan lewat rute terotorisasi
 * (PhotoService::streamResponse), jadi rute bawaan dimatikan di config/filesystems.php.
 */

it('disk local tidak menyajikan berkas lewat rute bawaan', function () {
    expect(config('filesystems.disks.local.serve'))->toBeFalse();
});

it('tidak ada rute /storage/{path} yang terdaftar', function () {
    $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => $route->uri())->all();

    expect(Route::has('storage.local'))->toBeFalse()
        ->and(collect($uris)->contains(fn (string $uri) => str_starts_with($uri, 'storage/')))->toBeFalse();
});

it('permintaan ke /storage/... tidak pernah menyajikan berkas (404)', function () {
    $this->get('/storage/foto/rahasia.jpg')->assertNotFound();
    $this->put('/storage/foto/rahasia.jpg')->assertNotFound();
});
