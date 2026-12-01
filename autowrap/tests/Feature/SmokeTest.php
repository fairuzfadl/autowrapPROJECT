<?php

it('menjalankan aplikasi dengan zona waktu dan bahasa Indonesia', function () {
    expect(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and(config('app.locale'))->toBe('id')
        ->and(config('app.name'))->toBe('317 Autowrap')
        ->and(date_default_timezone_get())->toBe('Asia/Jakarta');
});

it('memakai MySQL basis data tes, bukan SQLite', function () {
    expect(config('database.default'))->toBe('mysql')
        ->and(config('database.connections.mysql.database'))->toBe('autowrap317_test');
});

it('menjawab pemeriksaan kesehatan /up', function () {
    $this->get('/up')->assertOk();
});
