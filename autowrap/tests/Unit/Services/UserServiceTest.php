<?php

use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\MasterDataRuleViolation;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| T-406 / S18: UserService (akun staf, peran, nonaktif, kata sandi)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    $this->users = app(UserService::class);
    $this->pemilik = Scenario::pemilik();
});

/**
 * @return list<string> kunci galat dari ValidationException yang dilempar $callback
 */
function userErrorKeys(Closure $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }

    return [];
}

/** Pesanan mendatang (Menunggu) yang ditugaskan kepada $technician, mulai besok. */
function assignedBooking(User $technician, Stage $stage = Stage::Menunggu, string $start = '2026-12-08 10:00'): void
{
    Scenario::rawBookingAt($start, 60, ['technician_id' => $technician->id], $stage);
}

// create -----------------------------------------------------------------------------------------

it('create membuat akun aktif dengan kata sandi ter-hash dan email huruf kecil', function () {
    $user = $this->users->create([
        'name' => '  Dedi Teknisi  ',
        'email' => '  Dedi@Autowrap.TEST ',
        'role' => 'teknisi',
        'password' => 'rahasia123',
    ], $this->pemilik);

    expect($user->name)->toBe('Dedi Teknisi')
        ->and($user->email)->toBe('dedi@autowrap.test')
        ->and($user->role)->toBe(Role::Teknisi)
        ->and($user->is_active)->toBeTrue()
        ->and($user->password)->not->toBe('rahasia123')
        ->and(Hash::check('rahasia123', $user->password))->toBeTrue()
        ->and(Hash::isHashed(User::query()->findOrFail($user->id)->getRawOriginal('password')))->toBeTrue();
});

it('create menerima enum Role dan kata sandi tepat 8 dan 72 karakter', function (int $length) {
    $user = $this->users->create([
        'name' => 'Sari',
        'email' => "sari{$length}@autowrap.test",
        'role' => Role::Kasir,
        'password' => str_repeat('a', $length),
    ], $this->pemilik);

    expect($user->role)->toBe(Role::Kasir)
        ->and(Hash::check(str_repeat('a', $length), $user->password))->toBeTrue();
})->with([8, 72]);

it('create mengumpulkan semua galat isian sekaligus', function () {
    expect(userErrorKeys(fn () => $this->users->create([
        'name' => '   ',
        'email' => 'bukan-email',
        'role' => 'bos',
        'password' => 'pendek',
    ], $this->pemilik)))->toBe(['name', 'email', 'role', 'password'])
        ->and(User::query()->count())->toBe(1);
});

it('create menolak kunci yang tidak dikirim sama seperti isian kosong', function () {
    expect(userErrorKeys(fn () => $this->users->create([], $this->pemilik)))->toBe(['name', 'email', 'role', 'password']);
});

it('create menolak email yang sudah dipakai, tanpa membedakan huruf besar kecil', function () {
    User::factory()->create(['email' => 'budi@autowrap.test']);

    expect(userErrorKeys(fn () => $this->users->create([
        'name' => 'Budi Dua', 'email' => 'BUDI@autowrap.test', 'role' => 'kasir', 'password' => 'rahasia123',
    ], $this->pemilik)))->toBe(['email']);
});

it('create menolak kata sandi lebih dari 72 karakter dan nama lebih dari 100 karakter', function () {
    expect(userErrorKeys(fn () => $this->users->create([
        'name' => str_repeat('n', 101), 'email' => 'x@autowrap.test', 'role' => 'kasir', 'password' => str_repeat('p', 73),
    ], $this->pemilik)))->toBe(['name', 'password']);
});

// otorisasi --------------------------------------------------------------------------------------

