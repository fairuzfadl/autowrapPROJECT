<?php

use App\Enums\Role;
use App\Enums\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S18 Pengguna (T-410, FR-22.3, UC-17)
|--------------------------------------------------------------------------
|
| Hanya Pemilik. Aturan akun (akun sendiri, Pemilik aktif terakhir, Teknisi yang memegang pesanan) dijaga UserService;
| di sini halaman menampilkan alasannya dan setiap perubahan lewat HTTP (jalan baik dan pelanggaran aturan). Matriks akses
| semua rute ada di RouteAccessTest.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->pemilik = User::factory()->pemilik()->create(['name' => 'Rina Pemilik', 'email' => 'rina@autowrap.test']);
});

/** Teknisi yang memegang satu pesanan Menunggu hari ini. */
function teknisiSibuk(string $name = 'Dedi Teknisi'): User
{
    $teknisi = Scenario::teknisi(['name' => $name, 'email' => 'dedi@autowrap.test']);
    HttpScenario::booking('2026-12-07 10:00', Stage::Menunggu, $teknisi);

    return $teknisi;
}

// Akses -------------------------------------------------------------------------------------------

it('menolak tamu, Kasir, dan Teknisi dari halaman pengguna', function () {
    $target = Scenario::kasir();
    $urls = ['/pemilik/pengguna', '/pemilik/pengguna/'.$target->id];

    foreach ($urls as $url) {
        $this->get($url)->assertRedirect('/login');
    }

    foreach ($urls as $url) {
        $this->actingAs(Scenario::kasir())->get($url)->assertForbidden();
        $this->actingAs(Scenario::teknisi())->get($url)->assertForbidden();
    }

    $this->actingAs(Scenario::kasir())->patch('/pemilik/pengguna/'.$target->id.'/nonaktif')->assertForbidden();
    $this->actingAs(Scenario::kasir())->patch('/pemilik/pengguna/'.$target->id.'/kata-sandi', ['password' => 'sandi-baru-123'])->assertForbidden();
    expect($target->fresh()->is_active)->toBeTrue();
});

// Daftar ------------------------------------------------------------------------------------------

it('menampilkan akun aktif lebih dulu dengan peran, status tertulis, tanda akun sendiri, dan pesanan yang dipegang Teknisi', function () {
    teknisiSibuk('Dedi Teknisi');
    User::factory()->kasir()->create(['name' => 'Sari Kasir', 'email' => 'sari@autowrap.test']);
    User::factory()->kasir()->inactive()->create(['name' => 'Bima Lama', 'email' => 'bima@autowrap.test']);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengguna')
        ->assertOk()
        ->assertSee('<title>Pengguna - 317 Autowrap</title>', false)
        ->assertSeeInOrder(['Dedi Teknisi', 'Rina Pemilik', 'Sari Kasir', 'Bima Lama'])
        ->assertSeeText('(Anda)')
        ->assertSeeText('rina@autowrap.test')
        ->assertSeeText('Aktif')
        ->assertSeeText('Nonaktif')
        ->assertSeeText('Pemilik')
        ->assertSeeText('Teknisi');

    $dom = HttpScenario::dom($response->getContent());
    $dedi = collect($dom->query('//table//tr[th[contains(., "Dedi Teknisi")]]/td'))->map(fn ($node) => trim($node->textContent))->all();

    expect($dedi)->toContain('1')
        ->and($dom->query('//table//th[@scope="col"]')->length)->toBe(5)
        ->and($dom->query('//table//th[@scope="row"]')->length)->toBe(4);
});

// Akun baru ---------------------------------------------------------------------------------------

it('membuat akun dengan kata sandi yang tersimpan sebagai hash dan tidak muncul di halaman atau sesi', function () {
    $response = $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/pengguna', [
        'name' => 'Sari Kasir',
        'email' => 'Sari@Autowrap.test',
        'role' => 'kasir',
        'password' => 'sandi-awal-123',
    ])->assertOk()->assertSeeText('Akun Sari Kasir (Kasir) dibuat. Sampaikan email dan kata sandi awalnya kepada yang bersangkutan.');

    $user = User::query()->where('email', 'sari@autowrap.test')->firstOrFail();

    expect($user->role)->toBe(Role::Kasir)
        ->and($user->is_active)->toBeTrue()
        ->and(Hash::check('sandi-awal-123', $user->password))->toBeTrue()
        ->and($response->getContent())->not->toContain('sandi-awal-123');
});

