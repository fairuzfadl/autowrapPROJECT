{{--
  Stok menipis (Kasir, FR-19.2): hanya dibaca. Kasir melihat bahan yang di bawah batas minimum supaya bisa menyampaikannya
  ke Pemilik; menambah stok dan mengubah bahan ada di S16 (Pemilik). Daftar kosong berarti semua bahan di atas batas minimum.
  Variabel: $rows (StockPresenter::row), $userName.
--}}
<x-layouts.staff title="Stok menipis" role="kasir" active="stok">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold sm:text-3xl">Stok menipis</h1>
        <p class="mt-1 max-w-prose text-base text-ink-2">Bahan yang stoknya di bawah batas minimum. Pemilik yang mencatat stok masuk dan mengubah bahan.</p>

        <div class="mt-4">
            @if (count($rows) === 0)
                <x-empty-state icon="check-circle" title="Tidak ada bahan di bawah batas minimum." text="Semua bahan masih di atas batas minimumnya." />
            @else
                <p class="mb-3 text-sm text-ink-2" role="status">{{ count($rows) }} bahan perlu diisi ulang. Yang paling kurang di atas.</p>
                @include('partials.stock-list', ['rows' => $rows, 'linked' => false, 'caption' => 'Bahan di bawah batas minimum'])
            @endif
        </div>
    </div>
</x-layouts.staff>