/** Jalankan operasi bernama $operation sebagai $actor (dataset Pest tidak membawa Closure dengan andal). */
function userOperation(string $operation, UserService $users, User $target, User $actor): mixed
{
    return match ($operation) {
        'list' => $users->list($actor),
        'create' => $users->create(['name' => 'X', 'email' => 'x@y.test', 'role' => 'kasir', 'password' => 'rahasia123'], $actor),
        'update' => $users->update($target, ['name' => 'Baru'], $actor),
        'changeRole' => $users->changeRole($target, Role::Teknisi, $actor),
        'deactivate' => $users->deactivate($target, $actor),
        'activate' => $users->activate($target, $actor),
        'resetPassword' => $users->resetPassword($target, 'rahasia123', $actor),
    };
}

it('semua operasi hanya untuk Pemilik aktif', function (string $operation) {
    $target = User::factory()->kasir()->create();

    foreach ([Scenario::kasir(), Scenario::teknisi(), User::factory()->pemilik()->inactive()->create()] as $actor) {
        expect(fn () => userOperation($operation, $this->users, $target, $actor))
            ->toThrow(AuthorizationException::class, 'Hanya Pemilik yang dapat mengelola akun staf.');
    }

    expect($target->fresh()->is_active)->toBeTrue()->and($target->fresh()->role)->toBe(Role::Kasir);
})->with(['list', 'create', 'update', 'changeRole', 'deactivate', 'activate', 'resetPassword']);

// update -----------------------------------------------------------------------------------------

it('update mengubah nama dan email; email milik sendiri tidak dianggap duplikat', function () {
    $user = User::factory()->kasir()->create(['name' => 'Lama', 'email' => 'lama@autowrap.test']);

    $this->users->update($user, ['name' => 'Baru', 'email' => 'lama@autowrap.test'], $this->pemilik);
    expect($user->fresh()->name)->toBe('Baru');

    $this->users->update($user, ['email' => 'baru@autowrap.test'], $this->pemilik);
    expect($user->fresh()->email)->toBe('baru@autowrap.test')->and($user->fresh()->name)->toBe('Baru');
});

it('update menolak email milik akun lain dan nama kosong', function () {
    User::factory()->create(['email' => 'lain@autowrap.test']);
    $user = User::factory()->kasir()->create();

    expect(userErrorKeys(fn () => $this->users->update($user, ['email' => 'lain@autowrap.test', 'name' => ''], $this->pemilik)))
        ->toBe(['name', 'email']);
});

it('update tidak dapat mengubah peran atau kata sandi (kunci lain diabaikan)', function () {
    $user = User::factory()->kasir()->create();
    $hash = $user->password;

    $this->users->update($user, ['name' => 'Baru', 'role' => 'pemilik', 'password' => 'diganti12345', 'is_active' => false], $this->pemilik);

    expect($user->fresh()->role)->toBe(Role::Kasir)
        ->and($user->fresh()->password)->toBe($hash)
        ->and($user->fresh()->is_active)->toBeTrue();
});

// changeRole -------------------------------------------------------------------------------------

it('changeRole mengganti peran akun lain', function () {
    $user = User::factory()->kasir()->create();

    expect($this->users->changeRole($user, 'teknisi', $this->pemilik)->role)->toBe(Role::Teknisi)
        ->and($user->fresh()->role)->toBe(Role::Teknisi);
});

it('changeRole dengan peran yang sama tidak melakukan apa pun', function () {
    $user = User::factory()->kasir()->create();

    expect($this->users->changeRole($user, Role::Kasir, $this->pemilik)->role)->toBe(Role::Kasir);
});

it('changeRole menolak peran yang tidak dikenal', function () {
    $user = User::factory()->kasir()->create();

    expect(userErrorKeys(fn () => $this->users->changeRole($user, 'bos', $this->pemilik)))->toBe(['role'])
        ->and($user->fresh()->role)->toBe(Role::Kasir);
});

