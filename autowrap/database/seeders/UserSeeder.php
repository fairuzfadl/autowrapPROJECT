<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Akun staf demo. HANYA untuk pengembangan lokal: kata sandi `password`.
     * Nama-nama di bawah fiktif. Jangan pakai akun ini di server produksi.
     */
    public function run(): void
    {
        $accounts = [
            ['pemilik@autowrap.test', 'Hendra Wijaya (demo)', Role::Pemilik],
            ['kasir@autowrap.test', 'Siti Rahmawati (demo)', Role::Kasir],
            ['teknisi@autowrap.test', 'Agus Prasetyo (demo)', Role::Teknisi],
            ['teknisi2@autowrap.test', 'Dedi Kurniawan (demo)', Role::Teknisi],
        ];

        foreach ($accounts as [$email, $name, $role]) {
            // Atribut `password` memakai cast `hashed`, jadi cukup teks biasa (disimpan sebagai bcrypt).
            User::query()->updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => 'password', 'role' => $role, 'is_active' => true],
            );
        }
    }
}
