<?php

namespace App\Http\Presenters;

use App\Enums\Role;
use App\Models\User;

/**
 * Bentuk akun staf untuk layar S18. Atribut `open_assignments`, `deactivation_block`, dan `role_change_block` dipasang
 * UserService::list(), yang menghitung aturan akun (akun sendiri, Pemilik aktif terakhir, Teknisi yang memegang pesanan).
 */
final class UserPresenter
{
    /**
     * @return array{
     *     id: int, name: string, email: string, role: string, role_label: string, active: bool, self: bool,
     *     assignments: int, deactivation_block: string|null, role_change_block: string|null
     * }
     */
    public static function row(User $user, User $actor): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'role_label' => $user->role->label(),
            'active' => $user->is_active,
            'self' => $user->id === $actor->id,
            'assignments' => (int) $user->getAttribute('open_assignments'),
            'deactivation_block' => $user->getAttribute('deactivation_block'),
            'role_change_block' => $user->getAttribute('role_change_block'),
        ];
    }

    /**
     * Pilihan peran untuk <select>.
     *
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        $options = [];

        foreach (Role::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
