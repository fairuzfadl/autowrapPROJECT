<?php

/*
 * Bootstrap tes: muat autoload lalu TOLAK berjalan bila basis data bukan basis data tes.
 * RefreshDatabase menjalankan migrate:fresh, yang akan menghapus seluruh tabel; pengaman ini
 * mencegah hal itu menimpa basis data dev (autowrap317) bila phpunit.xml salah diubah.
 */

require __DIR__.'/../vendor/autoload.php';

$database = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE');

if (! is_string($database) || ! str_ends_with($database, '_test')) {
    fwrite(STDERR, sprintf(
        "Tes dibatalkan: DB_DATABASE = %s. Nama basis data tes harus berakhiran '_test' (lihat phpunit.xml).\n",
        is_string($database) ? "'{$database}'" : '(kosong)'
    ));
    exit(1);
}
