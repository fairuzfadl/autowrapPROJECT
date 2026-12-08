{{--
  S16 Bahan (FR-18, FR-19.1, UC-15): satu bahan dengan stok masuk, riwayat, ubah nama atau batas minimum, dan hapus. Saldo tidak
  bisa disunting langsung: hanya Stok masuk dan pemakaian pesanan yang mengubahnya, jadi riwayat selalu menjelaskan saldo.
  Hapus hanya untuk bahan yang belum pernah dipakai; bila belum boleh, alasannya tampil sebagai teks di samping tombol nonaktif.
  Tanpa JS dialog hapus tampil sebagai bagian halaman (data-nojs-show). Setiap formulir punya kolom bernama sendiri.
  Variabel: $material (StockPresenter::row), $history (StockPresenter::movement), $historyLimit, $historyFull, $deletionBlock, $userName.
--}}
@php
    [$tone, $icon] = ['cukup' => ['success', 'check-circle'], 'menipis' => ['warning', 'alert-triangle'], 'minus' => ['danger', 'alert-triangle']][$material['status']];
@endphp

<x-layouts.staff :title="$material['name'].' - Stok bahan'" role="pemilik" active="stok">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <a href="{{ route('pemilik.stok') }}" class="touch -ml-2 inline-flex items-center gap-1.5 rounded-control px-2 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">
            <x-icon name="arrow-left" class="size-4 shrink-0" />Stok bahan
        </a>

        <header class="mt-1 flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
            <h1 class="min-w-0 text-2xl font-bold sm:text-3xl">{{ $material['name'] }}</h1>
            <x-status-label :tone="$tone" :icon="$icon" class="mt-1">{{ $material['status_label'] }}</x-status-label>
        </header>

        <dl class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div class="rounded-card border border-line bg-surface-raised p-4">
                <dt class="text-sm font-semibold text-ink-2">Stok sekarang</dt>
                <dd class="tnum mt-1 text-2xl font-bold leading-tight">{{ $material['stock_label'] }}</dd>
                @if ($material['shortfall'])
                    <dd class="tnum mt-1 text-sm text-ink-2">Kurang {{ $material['shortfall'] }} dari batas minimum</dd>
                @endif
            </div>
            <div class="rounded-card border border-line bg-surface-raised p-4">
                <dt class="text-sm font-semibold text-ink-2">Batas minimum</dt>
                <dd class="tnum mt-1 text-2xl font-bold leading-tight">{{ $material['min_label'] }}</dd>
            </div>
            <div class="col-span-2 rounded-card border border-line bg-surface-raised p-4 sm:col-span-1">
                <dt class="text-sm font-semibold text-ink-2">Dipakai di</dt>
                <dd class="mt-1 text-2xl font-bold leading-tight">{{ $material['services'] > 0 ? $material['services'].' layanan' : 'Belum dipakai' }}</dd>
            </div>
        </dl>

        <div class="mt-4 space-y-3">
            @include('partials.flash', ['showErrors' => false])
        </div>

        <section id="stok-masuk" aria-labelledby="judul-masuk" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-masuk" class="text-lg font-bold">Stok masuk</h2>
            <p class="mt-0.5 text-sm text-ink-2">Catat bahan yang baru datang. Jumlahnya ditambahkan ke stok sekarang dan masuk ke riwayat.</p>
            @if ($errors->hasAny(['qty', 'note']))
                <x-alert variant="danger" title="Stok belum bertambah" class="mt-3">
                    <ul class="list-inside list-disc">
                        @foreach (array_unique($errors->all()) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </x-alert>
            @endif
            <form method="POST" action="{{ route('pemilik.stok.masuk', $material['id']) }}" novalidate class="mt-3">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="qty" :label="'Jumlah masuk ('.$material['unit'].')'" required inputmode="decimal" autocomplete="off"
                        help="Boleh pecahan dengan koma, mis. 2,5." />
                    <x-input name="note" label="Catatan" optional maxlength="255" autocomplete="off" help="Mis. pemasok atau nomor faktur." />
                </div>
                <div class="mt-4">
                    <x-button type="submit" loadingText="Menyimpan...">Tambah stok</x-button>
                </div>
            </form>
        </section>

        <section aria-labelledby="judul-riwayat" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-riwayat" class="text-lg font-bold">Riwayat stok</h2>
            @if ($history === [])
                <p class="mt-2 text-base text-ink-2">Belum ada pergerakan stok untuk bahan ini.</p>
            @else
                <p class="mt-0.5 text-sm text-ink-2">{{ $historyFull ? $historyLimit.' catatan terbaru' : 'Semua catatan' }}, yang terbaru di atas.</p>
                <div class="mt-3 overflow-x-auto" tabindex="0" role="region" aria-label="Riwayat stok {{ $material['name'] }}. Gulir ke samping bila tidak muat.">
                    <table class="w-full min-w-[34rem] border-collapse text-table">
                        <caption class="sr-only">Riwayat stok {{ $material['name'] }}</caption>
                        <thead class="bg-primary-900 text-left text-white">
                            <tr>
                                <th scope="col" class="rounded-tl-control py-2.5 pl-3 pr-2 font-semibold">Waktu</th>
                                <th scope="col" class="px-2 py-2.5 font-semibold">Jenis</th>
                                <th scope="col" class="px-2 py-2.5 text-right font-semibold">Jumlah</th>
                                <th scope="col" class="px-2 py-2.5 font-semibold">Oleh</th>
                                <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-3 font-semibold">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($history as $movement)
                                <tr class="align-top">
                                    <th scope="row" class="tnum whitespace-nowrap py-2 pl-3 pr-2 text-left font-normal">{{ $movement['time'] }}</th>
                                    <td class="px-2 py-2">
                                        {{ $movement['label'] }}
                                        @if ($movement['reversed'])
                                            <span class="block text-ink-2">Sudah dikembalikan</span>
                                        @endif
                                    </td>
                                    <td class="tnum whitespace-nowrap px-2 py-2 text-right font-semibold">{{ $movement['qty'] }}</td>
                                    <td class="px-2 py-2">{{ $movement['by'] }}</td>
                                    <td class="py-2 pl-2 pr-3 text-ink-2">{{ $movement['note'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section id="ubah-bahan" aria-labelledby="judul-ubah" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-ubah" class="text-lg font-bold">Ubah bahan</h2>
            <p class="mt-0.5 text-sm text-ink-2">Stok sekarang tidak bisa diubah di sini. Ia berubah lewat Stok masuk dan saat pesanan Selesai.</p>
            @if ($errors->hasAny(['name', 'unit', 'min_stock']))
                <x-alert variant="danger" title="Perubahan belum tersimpan" class="mt-3">
                    <ul class="list-inside list-disc">
                        @foreach (array_unique($errors->all()) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </x-alert>
            @endif
            <form method="POST" action="{{ route('pemilik.stok.update', $material['id']) }}" novalidate class="mt-3">
                @csrf
                @method('PATCH')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="name" label="Nama bahan" :value="$material['name']" required maxlength="100" autocomplete="off" />
                    <x-input name="unit" label="Satuan" :value="$material['unit']" required maxlength="20" autocomplete="off"
                        help="Mengganti satuan hanya mengganti labelnya. Jumlah tidak dikonversi." />
                    <x-input name="min_stock" label="Batas minimum" :value="$material['min_input']" inputmode="decimal" autocomplete="off"
                        help="Stok di bawah angka ini ditandai Menipis. Kosong sama dengan 0." />
                </div>
                <div class="mt-4">
                    <x-button type="submit" variant="secondary" loadingText="Menyimpan...">Simpan perubahan</x-button>
                </div>
            </form>
        </section>

        <section id="hapus-bahan" aria-labelledby="judul-hapus" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-hapus" class="text-lg font-bold">Hapus bahan</h2>
            @if ($deletionBlock)
                <p id="alasan-hapus" class="mt-2 max-w-prose text-base text-ink-2">{{ $deletionBlock }}</p>
                <div class="mt-3">
                    <x-button variant="danger-outline" disabled aria-describedby="alasan-hapus">Hapus bahan</x-button>
                </div>
            @else
                <p class="mt-2 max-w-prose text-base text-ink-2">Bahan ini belum pernah dipakai dan belum punya riwayat stok, jadi masih bisa dihapus.</p>
                <div class="mt-3">
                    <x-button variant="danger-outline" data-js-only x-on:click="$dispatch('open-dialog', 'konfirmasi-hapus-bahan')">Hapus bahan</x-button>
                </div>
                <x-confirm-dialog name="konfirmasi-hapus-bahan" :title="'Hapus bahan '.$material['name'].'?'"
                    :action="route('pemilik.stok.destroy', $material['id'])" method="DELETE" confirm="Ya, hapus bahan" loading="Menghapus...">
                    <p class="font-semibold">Tindakan ini tidak dapat dibatalkan.</p>
                    <p>Bahan {{ $material['name'] }} hilang dari daftar stok. Bahan yang sama bisa ditambahkan lagi lewat Bahan baru.</p>
                </x-confirm-dialog>
            @endif
        </section>
    </div>
</x-layouts.staff>
