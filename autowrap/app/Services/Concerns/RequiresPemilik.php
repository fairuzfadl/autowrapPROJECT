<?php

namespace App\Services\Concerns;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Pembantu bersama untuk Service yang hanya boleh dijalankan Pemilik (master data, stok masuk, laporan).
 * Pemeriksaan ini lapis kedua setelah middleware `role:pemilik` di rute: Service tetap menolak bila dipanggil
 * dari tempat lain (perintah, job, tes) dengan pelaku yang salah.
 */
trait RequiresPemilik
{
    /**
     * @throws AuthorizationException pelaku bukan Pemilik aktif (403, pesan Indonesia siap tampil)
     */
    protected function requirePemilik(User $actor, string $message): void
    {
        if ($actor->role !== Role::Pemilik || ! $actor->is_active) {
            throw new AuthorizationException($message);
        }
    }
}
