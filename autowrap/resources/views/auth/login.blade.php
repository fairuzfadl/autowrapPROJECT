{{-- S5 Masuk staf (UI/UX F4). Galat kredensial dan pembatasan memakai kunci galat `login`. --}}
@php($loginError = $errors->first('login'))

<x-layouts.public title="Masuk staf">
    <div class="mx-auto max-w-sm">
        <h1 class="text-2xl font-bold">Masuk staf</h1>
        <p class="mt-1 text-ink-2">Untuk Kasir, Teknisi, dan Pemilik.</p>

        @if (session('status'))
            <x-alert variant="info" class="mt-4">{{ session('status') }}</x-alert>
        @endif

        <form method="POST" action="/login" novalidate class="mt-6 space-y-4">
            @csrf

            @if ($loginError !== '')
                <x-alert variant="danger" id="galat-login">{{ $loginError }}</x-alert>
            @endif

            {{-- aria-invalid pada email memindahkan fokus ke formulir setelah gagal (resources/js/forms.js);
                 aria-describedby menghubungkannya dengan pesan galat di atas. --}}
            <x-input
                name="email"
                label="Email"
                type="email"
                required
                autocomplete="username"
                inputmode="email"
                autocapitalize="none"
                spellcheck="false"
                :aria-invalid="$loginError !== '' ? 'true' : null"
                :aria-describedby="$loginError !== '' ? 'galat-login' : null"
            />

            <x-input
                name="password"
                label="Kata sandi"
                type="password"
                required
                autocomplete="current-password"
                :aria-describedby="$loginError !== '' ? 'galat-login' : null"
            />

            <x-button type="submit" loading-text="Memeriksa..." class="w-full">Masuk</x-button>
        </form>

        <p class="mt-6 text-sm text-ink-2">Lupa kata sandi? Minta Pemilik mengatur ulang.</p>
    </div>
</x-layouts.public>
