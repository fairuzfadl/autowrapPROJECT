{{--
  S13 Pelanggan (FR-14, 04-UIUX-FLOW F7): satu kolom cari (nama, nomor WhatsApp, atau plat) dan daftar hasilnya. Tanpa
  tombol "Tambah pelanggan": pelanggan dibuat otomatis dari pesanan (FR-14.2). Formulir GET biasa, jalan tanpa JS.
  Dibuka Kasir dan Pemilik. Variabel: $rows (CustomerPresenter::listRow), $term, $limit, $limited, $role, $userName.
--}}
<x-layouts.staff title="Pelanggan" :role="$role" active="pelanggan">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold">Pelanggan</h1>

        <div class="mt-4 space-y-3">
            @include('partials.flash')
        </div>

        <form method="GET" action="{{ route('pelanggan.index') }}" role="search" class="mt-4 flex items-end gap-2">
            <div class="min-w-0 flex-1">
                <x-input type="search" name="q" label="Cari pelanggan" :value="$term" autocomplete="off" enterkeyhint="search"
                    help="Nama, nomor WhatsApp, atau plat nomor." />
            </div>
            <x-button type="submit">
                <x-icon name="search" />
                Cari
            </x-button>
        </form>

        @if ($term !== '')
            <p class="mt-3 text-sm text-ink-2" role="status">
                {{ count($rows) }} pelanggan untuk &ldquo;{{ $term }}&rdquo;.
                <a href="{{ route('pelanggan.index') }}" class="font-semibold text-action underline underline-offset-2 hover:text-action-hover">Hapus pencarian</a>
            </p>
        @else
            <p class="mt-3 text-sm text-ink-2">Pelanggan terbaru.</p>
        @endif

        @if (count($rows) === 0)
            @if ($term !== '')
                <x-empty-state class="mt-3" icon="search" title="Tidak ada pelanggan yang cocok"
                    text="Coba nama, nomor WhatsApp, atau plat nomor yang lain.">
                    <x-button :href="route('pelanggan.index')" variant="secondary">Tampilkan pelanggan terbaru</x-button>
                </x-empty-state>
            @else
                <x-empty-state class="mt-3" icon="contact" title="Belum ada pelanggan"
                    text="Pelanggan tercatat otomatis dari setiap pesanan, online maupun walk-in." />
            @endif
        @else
            <ul class="mt-3 divide-y divide-line overflow-hidden rounded-card border border-line bg-surface-raised">
                @foreach ($rows as $row)
                    <li class="px-4 py-3">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <a href="{{ $row['url'] }}" class="touch -my-1 inline-flex items-center text-lg font-bold text-action hover:text-action-hover hover:underline">{{ $row['name'] }}</a>
                            <p class="text-sm text-ink-2">
                                <span class="tnum">{{ $row['bookings_count'] }}</span> pesanan{{ $row['last_visit'] ? ', terakhir '.$row['last_visit'] : '' }}
                            </p>
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2">
                            @foreach ($row['plates'] as $plate)
                                <x-plate :number="$plate" />
                            @endforeach
                            <span class="tnum text-base text-ink-2">{{ $row['whatsapp'] }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($limited)
                <p class="mt-2 text-sm text-ink-2">Menampilkan {{ $limit }} pelanggan teratas. Persempit pencarian untuk melihat yang lain.</p>
            @endif
        @endif
    </div>
</x-layouts.staff>
