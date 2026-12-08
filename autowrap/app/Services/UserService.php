<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\MasterDataRuleViolation;
use App\Models\Booking;
use App\Models\User;
use App\Services\Concerns\AttachesComputedAttributes;
use App\Services\Concerns\RequiresPemilik;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pengelolaan akun staf untuk layar S18 Pengguna (FR-22.3, UC-17): buat akun, ubah nama/email, ubah peran,
 * nonaktifkan/aktifkan, dan atur ulang kata sandi. Hanya Pemilik. Kata sandi disimpan sebagai hash bcrypt
 * (cast `hashed` pada model User) dan tidak pernah dikembalikan atau dicatat di log.
 *
 * ATURAN yang dijaga (semua dicek di bawah kunci baris, jadi dua Pemilik yang bertindak bersamaan tidak lolos):
 *  - Pemilik tidak dapat menonaktifkan atau mengubah peran akunnya SENDIRI.
 *  - Selalu ada minimal SATU Pemilik aktif: Pemilik aktif terakhir tidak dapat dinonaktifkan atau diturunkan perannya.
 *  - Teknisi yang masih memegang pesanan mendatang (Menunggu, Dikerjakan, QC) tidak dapat dinonaktifkan atau
 *    diganti perannya sebelum Kasir menugaskan ulang pesanannya (supaya tidak ada pesanan "yatim").
 *  - Menonaktifkan akun, atau mengatur ulang kata sandi akun lain, langsung mengakhiri sesi dan token "ingat saya"
 *    akun itu (RoleMiddleware juga mengeluarkan akun nonaktif pada permintaan berikutnya, TC-11).
 *
 * Tiap aturan juga tersedia sebagai pemeriksaan tanpa efek samping (deactivationBlock, roleChangeBlock) agar tombol
 * nonaktif di layar dapat menampilkan alasannya ("Tombol nonaktif selalu disertai alasan yang terlihat").
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - AuthorizationException   pelaku bukan Pemilik aktif (403)
 *  - ValidationException      isian tidak sah (kunci: name, email, role, password)
 *  - MasterDataRuleViolation  melanggar salah satu aturan di atas (409)
 */
class UserService
{
    use AttachesComputedAttributes, RequiresPemilik;

    public const NAME_MAX_LENGTH = 100;

    public const EMAIL_MAX_LENGTH = 255;

    public const PASSWORD_MIN_LENGTH = 8;

    /** Batas bcrypt: byte di atas 72 diabaikan, jadi ditolak agar tidak menipu pengguna. */
    public const PASSWORD_MAX_LENGTH = 72;

    private const DENIED = 'Hanya Pemilik yang dapat mengelola akun staf.';

    /**
     * Semua akun staf untuk tabel S18 (aktif dulu, lalu menurut nama). Tiap model membawa atribut hasil hitung:
     *  - open_assignments    jumlah pesanan mendatang yang ditugaskan kepadanya (int)
     *  - deactivation_block  alasan tombol "Nonaktifkan" tidak boleh (string) atau null bila boleh
     *  - role_change_block   alasan peran tidak boleh diubah (string) atau null
     * Tiga kueri tetap untuk berapa pun jumlah akun.
     *
     * @return Collection<int, User>
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     */
    public function list(User $actor): Collection
    {
        $this->requirePemilik($actor, self::DENIED);

        $users = User::query()->orderByDesc('is_active')->orderBy('name')->orderBy('id')->get();

        $open = Booking::query()
            ->upcomingOpen()
            ->whereNotNull('technician_id')
            ->selectRaw('technician_id, count(*) as total')
            ->groupBy('technician_id')
            ->pluck('total', 'technician_id');

        $activePemilik = $users->filter(fn (User $user): bool => $user->role === Role::Pemilik && $user->is_active)->count();

        foreach ($users as $user) {
            $assignments = (int) ($open[$user->id] ?? 0);

            $this->attachComputed($user, 'open_assignments', $assignments, 'integer');
            $this->attachComputed($user, 'deactivation_block', $this->deactivationReason($user, $actor, $activePemilik, $assignments));
            $this->attachComputed($user, 'role_change_block', $this->roleChangeReason($user, $actor, $activePemilik, $assignments));
        }

        return $users;
    }

    /**
     * Buat akun staf aktif. $data: `name`, `email`, `role` (Role atau 'pemilik'|'kasir'|'teknisi'), `password`
     * (kata sandi awal, 8..72 karakter). Email dirapikan (huruf kecil) dan harus unik.
     *
     * @param  array{name?: mixed, email?: mixed, role?: mixed, password?: mixed}  $data
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah; semua galat dikumpulkan sekaligus
     */
    public function create(array $data, User $actor): User
    {
        $this->requirePemilik($actor, self::DENIED);

        $errors = [];
        $name = $this->validName($data['name'] ?? null, $errors);
        $email = $this->validEmail($data['email'] ?? null, null, $errors);
        $role = $this->validRole($data['role'] ?? null, $errors);
        $password = $this->validPassword($data['password'] ?? null, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'password' => $password,
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah dipakai akun lain.']);
        }

        Log::info('user.created', ['user_id' => $user->id, 'role' => $role->value, 'by' => $actor->id]);

        return $user;
    }

