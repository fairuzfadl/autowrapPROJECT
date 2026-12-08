{{--
  S17 Layanan dan harga (FR-11, UC-14; belum ada mockup SDD, mengikuti gaya S8): daftar layanan dengan durasi, harga per ukuran
  mobil, garansi, dan status. Layanan tidak dihapus, hanya dinonaktifkan, supaya pesanan lama tetap menunjuk ke layanannya.
  Tabel dari 768px, daftar dua tingkat di bawahnya (dua tampilan dari DOM yang sama-sama dirender server).
  Variabel: $rows (ServicePresenter::row), $userName.
--}}
<x-layouts.staff title="Layanan dan harga" role="pemilik" active="layanan">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-xl">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">Layanan dan harga</h1>
                <p class="mt-1 max-w-prose text-base text-ink-2">Perubahan harga dan durasi hanya berlaku untuk pesanan baru.</p>
            </div>
            <x-button :href="route('pemilik.layanan.create')">+ Layanan baru</x-button>
        </header>

        <div class="mt-4 space-y-3">
            @include('partials.flash')
        </div>

        <section aria-labelledby="judul-daftar" class="mt-4">
            <h2 id="judul-daftar" class="sr-only">Daftar layanan</h2>

            @if (count($rows) === 0)
                <x-empty-state icon="tag" title="Belum ada layanan." text="Tambahkan layanan pertama agar pelanggan bisa memesan.">
                    <x-button :href="route('pemilik.layanan.create')" variant="secondary">+ Layanan baru</x-button>
                </x-empty-state>
            @else
                <div class="hidden md:block">
                    <table class="w-full border-collapse text-table">
                        <caption class="sr-only">Layanan, durasi, dan harga menurut ukuran mobil</caption>
                        <thead class="bg-primary-900 text-left text-white">
                            <tr>
                                <th scope="col" class="rounded-tl-control py-2.5 pl-4 pr-2 font-semibold">Layanan</th>
                                <th scope="col" class="px-2 py-2.5 font-semibold">Durasi</th>
                                <th scope="col" class="px-2 py-2.5 font-semibold">Harga menurut ukuran mobil</th>
                                <th scope="col" class="px-2 py-2.5 font-semibold">Status</th>
                                <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-4 text-right font-semibold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $row)
                                <tr class="bg-surface-raised align-top">
                                    <th scope="row" class="py-3 pl-4 pr-2 text-left font-normal">
                                        <a href="{{ route('pemilik.layanan.edit', $row['id']) }}" class="touch -my-2.5 inline-flex items-center text-base font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $row['name'] }}</a>
                                        <span class="block text-ink-2">{{ $row['warranty'] }}</span>
                                        <span class="block text-ink-2">{{ $row['reminder'] }}</span>
                                        @if ($row['materials'] > 0)
                                            <span class="block text-ink-2">Takaran {{ $row['materials'] }} bahan</span>
                                        @endif
                                    </th>
                                    <td class="whitespace-nowrap px-2 py-3">{{ $row['duration'] }}</td>
                                    <td class="px-2 py-3">
                                        <dl class="grid grid-cols-[auto_auto] justify-start gap-x-4 gap-y-0.5">
                                            @foreach ($row['prices'] as $price)
                                                <dt class="text-ink-2">{{ $price['label'] }}</dt>
                                                <dd class="text-right font-semibold text-ink"><x-money :amount="$price['amount']" /></dd>
                                            @endforeach
                                        </dl>
                                    </td>
                                    <td class="px-2 py-3">
                                        @if ($row['active'])
                                            <x-status-label tone="success" icon="check-circle">Aktif</x-status-label>
                                        @else
                                            <x-status-label tone="neutral" icon="x-circle">Nonaktif</x-status-label>
                                        @endif
                                    </td>
                                    <td class="py-2 pl-2 pr-4">
                                        <div class="flex flex-col items-end gap-2">
                                            <x-button variant="secondary" :href="route('pemilik.layanan.edit', $row['id'])">Ubah<span class="sr-only"> {{ $row['name'] }}</span></x-button>
                                            @include('pemilik.layanan.toggle', ['row' => $row])
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="divide-y divide-line rounded-card border border-line bg-surface-raised md:hidden" aria-label="Daftar layanan">
                    @foreach ($rows as $row)
                        <li class="p-4">
                            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                                <a href="{{ route('pemilik.layanan.edit', $row['id']) }}" class="touch inline-flex min-w-0 items-center text-base font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $row['name'] }}</a>
                                @if ($row['active'])
                                    <x-status-label tone="success" icon="check-circle">Aktif</x-status-label>
                                @else
                                    <x-status-label tone="neutral" icon="x-circle">Nonaktif</x-status-label>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-ink-2">{{ $row['duration'] }} · {{ $row['warranty'] }} · {{ $row['reminder'] }}</p>
                            <dl class="mt-2 grid grid-cols-3 gap-x-2 text-sm">
                                @foreach ($row['prices'] as $price)
                                    <div>
                                        <dt class="text-ink-2">{{ $price['label'] }}</dt>
                                        <dd class="font-semibold text-ink"><x-money :amount="$price['amount']" /></dd>
                                    </div>
                                @endforeach
                            </dl>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <x-button variant="secondary" :href="route('pemilik.layanan.edit', $row['id'])">Ubah<span class="sr-only"> {{ $row['name'] }}</span></x-button>
                                @include('pemilik.layanan.toggle', ['row' => $row])
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.staff>
