<?php

use App\Models\Holiday;
use App\Models\Material;
use App\Models\User;
use App\Models\WorkArea;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| Akses rute staf sprint S2 sampai S4 (FR-22)
|--------------------------------------------------------------------------
|
| Setiap rute staf dicoba sebagai tamu (ke /login) dan sebagai tiap peran (403 bila bukan haknya).
| Tabel rutenya (HttpScenario::staffRoutes) dicocokkan dengan middleware `role:` yang terdaftar,
| sehingga rute baru yang lupa dimasukkan ke tabel membuat tes ini gagal.
|
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();

    $this->technician = Scenario::teknisi();
    $this->booking = HttpScenario::booking('2026-12-07 10:00', technician: $this->technician);
    $this->photo = HttpScenario::photo($this->booking);

    // Rute sprint S3 membutuhkan nota, garansi dan keluhan, pengingat, dan pelanggan yang nyata.
    $this->params = [
        'invoice' => Scenario::invoice($this->booking),
        'customer' => $this->booking->customer,
        'warranty' => $warranty = HttpScenario::warranty($this->booking),
        'claim' => HttpScenario::claim($warranty),
        'reminder' => Scenario::reminder(),
        // Rute sprint S4 membutuhkan bahan, layanan, akun staf, libur, dan area kerja yang nyata.
        'material' => Material::factory()->create(),
        'service' => Scenario::service(),
        'user' => Scenario::kasir(),
        'holiday' => Holiday::query()->create(['date' => '2026-12-25', 'note' => 'Natal']),
        'area' => WorkArea::query()->firstOrFail(),
    ];
});

dataset('rute staf', function () {
    foreach (HttpScenario::staffRoutes() as $name => [$method]) {
        yield $name => [$name, $method];
    }
});

dataset('akses rute', function () {
    foreach (HttpScenario::staffRoutes() as $name => [$method, $allowed]) {
        foreach (HttpScenario::ROLES as $role) {
            yield "$name oleh $role" => [$name, $method, $role, in_array($role, $allowed, true)];
        }
    }
});

it('mengarahkan tamu ke /login pada setiap rute staf', function (string $name, string $method) {
    $this->{$method}(HttpScenario::url($name, $this->booking, $this->photo, $this->params))->assertRedirect('/login');
})->with('rute staf');

it('hanya peran yang berhak yang lolos: peran lain mendapat 403', function (string $name, string $method, string $role, bool $allowed) {
    $actor = $role === 'teknisi' ? $this->technician : User::factory()->{$role}()->create();

    $response = $this->actingAs($actor)->{$method}(HttpScenario::url($name, $this->booking, $this->photo, $this->params));

    if ($allowed) {
        expect($response->getStatusCode())->toBeLessThan(500)->not->toBeIn([401, 403, 404, 419]);
    } else {
        $response->assertForbidden();
    }
})->with('akses rute');

it('tabel rute uji sama dengan rute berperan yang terdaftar, termasuk perannya', function () {
    $registered = collect(Route::getRoutes()->getRoutes())
        ->map(function ($route): ?array {
            $middleware = collect($route->gatherMiddleware())
                ->first(fn ($item): bool => is_string($item) && str_starts_with($item, 'role:'));

            if ($middleware === null) {
                return null;
            }

            $roles = explode(',', substr($middleware, 5));
            sort($roles);

            return ['name' => $route->getName(), 'roles' => $roles];
        })
        ->filter()
        ->sortBy('name')
        ->mapWithKeys(fn (array $route): array => [$route['name'] => $route['roles']])
        ->all();

    $expected = collect(HttpScenario::staffRoutes())
        ->map(function (array $route): array {
            $roles = $route[1];
            sort($roles);

            return $roles;
        })
        ->sortKeys()
        ->all();

    expect($registered)->toBe($expected);
});

it('rute publik status tidak meminta masuk', function () {
    $this->get(HttpScenario::url('status.show', $this->booking))->assertOk();
    $this->getJson(HttpScenario::url('status.data', $this->booking))->assertOk();
    $this->get(route('status.foto', [$this->booking->tracking_token, $this->photo->id], false))->assertOk();
});
