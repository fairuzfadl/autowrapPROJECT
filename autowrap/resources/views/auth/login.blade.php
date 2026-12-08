{{-- S5 Masuk staf (UI/UX F4, mockup SDD Gambar 5.5): panel nama usaha di kiri, formulir di kanan; di HP panel menjadi
     pita di atas formulir. Galat kredensial dan pembatasan memakai kunci galat `login`. --}}
@php($loginError = $errors->first('login'))

<x-layouts.public title="Masuk staf" :bare="true" :header="false">
    <div class="grid min-h-dvh lg:grid-cols-2">
        <div class="flex flex-col bg-primary-900 px-6 py-6 text-white sm:px-10 lg:px-16 lg:py-14">
            <a href="/" class="touch -ml-2 inline-flex items-center gap-2 self-start rounded-control px-2 text-lg font-bold text-white hover:text-primary-100 focus-visible:outline-white">
                <span aria-hidden="true" class="brand-mark ring-1 ring-white/40"></span>
                <span>317 Autowrap</span>
            </a>
            <div class="mt-8 lg:my-auto">
                <p class="text-2xl font-bold leading-tight tracking-tight sm:text-3xl lg:text-4xl">
                    Sistem Penjadwalan<br class="hidden sm:inline"> dan Operasional
                </p>
                <p class="mt-3 text-base text-primary-100">Khusus staf: Pemilik, Kasir, dan Teknisi.</p>
            </div>
            <a href="/" class="touch mt-6 hidden items-center gap-1 self-start text-sm font-semibold text-primary-100 hover:text-white lg:inline-flex">
                <x-icon name="arrow-left" class="size-4" /> Kembali ke beranda
            </a>
        </div>

        <div class="flex items-start justify-center bg-surface-raised px-6 py-10 sm:px-10 lg:items-center">
            <div class="w-full max-w-md">
                <h1 class="text-3xl font-bold tracking-tight text-ink">Masuk staf</h1>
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
                <a href="/" class="touch mt-2 inline-flex items-center gap-1 text-sm font-semibold text-action hover:text-action-hover lg:hidden">
                    <x-icon name="arrow-left" class="size-4" /> Kembali ke beranda
                </a>
            </div>
        </div>
    </div>
</x-layouts.public>