    /**
     * Ubah nama dan/atau email (hanya kunci yang dikirim). Peran dan kata sandi punya metode sendiri.
     *
     * @param  array{name?: mixed, email?: mixed}  $data
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException isian tidak sah
     */
    public function update(User $user, array $data, User $actor): User
    {
        $this->requirePemilik($actor, self::DENIED);

        $errors = [];
        $changes = [];

        if (array_key_exists('name', $data)) {
            $changes['name'] = $this->validName($data['name'], $errors);
        }

        if (array_key_exists('email', $data)) {
            $changes['email'] = $this->validEmail($data['email'], $user, $errors);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        try {
            $user->forceFill($changes)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email sudah dipakai akun lain.']);
        }

        return $user->refresh();
    }

    /**
     * Ubah peran akun. Tidak boleh untuk akun sendiri, untuk Pemilik aktif terakhir, atau untuk Teknisi yang masih
     * memegang pesanan mendatang. Peran yang sama tidak melakukan apa pun.
     *
     * @param  Role|string  $role  peran baru
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException peran bukan pemilik/kasir/teknisi (kunci: role)
     * @throws MasterDataRuleViolation melanggar aturan di atas
     */
    public function changeRole(User $user, Role|string $role, User $actor): User
    {
        $this->requirePemilik($actor, self::DENIED);

        $errors = [];
        $newRole = $this->validRole($role, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($user, $newRole, $actor): User {
            $target = $this->lockForRoleChecks($user);

            if ($target->role === $newRole) {
                return $target;
            }

            $reason = $this->roleChangeReason(
                $target,
                $actor,
                $this->countActivePemilik(),
                $this->openAssignments($target),
            );

            if ($reason !== null) {
                throw new MasterDataRuleViolation($reason);
            }

            $target->forceFill(['role' => $newRole])->save();

            Log::info('user.role_changed', ['user_id' => $target->id, 'role' => $newRole->value, 'by' => $actor->id]);

            return $target;
        });
    }

    /**
     * Nonaktifkan akun: tidak dapat masuk lagi sampai diaktifkan, sesi yang sedang berjalan diakhiri. Idempoten.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws MasterDataRuleViolation akun sendiri, Pemilik aktif terakhir, atau Teknisi yang masih memegang pesanan
     */
    public function deactivate(User $user, User $actor): User
    {
        $this->requirePemilik($actor, self::DENIED);

        return DB::transaction(function () use ($user, $actor): User {
            $target = $this->lockForRoleChecks($user);

            if (! $target->is_active) {
                return $target;
            }

            $reason = $this->deactivationReason(
                $target,
                $actor,
                $this->countActivePemilik(),
                $this->openAssignments($target),
            );

            if ($reason !== null) {
                throw new MasterDataRuleViolation($reason);
            }

            $target->forceFill(['is_active' => false])->save();
            $this->revokeAccess($target);

            Log::info('user.deactivated', ['user_id' => $target->id, 'by' => $actor->id]);

            return $target;
        });
    }

    /**
     * Aktifkan kembali akun yang dinonaktifkan. Idempoten.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     */
    public function activate(User $user, User $actor): User
    {
        $this->requirePemilik($actor, self::DENIED);

        if (! $user->is_active) {
            $user->forceFill(['is_active' => true])->save();

            Log::info('user.activated', ['user_id' => $user->id, 'by' => $actor->id]);
        }

        return $user->refresh();
    }

    /**
     * Atur ulang kata sandi (Pemilik mengetik kata sandi baru dan menyampaikannya kepada staf). Sesi dan token
     * "ingat saya" akun lain langsung dicabut sehingga kata sandi lama tidak berguna lagi.
     *
     * @throws AuthorizationException pelaku bukan Pemilik
     * @throws ValidationException kata sandi bukan 8..72 karakter (kunci: password)
     */
    public function resetPassword(User $user, string $newPassword, User $actor): User
    {
        $this->requirePemilik($actor, self::DENIED);

        $errors = [];
        $password = $this->validPassword($newPassword, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $user->forceFill(['password' => $password])->save();

        if ($user->id !== $actor->id) {
            $this->revokeAccess($user);
        }

        Log::info('user.password_reset', ['user_id' => $user->id, 'by' => $actor->id]);

        return $user->refresh();
    }

    /**
     * Alasan akun TIDAK boleh dinonaktifkan oleh $actor (untuk tombol nonaktif yang disertai alasan), atau null
     * bila boleh. Pemeriksaan murni: tidak mengubah data.
     */
    public function deactivationBlock(User $user, User $actor): ?string
    {
        return $this->deactivationReason($user, $actor, $this->countActivePemilik(), $this->openAssignments($user));
    }

    /**
     * Alasan peran akun TIDAK boleh diubah oleh $actor, atau null bila boleh.
     */
    public function roleChangeBlock(User $user, User $actor): ?string
    {
        return $this->roleChangeReason($user, $actor, $this->countActivePemilik(), $this->openAssignments($user));
    }

    private function deactivationReason(User $user, User $actor, int $activePemilik, int $assignments): ?string
    {
        if (! $user->is_active) {
            return null;
        }

        if ($user->id === $actor->id) {
            return 'Anda tidak dapat menonaktifkan akun Anda sendiri.';
        }

        if ($user->role === Role::Pemilik && $activePemilik <= 1) {
            return 'Akun ini adalah satu-satunya Pemilik aktif. Buat atau aktifkan Pemilik lain lebih dulu.';
        }

        return $this->assignmentReason($user, $assignments);
    }

    private function roleChangeReason(User $user, User $actor, int $activePemilik, int $assignments): ?string
    {
        if ($user->id === $actor->id) {
            return 'Anda tidak dapat mengubah peran akun Anda sendiri.';
        }

        if ($user->role === Role::Pemilik && $user->is_active && $activePemilik <= 1) {
            return 'Akun ini adalah satu-satunya Pemilik aktif, jadi perannya tidak dapat diubah. Buat atau aktifkan Pemilik lain lebih dulu.';
        }

        return $this->assignmentReason($user, $assignments);
    }

    private function assignmentReason(User $user, int $assignments): ?string
    {
        if ($user->role === Role::Teknisi && $assignments > 0) {
            return $user->name.' masih memegang '.$assignments.' pesanan yang belum selesai. '
                .'Minta Kasir menugaskan ulang pesanan itu lebih dulu.';
        }

        return null;
    }

    private function countActivePemilik(): int
    {
        return User::query()->where('role', Role::Pemilik->value)->where('is_active', true)->count();
    }

    private function openAssignments(User $user): int
    {
        if ($user->role !== Role::Teknisi) {
            return 0;
        }

        return Booking::query()->upcomingOpen()->where('technician_id', $user->id)->count();
    }

    /**
     * Kunci baris akun sasaran bersama seluruh Pemilik aktif (urut id) lalu segarkan akun sasaran dari basis data,
     * sehingga aturan "Pemilik aktif terakhir" diperiksa terhadap kondisi terkini dan diserialkan antar-Pemilik.
     *
     * @throws MasterDataRuleViolation akun sudah tidak ada
     */
    private function lockForRoleChecks(User $user): User
    {
        $locked = User::query()
            ->where(fn ($query) => $query
                ->whereKey($user->getKey())
                ->orWhere(fn ($pemilik) => $pemilik->where('role', Role::Pemilik->value)->where('is_active', true)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $target = $locked->firstWhere('id', $user->getKey());

        if ($target === null) {
            throw new MasterDataRuleViolation('Akun tidak ditemukan atau sudah dihapus.');
        }

        // Segarkan instans milik pemanggil (seperti lockBooking pada pesanan): tidak ada salinan basi.
        $user->setRawAttributes($target->getAttributes(), true);

        return $user;
    }

    /**
     * Akhiri sesi aktif dan token "ingat saya" milik akun (driver sesi `database`; driver lain berakhir sendiri
     * lewat pemeriksaan is_active di RoleMiddleware pada permintaan berikutnya).
     */
    private function revokeAccess(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validName(mixed $value, array &$errors): string
    {
        $name = $this->text($value);

        if ($name === '') {
            $errors['name'] = 'Nama wajib diisi.';
        } elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            $errors['name'] = 'Nama maksimal '.self::NAME_MAX_LENGTH.' karakter.';
        }

        return $name;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validEmail(mixed $value, ?User $except, array &$errors): string
    {
        $email = mb_strtolower($this->text($value));

        if ($email === '') {
            $errors['email'] = 'Email wajib diisi.';
        } elseif (mb_strlen($email) > self::EMAIL_MAX_LENGTH || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Format email tidak valid.';
        } elseif (User::query()->where('email', $email)->when($except !== null, fn ($q) => $q->whereKeyNot($except->getKey()))->exists()) {
            $errors['email'] = 'Email sudah dipakai akun lain.';
        }

        return $email;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validRole(mixed $value, array &$errors): Role
    {
        $role = $value instanceof Role ? $value : (is_string($value) ? Role::tryFrom($value) : null);

        if ($role === null) {
            $errors['role'] = 'Pilih peran: Pemilik, Kasir, atau Teknisi.';

            return Role::Kasir;
        }

        return $role;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validPassword(mixed $value, array &$errors): string
    {
        $password = is_string($value) ? $value : '';

        if ($password === '') {
            $errors['password'] = 'Kata sandi wajib diisi.';
        } elseif (mb_strlen($password) < self::PASSWORD_MIN_LENGTH) {
            $errors['password'] = 'Kata sandi minimal '.self::PASSWORD_MIN_LENGTH.' karakter.';
        } elseif (strlen($password) > self::PASSWORD_MAX_LENGTH) {
            $errors['password'] = 'Kata sandi maksimal '.self::PASSWORD_MAX_LENGTH.' karakter.';
        }

        return $password;
    }

    private function text(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        return preg_replace('/^\s+|\s+$/u', '', (string) $value) ?? trim((string) $value);
    }
}
