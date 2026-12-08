{{--
  S18 Kelola akun (FR-22.3, UC-17): ubah nama dan email, ubah peran, nonaktifkan atau aktifkan, dan atur ulang kata sandi.
  Tombol yang tidak boleh dipakai (akun sendiri, Pemilik aktif terakhir, Teknisi yang masih memegang pesanan) tetap tampil
  nonaktif dengan alasannya sebagai teks di sampingnya. Nonaktifkan meminta konfirmasi lewat <x-confirm-dialog>; tanpa JS dialog
  tampil sebagai bagian halaman. Kata sandi tidak pernah dikembalikan ke formulir (autocomplete=new-password).
  Variabel: $account (UserPresenter::row), $roles (value => label), $userName.
--}}
@php
    $roleBlock = $account['role_change_block'];
    $statusBlock = $account['deactivation_block'];
@endphp

<x-layouts.staff :title="$account['name'].' - Pengguna'" role="pemilik" active="pengguna">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <a href="{{ route('pemilik.pengguna') }}" class="touch -ml-2 inline-flex items-center gap-1.5 rounded-control px-2 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">
            <x-icon name="arrow-left" class="size-4 shrink-0" />Pengguna
        </a>

        <header class="mt-1 flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold sm:text-3xl">{{ $account['name'] }}@if ($account['self'])<span class="text-xl font-normal text-ink-2"> (Anda)</span>@endif</h1>
                <p class="break-all text-base text-ink-2">{{ $account['email'] }} · {{ $account['role_label'] }}</p>
            </div>
            @if ($account['active'])
                <x-status-label tone="success" icon="check-circle" class="mt-1">Aktif</x-status-label>
            @else
                <x-status-label tone="neutral" icon="x-circle" class="mt-1">Nonaktif</x-status-label>
            @endif
        </header>

        @if ($account['role'] === 'teknisi')
            <p class="mt-2 text-base text-ink-2">Memegang <span class="tnum font-semibold text-ink">{{ $account['assignments'] }}</span> pesanan yang belum selesai.</p>
        @endif

        <div class="mt-4 space-y-3">
            @include('partials.flash', ['showErrors' => false])
        </div>

        <section id="data-akun" aria-labelledby="judul-data" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-data" class="text-lg font-bold">Data akun</h2>
            @if ($errors->hasAny(['name', 'email']))
                <x-alert variant="danger" title="Data akun belum tersimpan" class="mt-3">
                    <ul class="list-inside list-disc">
                        @foreach (array_unique($errors->all()) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </x-alert>
            @endif
            <form method="POST" action="{{ route('pemilik.pengguna.update', $account['id']) }}" novalidate class="mt-3">
                @csrf
                @method('PATCH')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="name" label="Nama" :value="$account['name']" required maxlength="100" autocomplete="off" />
                    <x-input name="email" type="email" label="Email" :value="$account['email']" required maxlength="255" autocomplete="off" inputmode="email" autocapitalize="none" />
                </div>
                <div class="mt-4">
                    <x-button type="submit" variant="secondary" loadingText="Menyimpan...">Simpan data</x-button>
                </div>
            </form>
        </section>

        <section id="peran" aria-labelledby="judul-peran" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-peran" class="text-lg font-bold">Peran</h2>
            <p class="mt-0.5 text-sm text-ink-2">Peran menentukan menu dan halaman yang bisa dibuka. Perubahan berlaku saat yang bersangkutan membuka halaman berikutnya.</p>
            @if ($errors->has('role'))
                <x-alert variant="danger" title="Peran belum diubah" class="mt-3">{{ $errors->first('role') }}</x-alert>
            @endif
            <form method="POST" action="{{ route('pemilik.pengguna.peran', $account['id']) }}" novalidate class="mt-3">
                @csrf
                @method('PATCH')
                <div class="max-w-xs">
                    <x-select name="role" id="peran-role" label="Peran akun" :options="$roles" :selected="$account['role']" required :disabled="$roleBlock !== null" />
                </div>
                @if ($roleBlock)
                    <p id="alasan-peran" class="mt-3 max-w-prose text-base text-ink-2">{{ $roleBlock }}</p>
                @endif
                <div class="mt-4">
                    <x-button type="submit" variant="secondary" loadingText="Menyimpan..." :disabled="$roleBlock !== null" :aria-describedby="$roleBlock ? 'alasan-peran' : null">Ubah peran</x-button>
                </div>
            </form>
        </section>

        <section id="status" aria-labelledby="judul-status" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-status" class="text-lg font-bold">Status akun</h2>
            @if ($account['active'])
                <p class="mt-2 max-w-prose text-base text-ink-2">Akun ini aktif dan bisa masuk. Akun yang dinonaktifkan tidak bisa masuk, sesinya berakhir, dan riwayat pesanannya tetap tersimpan.</p>
                @if ($statusBlock)
                    <p id="alasan-nonaktif" class="mt-3 max-w-prose text-base text-ink-2">{{ $statusBlock }}</p>
                    <div class="mt-3">
                        <x-button variant="danger-outline" disabled aria-describedby="alasan-nonaktif">Nonaktifkan akun</x-button>
                    </div>
                @else
                    <div class="mt-3">
                        <x-button variant="danger-outline" data-js-only x-on:click="$dispatch('open-dialog', 'konfirmasi-nonaktif')">Nonaktifkan akun</x-button>
                    </div>
                    <x-confirm-dialog name="konfirmasi-nonaktif" :title="'Nonaktifkan akun '.$account['name'].'?'"
                        :action="route('pemilik.pengguna.nonaktif', $account['id'])" method="PATCH" confirm="Ya, nonaktifkan" loading="Menonaktifkan...">
                        <p>{{ $account['name'] }} tidak bisa masuk lagi sampai diaktifkan. Sesi yang sedang berjalan langsung berakhir.</p>
                        <p>Pesanan dan riwayatnya tetap tersimpan. Akun bisa diaktifkan lagi kapan saja.</p>
                    </x-confirm-dialog>
                @endif
            @else
                <p class="mt-2 max-w-prose text-base text-ink-2">Akun ini nonaktif, jadi {{ $account['name'] }} tidak bisa masuk. Aktifkan kembali bila perlu.</p>
                <form method="POST" action="{{ route('pemilik.pengguna.aktif', $account['id']) }}" class="mt-3">
                    @csrf
                    @method('PATCH')
                    <x-button type="submit" loadingText="Mengaktifkan...">Aktifkan akun</x-button>
                </form>
            @endif
        </section>

        <section id="kata-sandi" aria-labelledby="judul-sandi" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-sandi" class="text-lg font-bold">Atur ulang kata sandi</h2>
            <p class="mt-0.5 max-w-prose text-sm text-ink-2">
                Ketik kata sandi baru, lalu sampaikan ke yang bersangkutan.
                @unless ($account['self'])Sesi {{ $account['name'] }} yang sedang berjalan langsung berakhir.@endunless
            </p>
            @if ($errors->has('password'))
                <x-alert variant="danger" title="Kata sandi belum diganti" class="mt-3">{{ $errors->first('password') }}</x-alert>
            @endif
            <form method="POST" action="{{ route('pemilik.pengguna.sandi', $account['id']) }}" novalidate class="mt-3">
                @csrf
                @method('PATCH')
                <div class="max-w-sm">
                    <x-input name="password" id="sandi-baru" type="password" label="Kata sandi baru" required autocomplete="new-password"
                        help="8 sampai 72 karakter." />
                </div>
                <div class="mt-4">
                    <x-button type="submit" variant="secondary" loadingText="Menyimpan...">Atur ulang kata sandi</x-button>
                </div>
            </form>
        </section>
    </div>
</x-layouts.staff>
