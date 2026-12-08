{{--
  S16 Stok (FR-18, FR-19.1, UC-15; belum ada mockup SDD, mengikuti gaya S8): daftar bahan dengan saldo, batas minimum, dan status,
  filter "Menipis", dan formulir bahan baru. Saldo hanya berubah lewat Stok masuk atau pemakaian pesanan, jadi daftar ini tidak
  punya kolom yang bisa diubah langsung. Formulir GET dan POST biasa, jalan tanpa JS.
  Variabel: $rows (StockPresenter::row, sudah disaring), $filter (semua|menipis), $counts, $userName.
--}}
@php
    $filters = ['semua' => 'Semua bahan', 'menipis' => 'Menipis'];
    $formOpen = $errors->any() && old('_form') === 'baru';
@endphp

<x-layouts.staff title="Stok bahan" role="pemilik" active="stok">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-xl">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">Stok bahan</h1>
                <p class="mt-1 max-w-prose text-base text-ink-2">Stok berkurang otomatis saat pesanan Selesai. Catat stok yang datang lewat Stok masuk.</p>
            </div>
        </header>

        <div class="mt-4 space-y-3">
            @include('partials.flash', ['showErrors' => ! $formOpen])
        </div>

        <form method="GET" action="{{ route('pemilik.stok') }}" class="mt-4" role="group" aria-label="Ringkasan stok, pilih untuk menyaring">
            <div class="grid grid-cols-2 gap-3 sm:max-w-md">
                @foreach ($filters as $key => $label)
                    <button type="submit" name="saring" value="{{ $key }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                        @class([
                            'flex min-h-[4.5rem] flex-col items-start justify-between rounded-card border bg-surface-raised px-4 py-3 text-left transition-colors duration-fast hover:bg-surface-sunken aria-pressed:border-action aria-pressed:bg-primary-50 aria-pressed:ring-1 aria-pressed:ring-action',
                            'border-line' => $key !== 'menipis' || $counts['menipis'] === 0,
                            'border-warning-border' => $key === 'menipis' && $counts['menipis'] > 0,
                        ])>
                        <span class="text-sm font-semibold text-ink-2">{{ $label }}</span>
                        <span class="tnum text-3xl font-bold leading-none text-ink">{{ $counts[$key] }}</span>
                    </button>
                @endforeach
            </div>
        </form>

        <details id="bahan-baru" class="mt-4 rounded-card border border-line bg-surface-raised" @if ($formOpen) open @endif>
            <summary class="touch flex cursor-pointer items-center gap-2 rounded-card px-4 font-semibold text-action hover:text-action-hover">
                <x-icon name="package" class="size-5 shrink-0" />
                Bahan baru
            </summary>
            <form method="POST" action="{{ route('pemilik.stok.store') }}" novalidate class="border-t border-line p-4 sm:p-5">
                @csrf
                <input type="hidden" name="_form" value="baru">

                @if ($formOpen)
                    <x-alert variant="danger" title="Bahan belum tersimpan" class="mb-4">
                        <ul class="list-inside list-disc">
                            @foreach (array_unique($errors->all()) as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </x-alert>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="name" id="baru-name" label="Nama bahan" required maxlength="100" autocomplete="off" help="Mis. Cairan pembersih kaca." />
                    <x-input name="unit" id="baru-unit" label="Satuan" required maxlength="20" autocomplete="off" help="Mis. ml, gram, atau pcs." />
                    <x-input name="min_stock" id="baru-min" label="Batas minimum" optional inputmode="decimal" autocomplete="off"
                        help="Stok di bawah angka ini ditandai Menipis. Kosong sama dengan 0." />
                    <x-input name="initial_stock" id="baru-initial" label="Stok awal" optional inputmode="decimal" autocomplete="off"
                        help="Yang sudah ada sekarang. Dicatat sebagai stok masuk." />
                </div>
                <div class="mt-4">
                    <x-button type="submit" loadingText="Menyimpan...">Simpan bahan</x-button>
                </div>
            </form>
        </details>

        <section aria-labelledby="judul-daftar" class="mt-6">
            <h2 id="judul-daftar" class="sr-only">Daftar bahan</h2>

            @if (count($rows) === 0)
                @if ($filter === 'menipis')
                    <x-empty-state icon="check-circle" title="Tidak ada bahan di bawah batas minimum." text="Semua bahan masih di atas batas minimumnya.">
                        <x-button :href="route('pemilik.stok')" variant="secondary">Lihat semua bahan</x-button>
                    </x-empty-state>
                @else
                    <x-empty-state icon="package" title="Belum ada bahan." text="Tambahkan bahan lewat Bahan baru, lalu atur takarannya di tiap layanan." />
                @endif
            @else
                @include('partials.stock-list', ['rows' => $rows, 'linked' => true, 'caption' => $filter === 'menipis' ? 'Bahan di bawah batas minimum' : 'Semua bahan'])
            @endif
        </section>
    </div>
</x-layouts.staff>