it('changeRole menolak mengubah peran akun sendiri', function () {
    $other = User::factory()->pemilik()->create();

    expect(fn () => $this->users->changeRole($this->pemilik, Role::Kasir, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Anda tidak dapat mengubah peran akun Anda sendiri.');

    expect($this->pemilik->fresh()->role)->toBe(Role::Pemilik)
        ->and($other->fresh()->role)->toBe(Role::Pemilik);
});

it('changeRole menurunkan Pemilik lain bila masih ada Pemilik aktif tersisa', function () {
    $other = User::factory()->pemilik()->create();

    $this->users->changeRole($other, Role::Kasir, $this->pemilik);

    expect($other->fresh()->role)->toBe(Role::Kasir);
});

it('changeRole menolak menurunkan Pemilik aktif terakhir (aktor basi: sudah dinonaktifkan oleh Pemilik lain)', function () {
    $last = User::factory()->pemilik()->create();
    // Simulasi balapan: $this->pemilik baru saja dinonaktifkan oleh orang lain, tetapi instans di tangan masih "aktif".
    User::query()->whereKey($this->pemilik->id)->update(['is_active' => false]);

    expect(fn () => $this->users->changeRole($last, Role::Kasir, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'satu-satunya Pemilik aktif');

    expect($last->fresh()->role)->toBe(Role::Pemilik);
});

it('changeRole menolak mengubah Teknisi yang masih memegang pesanan mendatang', function () {
    $teknisi = Scenario::teknisi(['name' => 'Dedi']);
    assignedBooking($teknisi);
    assignedBooking($teknisi, Stage::Dikerjakan, '2026-12-09 10:00');

    expect(fn () => $this->users->changeRole($teknisi, Role::Kasir, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Dedi masih memegang 2 pesanan yang belum selesai');

    expect($teknisi->fresh()->role)->toBe(Role::Teknisi);
});

// deactivate / activate ----------------------------------------------------------------------------

it('deactivate menonaktifkan akun lain dan activate mengaktifkannya lagi', function () {
    $user = User::factory()->kasir()->create();

    $this->users->deactivate($user, $this->pemilik);
    expect($user->fresh()->is_active)->toBeFalse();

    $this->users->activate($user, $this->pemilik);
    expect($user->fresh()->is_active)->toBeTrue();
});

it('deactivate dan activate idempoten', function () {
    $user = User::factory()->kasir()->create();

    $this->users->activate($user, $this->pemilik);
    $this->users->deactivate($user, $this->pemilik);
    $this->users->deactivate($user, $this->pemilik);

    expect($user->fresh()->is_active)->toBeFalse();
});

it('deactivate menolak menonaktifkan akun sendiri dengan alasan yang jelas', function () {
    User::factory()->pemilik()->create();

    expect(fn () => $this->users->deactivate($this->pemilik, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Anda tidak dapat menonaktifkan akun Anda sendiri.');

    expect($this->pemilik->fresh()->is_active)->toBeTrue();
});

it('deactivate menonaktifkan Pemilik lain bila masih ada Pemilik aktif tersisa', function () {
    $other = User::factory()->pemilik()->create();

    $this->users->deactivate($other, $this->pemilik);

    expect($other->fresh()->is_active)->toBeFalse()
        ->and(User::query()->where('role', 'pemilik')->where('is_active', true)->count())->toBe(1);
});

it('deactivate menolak menonaktifkan Pemilik aktif terakhir (aktor basi) sehingga tidak pernah nol Pemilik aktif', function () {
    $last = User::factory()->pemilik()->create();
    User::query()->whereKey($this->pemilik->id)->update(['is_active' => false]);

    expect(fn () => $this->users->deactivate($last, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Akun ini adalah satu-satunya Pemilik aktif.');

    expect($last->fresh()->is_active)->toBeTrue();
});

it('dua Pemilik yang saling menonaktifkan berurutan: yang kedua ditolak, satu Pemilik tetap aktif', function () {
    $second = User::factory()->pemilik()->create();
    $staleSecond = User::query()->findOrFail($second->id);                    // instans B yang dibawa sesi B (belum tahu dirinya dinonaktifkan)

    $this->users->deactivate($second, $this->pemilik);                        // A menonaktifkan B
    expect(fn () => $this->users->deactivate($this->pemilik, $staleSecond))   // B mencoba menonaktifkan A
        ->toThrow(MasterDataRuleViolation::class, 'satu-satunya Pemilik aktif');

    expect(User::query()->where('role', 'pemilik')->where('is_active', true)->pluck('id')->all())->toBe([$this->pemilik->id]);
});

it('deactivate menolak Teknisi yang masih memegang pesanan mendatang, dan mengizinkan setelah pesanan tuntas', function () {
    $teknisi = Scenario::teknisi(['name' => 'Dedi']);
    assignedBooking($teknisi, Stage::Qc, '2026-12-07 13:00');

    expect(fn () => $this->users->deactivate($teknisi, $this->pemilik))
        ->toThrow(MasterDataRuleViolation::class, 'Dedi masih memegang 1 pesanan yang belum selesai. Minta Kasir menugaskan ulang');
    expect($teknisi->fresh()->is_active)->toBeTrue();

    DB::table('bookings')->where('technician_id', $teknisi->id)->update(['stage' => 'selesai']);

    $this->users->deactivate($teknisi, $this->pemilik);
    expect($teknisi->fresh()->is_active)->toBeFalse();
});

it('pesanan teknisi yang sudah lewat hari, Selesai, Diambil, atau Batal tidak menghalangi penonaktifan', function (Stage $stage, string $start) {
    $teknisi = Scenario::teknisi();
    assignedBooking($teknisi, $stage, $start);

    $this->users->deactivate($teknisi, $this->pemilik);

    expect($teknisi->fresh()->is_active)->toBeFalse();
})->with([
    'Selesai hari ini' => [Stage::Selesai, '2026-12-07 10:00'],
    'Diambil' => [Stage::Diambil, '2026-12-08 10:00'],
    'Batal' => [Stage::Batal, '2026-12-08 10:00'],
    'Menunggu kemarin (sisa data lama)' => [Stage::Menunggu, '2026-12-06 10:00'],
]);

it('pesanan hari ini yang masih berjalan sejak pagi tetap dihitung sebagai mendatang', function () {
    $teknisi = Scenario::teknisi();
    assignedBooking($teknisi, Stage::Dikerjakan, '2026-12-07 08:00');

    expect(fn () => $this->users->deactivate($teknisi, $this->pemilik))->toThrow(MasterDataRuleViolation::class);
});

it('deactivate mengakhiri sesi database dan mengganti token ingat-saya akun itu saja', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->kasir()->create(['remember_token' => 'token-lama']);
    $bystander = User::factory()->kasir()->create();

    foreach ([[$user->id, 's1'], [$user->id, 's2'], [$bystander->id, 's3']] as [$userId, $id]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => 'x', 'last_activity' => time()]);
    }

    $this->users->deactivate($user, $this->pemilik);

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['s3'])
        ->and($user->fresh()->remember_token)->not->toBe('token-lama');
});

// resetPassword ----------------------------------------------------------------------------------

it('resetPassword mengganti kata sandi (hash) dan mencabut sesi serta token akun itu', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->kasir()->create(['password' => 'sandi-lama-123', 'remember_token' => 'token-lama']);
    DB::table('sessions')->insert(['id' => 'sesi-kasir', 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);

    $this->users->resetPassword($user, 'sandi-baru-456', $this->pemilik);

    $fresh = $user->fresh();
    expect(Hash::check('sandi-baru-456', $fresh->password))->toBeTrue()
        ->and(Hash::check('sandi-lama-123', $fresh->password))->toBeFalse()
        ->and($fresh->remember_token)->not->toBe('token-lama')
        ->and(DB::table('sessions')->where('id', 'sesi-kasir')->exists())->toBeFalse();
});

it('resetPassword atas akun sendiri tidak mengeluarkan sesi sendiri', function () {
    config(['session.driver' => 'database']);
    DB::table('sessions')->insert(['id' => 'sesi-pemilik', 'user_id' => $this->pemilik->id, 'payload' => 'x', 'last_activity' => time()]);

    $this->users->resetPassword($this->pemilik, 'sandi-baru-456', $this->pemilik);

    expect(Hash::check('sandi-baru-456', $this->pemilik->fresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'sesi-pemilik')->exists())->toBeTrue();
});

it('resetPassword menolak kata sandi yang tidak memenuhi syarat', function (string $password) {
    $user = User::factory()->kasir()->create();
    $hash = $user->password;

    expect(userErrorKeys(fn () => $this->users->resetPassword($user, $password, $this->pemilik)))->toBe(['password'])
        ->and($user->fresh()->password)->toBe($hash);
})->with(['kosong' => [''], 'pendek' => ['1234567'], 'terlalu panjang' => [str_repeat('x', 73)]]);

// list dan pemeriksaan murni -----------------------------------------------------------------------

it('list: aktif dulu lalu menurut nama, dengan jumlah pesanan, alasan blokir, dan jumlah kueri tetap', function () {
    $teknisiSibuk = Scenario::teknisi(['name' => 'Dedi']);
    $teknisiBebas = Scenario::teknisi(['name' => 'Andi']);
    $nonaktif = User::factory()->kasir()->inactive()->create(['name' => 'Aaa Nonaktif']);
    assignedBooking($teknisiSibuk);
    assignedBooking($teknisiSibuk, Stage::Qc, '2026-12-09 10:00');
    $this->pemilik->update(['name' => 'Zulkifli Pemilik']);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $list = $this->users->list($this->pemilik);
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($list->pluck('name')->all())->toBe(['Andi', 'Dedi', 'Zulkifli Pemilik', 'Aaa Nonaktif'])
        ->and($queries)->toHaveCount(2);

    $byName = $list->keyBy('name');
    expect($byName['Dedi']->open_assignments)->toBe(2)
        ->and($byName['Dedi']->deactivation_block)->toContain('Dedi masih memegang 2 pesanan')
        ->and($byName['Dedi']->role_change_block)->toContain('Dedi masih memegang 2 pesanan')
        ->and($byName['Andi']->open_assignments)->toBe(0)
        ->and($byName['Andi']->deactivation_block)->toBeNull()
        ->and($byName['Andi']->role_change_block)->toBeNull()
        ->and($byName['Zulkifli Pemilik']->deactivation_block)->toBe('Anda tidak dapat menonaktifkan akun Anda sendiri.')
        ->and($byName['Zulkifli Pemilik']->role_change_block)->toBe('Anda tidak dapat mengubah peran akun Anda sendiri.')
        ->and($byName['Aaa Nonaktif']->deactivation_block)->toBeNull()
        ->and($byName['Andi']->isDirty())->toBeFalse();
});

it('list menandai Pemilik aktif satu-satunya: tidak dapat dinonaktifkan atau diturunkan', function () {
    $list = $this->users->list($this->pemilik);

    // $this->pemilik adalah aktor sekaligus satu-satunya Pemilik; alasan "akun sendiri" didahulukan.
    expect($list->sole()->deactivation_block)->toBe('Anda tidak dapat menonaktifkan akun Anda sendiri.');

    $viewer = User::factory()->pemilik()->create();
    User::query()->whereKey($this->pemilik->id)->update(['is_active' => false]);

    expect($this->users->deactivationBlock($viewer, $this->pemilik))->toContain('satu-satunya Pemilik aktif')
        ->and($this->users->roleChangeBlock($viewer, $this->pemilik))->toContain('satu-satunya Pemilik aktif');
});

it('deactivationBlock dan roleChangeBlock murni: tidak mengubah data', function () {
    $teknisi = Scenario::teknisi(['name' => 'Dedi']);
    assignedBooking($teknisi);

    expect($this->users->deactivationBlock($teknisi, $this->pemilik))->toContain('Dedi masih memegang 1 pesanan')
        ->and($this->users->roleChangeBlock($teknisi, $this->pemilik))->toContain('Dedi masih memegang 1 pesanan')
        ->and($teknisi->fresh()->is_active)->toBeTrue()
        ->and($teknisi->fresh()->role)->toBe(Role::Teknisi)
        ->and($this->users->deactivationBlock(User::factory()->kasir()->create(), $this->pemilik))->toBeNull();
});
