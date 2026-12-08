{{--
  S18 Pengguna (FR-22.3, UC-17; belum ada mockup SDD, mengikuti gaya S8): daftar akun staf dengan peran, status, dan jumlah
  pesanan yang dipegang Teknisi, serta formulir akun baru. Mengelola satu akun (ubah data, peran, nonaktifkan, atur ulang kata
  sandi) ada di halamannya. Kata sandi tidak pernah dikembalikan ke formulir. Tabel dari 768px, daftar dua tingkat di bawahnya.
  Variabel: $rows (UserPresenter::row), $roles (value => label), $userName.
--}}
@php
    $formOpen = $errors->any() && old('_form') === 'baru';
@endphp

<x-layouts.staff title="Pengguna" role="pemilik" active="pengguna">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-xl">
        <header>
            <h1 class="text-2xl font-bold sm:text-3xl">Pengguna</h1>
            <p class="mt-1 max-w-prose text-base text-ink-2">Akun Pemilik, Kasir, dan Teknisi. Akun yang dinonaktifkan tidak bisa masuk, dan riwayat pesanannya tetap tersimpan.</p>
        </header>

        <div class="mt-4 space-y-3">
            @include('partials.flash', ['showErrors' => ! $formOpen])
        </div>

        <details id="pengguna-baru" class="mt-4 rounded-card border border-line bg-surface-raised" @if ($formOpen) open @endif>
            <summary class="touch flex cursor-pointer items-center gap-2 rounded-card px-4 font-semibold text-action hover:text-action-hover">
                <x-icon name="user" class="size-5 shrink-0" />
                Pengguna baru
            </summary>
            <form method="POST" action="{{ route('pemilik.pengguna.store') }}" novalidate class="border-t border-line p-4 sm:p-5">
                @csrf
                <input type="hidden" name="_form" value="baru">

                @if ($formOpen)
                    <x-alert variant="danger" title="Akun belum dibuat" class="mb-4">
                        <ul class="list-inside list-disc">
                            @foreach (array_unique($errors->all()) as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="name" id="baru-name" label="Nama" required maxlength="100" autocomplete="off" />
                    <x-input name="email" id="baru-email" type="email" label="Email" required maxlength="255" autocomplete="off" inputmode="email" autocapitalize="none"
                        help="Dipakai untuk masuk." />
                    <x-select name="role" id="baru-role" label="Peran" :options="$roles" placeholder="Pilih peran" required />
                    <x-input name="password" id="baru-password" type="password" label="Kata sandi awal" required autocomplete="new-password"
                        help="8 sampai 72 karakter. Sampaikan ke yang bersangkutan, lalu minta diganti." />
                </div>
                <div class="mt-4">
                    <x-button type="submit" loadingText="Menyimpan...">Buat akun</x-button>
                </div>
            </form>
        </details>

        <section aria-labelledby="judul-daftar" class="mt-6">
            <h2 id="judul-daftar" class="sr-only">Daftar pengguna</h2>

            <div class="hidden md:block">
                <table class="w-full border-collapse text-table">
                    <caption class="sr-only">Akun staf, aktif lebih dulu</caption>
                    <thead class="bg-primary-900 text-left text-white">
                        <tr>
                            <th scope="col" class="rounded-tl-control py-2.5 pl-4 pr-2 font-semibold">Nama</th>
                            <th scope="col" class="px-2 py-2.5 font-semibold">Peran</th>
                            <th scope="col" class="px-2 py-2.5 font-semibold">Status</th>
                            <th scope="col" class="px-2 py-2.5 text-right font-semibold">Pesanan dipegang</th>
                            <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-4 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($rows as $row)
                            <tr class="bg-surface-raised align-top">
                                <th scope="row" class="py-3 pl-4 pr-2 text-left font-normal">
                                    <a href="{{ route('pemilik.pengguna.show', $row['id']) }}" class="touch -my-2.5 inline-flex items-center text-base font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $row['name'] }}</a>
                                    @if ($row['self'])<span class="text-ink-2"> (Anda)</span>@endif
                                    <span class="block break-all text-ink-2">{{ $row['email'] }}</span>
                                </th>
                                <td class="px-2 py-3">{{ $row['role_label'] }}</td>
                                <td class="px-2 py-3">
                                    @if ($row['active'])
                                        <x-status-label tone="success" icon="check-circle">Aktif</x-status-label>
                                    @else
                                        <x-status-label tone="neutral" icon="x-circle">Nonaktif</x-status-label>
                                    @endif
                                </td>
                                <td class="tnum px-2 py-3 text-right">{{ $row['role'] === 'teknisi' ? $row['assignments'] : '-' }}</td>
                                <td class="py-0.5 pl-2 pr-4 text-right">
                                    <x-button variant="secondary" :href="route('pemilik.pengguna.show', $row['id'])">Kelola<span class="sr-only"> akun {{ $row['name'] }}</span></x-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="divide-y divide-line rounded-card border border-line bg-surface-raised md:hidden" aria-label="Daftar pengguna">
                @foreach ($rows as $row)
                    <li class="p-4">
                        <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                            <a href="{{ route('pemilik.pengguna.show', $row['id']) }}" class="touch inline-flex min-w-0 items-center text-base font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $row['name'] }}@if ($row['self'])<span class="font-normal text-ink-2">&nbsp;(Anda)</span>@endif</a>
                            @if ($row['active'])
                                <x-status-label tone="success" icon="check-circle">Aktif</x-status-label>
                            @else
                                <x-status-label tone="neutral" icon="x-circle">Nonaktif</x-status-label>
                            @endif
                        </div>
                        <p class="break-all text-sm text-ink-2">{{ $row['email'] }}</p>
                        <p class="mt-1 text-sm text-ink">{{ $row['role_label'] }}@if ($row['role'] === 'teknisi') <span class="text-ink-2">· memegang {{ $row['assignments'] }} pesanan</span>@endif</p>
                        <div class="mt-3">
                            <x-button variant="secondary" :href="route('pemilik.pengguna.show', $row['id'])">Kelola<span class="sr-only"> akun {{ $row['name'] }}</span></x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts.staff>
