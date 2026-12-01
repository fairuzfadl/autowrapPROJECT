{{-- E403 Akses ditolak. Pesan berasal dari RoleMiddleware ("Halaman ini khusus Pemilik."). --}}
@php
    $user = auth()->user();
    $message = trim((string) $exception->getMessage());
    if ($message === '' || $message === 'This action is unauthorized.') {
        $message = __('auth.forbidden');
    }
    $home = [
        'kasir' => 'Antrean',
        'teknisi' => 'Tugas saya',
        'pemilik' => 'Laporan',
    ][$user?->role->value ?? ''] ?? null;
@endphp

<x-dynamic-component
    :component="$user ? 'layouts.staff' : 'layouts.public'"
    title="Akses ditolak"
    :role="$user?->role->value"
>
    <x-slot:user>{{ $user?->name }}</x-slot:user>

    <div class="max-w-prose">
        <h1 class="text-2xl font-bold">Akses ditolak</h1>
        <p class="mt-2 text-lg text-ink">{{ $message }}</p>

        <div class="mt-6">
            @if ($user)
                <x-button :href="$user->role->homeRoute()">Kembali ke {{ $home }}</x-button>
            @else
                <x-button href="/login">Masuk staf</x-button>
            @endif
        </div>
    </div>
</x-dynamic-component>