it('menolak akun baru yang tidak sah, mengembalikan isian tanpa kata sandi, dan membuka formulirnya', function () {
    User::factory()->kasir()->create(['email' => 'sari@autowrap.test']);

    $this->actingAs($this->pemilik)->from('/pemilik/pengguna')->post('/pemilik/pengguna', [
        '_form' => 'baru',
        'name' => '',
        'email' => 'sari@autowrap.test',
        'role' => 'admin',
        'password' => 'pendek',
    ])->assertRedirect('/pemilik/pengguna')
        ->assertSessionHasErrors(['name', 'email' => 'Email sudah dipakai akun lain.', 'role', 'password']);

    expect(User::query()->count())->toBe(2);

    $page = $this->actingAs($this->pemilik)->followingRedirects()->post('/pemilik/pengguna', [
        '_form' => 'baru',
        'name' => 'Sari Baru',
        'email' => 'sari@autowrap.test',
        'role' => 'kasir',
        'password' => 'pendek',
    ])->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//details[@id="pengguna-baru"][@open]')->length)->toBe(1)
        ->and($dom->query('//input[@name="email"][@value="sari@autowrap.test"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="name"][@value="Sari Baru"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="password"][@autocomplete="new-password"]')->length)->toBe(1)
        ->and($dom->query('//input[@name="password"][@value]')->length)->toBe(0)
        ->and($page->getContent())->not->toContain('pendek')
        ->and(DB::table('sessions')->where('payload', 'like', '%pendek%')->count())->toBe(0);
});

// Kelola satu akun --------------------------------------------------------------------------------

it('menampilkan halaman akun dengan empat bagian dan formulir yang bernama sendiri-sendiri', function () {
    $kasir = User::factory()->kasir()->create(['name' => 'Sari Kasir', 'email' => 'sari@autowrap.test']);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengguna/'.$kasir->id)
        ->assertOk()
        ->assertSee('<title>Sari Kasir - Pengguna - 317 Autowrap</title>', false)
        ->assertSeeText('Data akun')
        ->assertSeeText('Status akun')
        ->assertSeeText('Atur ulang kata sandi')
        ->assertSeeText('Nonaktifkan akun');

    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//select[@name="role"]/option[@selected]')->item(0)->getAttribute('value'))->toBe('kasir')
        ->and($dom->query('//select[@name="role"][@disabled]')->length)->toBe(0)
        ->and($dom->query('//input[@name="name"]/@value')->item(0)->value)->toBe('Sari Kasir')
        ->and($dom->query('//dialog[@role="alertdialog"][@data-nojs-show]')->length)->toBe(1)
        ->and($dom->query('//dialog//form/input[@name="_method"][@value="PATCH"]')->length)->toBe(1)
        ->and($dom->query('//dialog//form[@action="'.route('pemilik.pengguna.nonaktif', $kasir).'"]')->length)->toBe(1);

    $response->assertSeeText('Nonaktifkan akun Sari Kasir?')
        ->assertSeeText('Sari Kasir tidak bisa masuk lagi sampai diaktifkan.');
});

it('mengubah nama dan email, dan menolak email yang dipakai akun lain', function () {
    $kasir = User::factory()->kasir()->create(['name' => 'Sari Kasir', 'email' => 'sari@autowrap.test']);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id, ['name' => 'Sari Utami', 'email' => 'Sari.Utami@Autowrap.test'])
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id)
        ->assertSessionHas('ok', 'Data akun Sari Utami diperbarui.');

    expect($kasir->fresh()->name)->toBe('Sari Utami')->and($kasir->fresh()->email)->toBe('sari.utami@autowrap.test');

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id, ['name' => 'Sari Utami', 'email' => 'rina@autowrap.test'])
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id.'#data-akun')
        ->assertSessionHasErrors(['email' => 'Email sudah dipakai akun lain.']);

    $page = $this->actingAs($this->pemilik)->followingRedirects()
        ->patch('/pemilik/pengguna/'.$kasir->id, ['name' => 'Sari Utami', 'email' => 'rina@autowrap.test'])
        ->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    expect($dom->query('//input[@name="email"][@value="rina@autowrap.test"][@aria-invalid="true"]')->length)->toBe(1)
        ->and($kasir->fresh()->email)->toBe('sari.utami@autowrap.test');
});

it('mengubah peran akun lain', function () {
    $kasir = User::factory()->kasir()->create(['name' => 'Sari Kasir']);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/peran', ['role' => 'pemilik'])
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id)
        ->assertSessionHas('ok', 'Peran Sari Kasir sekarang Pemilik.');

    expect($kasir->fresh()->role)->toBe(Role::Pemilik);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/peran', ['role' => 'admin'])
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id.'#peran')
        ->assertSessionHasErrors('role');
    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/peran', ['role' => ['kasir']])->assertSessionHasErrors('role');

    expect($kasir->fresh()->role)->toBe(Role::Pemilik);
});

it('tidak mengizinkan Pemilik mengubah peran atau menonaktifkan akunnya sendiri, dengan alasan tertulis di halaman', function () {
    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengguna/'.$this->pemilik->id)
        ->assertOk()
        ->assertSeeText('Anda tidak dapat mengubah peran akun Anda sendiri.')
        ->assertSeeText('Anda tidak dapat menonaktifkan akun Anda sendiri.');

    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//select[@name="role"][@disabled]')->length)->toBe(1)
        ->and($dom->query('//button[@disabled][@aria-describedby="alasan-peran"]')->length)->toBe(1)
        ->and($dom->query('//button[@disabled][@aria-describedby="alasan-nonaktif"]')->length)->toBe(1)
        ->and($dom->query('//dialog')->length)->toBe(0);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$this->pemilik->id.'/nonaktif')
        ->assertRedirect('/pemilik/pengguna/'.$this->pemilik->id.'#status')
        ->assertSessionHas('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$this->pemilik->id.'/peran', ['role' => 'kasir'])
        ->assertSessionHas('error', 'Anda tidak dapat mengubah peran akun Anda sendiri.');

    expect($this->pemilik->fresh()->role)->toBe(Role::Pemilik)->and($this->pemilik->fresh()->is_active)->toBeTrue();
});

it('menolak menonaktifkan atau mengubah peran Teknisi yang masih memegang pesanan, dengan alasan di samping tombol', function () {
    $teknisi = teknisiSibuk('Dedi Teknisi');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/pengguna/'.$teknisi->id)
        ->assertOk()
        ->assertSeeText('Dedi Teknisi masih memegang 1 pesanan yang belum selesai. Minta Kasir menugaskan ulang pesanan itu lebih dulu.');
    $dom = HttpScenario::dom($response->getContent());

    expect($dom->query('//button[@disabled][@aria-describedby="alasan-nonaktif"]')->length)->toBe(1)
        ->and($dom->query('//button[@disabled][@aria-describedby="alasan-peran"]')->length)->toBe(1)
        ->and($dom->query('//p[@id="alasan-nonaktif"]')->length)->toBe(1);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$teknisi->id.'/nonaktif')
        ->assertRedirect('/pemilik/pengguna/'.$teknisi->id.'#status')
        ->assertSessionHas('error');
    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$teknisi->id.'/peran', ['role' => 'kasir'])->assertSessionHas('error');

    expect($teknisi->fresh()->is_active)->toBeTrue()->and($teknisi->fresh()->role)->toBe(Role::Teknisi);
});

it('menonaktifkan akun, mengakhiri sesinya, lalu mengaktifkannya kembali', function () {
    // UserService mencabut sesi hanya pada driver `database` (produksi); tes memakai driver array.
    config(['session.driver' => 'database']);
    $kasir = User::factory()->kasir()->create(['name' => 'Sari Kasir']);
    DB::table('sessions')->insert(['id' => 'sesi-sari', 'user_id' => $kasir->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'tes', 'payload' => 'x', 'last_activity' => time()]);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/nonaktif')
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id)
        ->assertSessionHas('ok', 'Akun Sari Kasir dinonaktifkan. Sari Kasir tidak bisa masuk lagi sampai diaktifkan.');

    expect($kasir->fresh()->is_active)->toBeFalse()->and(DB::table('sessions')->where('user_id', $kasir->id)->count())->toBe(0);

    $page = $this->actingAs($this->pemilik)->get('/pemilik/pengguna/'.$kasir->id)->assertOk()->assertSeeText('Aktifkan akun');
    expect(HttpScenario::dom($page->getContent())->query('//dialog')->length)->toBe(0);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/aktif')
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id)
        ->assertSessionHas('ok', 'Akun Sari Kasir aktif lagi dan bisa masuk.');

    expect($kasir->fresh()->is_active)->toBeTrue();
});

it('mengatur ulang kata sandi akun lain tanpa menampilkannya kembali, dan menolak yang tidak sah', function () {
    $kasir = User::factory()->kasir()->create(['name' => 'Sari Kasir']);

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/kata-sandi', ['password' => 'sandi-baru-123'])
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id)
        ->assertSessionHas('ok', 'Kata sandi Sari Kasir diatur ulang. Sesinya diakhiri, jadi Sari Kasir masuk lagi dengan kata sandi baru.');

    expect(Hash::check('sandi-baru-123', $kasir->fresh()->password))->toBeTrue();

    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$kasir->id.'/kata-sandi', ['password' => 'rahasia-pendek'.str_repeat('x', 80)])
        ->assertRedirect('/pemilik/pengguna/'.$kasir->id.'#kata-sandi')
        ->assertSessionHasErrors('password');

    $page = $this->actingAs($this->pemilik)->followingRedirects()
        ->patch('/pemilik/pengguna/'.$kasir->id.'/kata-sandi', ['password' => 'pendek'])
        ->assertOk()
        ->assertSeeText('Kata sandi belum diganti');
    $dom = HttpScenario::dom($page->getContent());

    expect($page->getContent())->not->toContain('value="pendek"')
        ->and($dom->query('//input[@name="password"][@aria-invalid="true"][@autocomplete="new-password"]')->length)->toBe(1)
        ->and(Hash::check('sandi-baru-123', $kasir->fresh()->password))->toBeTrue();
});

it('mengizinkan Pemilik mengganti kata sandinya sendiri tanpa mengakhiri sesinya', function () {
    $this->actingAs($this->pemilik)->patch('/pemilik/pengguna/'.$this->pemilik->id.'/kata-sandi', ['password' => 'sandi-saya-123'])
        ->assertRedirect('/pemilik/pengguna/'.$this->pemilik->id)
        ->assertSessionHas('ok', 'Kata sandi Anda diganti.');

    expect(Hash::check('sandi-saya-123', $this->pemilik->fresh()->password))->toBeTrue();
});
