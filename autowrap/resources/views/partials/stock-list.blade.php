{{--
  Daftar bahan (S16 Pemilik dan daftar peringatan Kasir): tabel dari 768px, daftar dua tingkat di bawahnya. Keduanya dirender
  server dari data yang sama; CSS memilih salah satu. Status selalu berupa ikon dan teks (Cukup, Menipis, Minus), tidak hanya warna.
  Variabel: $rows (StockPresenter::row), $caption (string), $linked (bool, bawaan false: nama menaut ke halaman bahan dan
  ada tombol "Stok masuk"; hanya Pemilik).
--}}
@php
    $linked = $linked ?? false;
    $tones = ['cukup' => ['success', 'check-circle'], 'menipis' => ['warning', 'alert-triangle'], 'minus' => ['danger', 'alert-triangle']];
@endphp

<div class="hidden md:block">
    <table class="w-full border-collapse text-table">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead class="bg-primary-900 text-left text-white">
            <tr>
                <th scope="col" class="rounded-tl-control py-2.5 pl-4 pr-2 font-semibold">Bahan</th>
                <th scope="col" class="px-2 py-2.5 text-right font-semibold">Stok</th>
                <th scope="col" class="px-2 py-2.5 text-right font-semibold">Batas minimum</th>
                @if ($linked)
                    <th scope="col" class="px-2 py-2.5 text-right font-semibold">Dipakai di</th>
                @endif
                <th scope="col" @class(['px-2 py-2.5 font-semibold', 'rounded-tr-control' => ! $linked])>Status</th>
                @if ($linked)
                    <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-4 text-right font-semibold">Aksi</th>
                @endif
            </tr>
        </thead>
        <tbody class="divide-y divide-line">
            @foreach ($rows as $row)
                @php [$tone, $icon] = $tones[$row['status']]; @endphp
                <tr class="bg-surface-raised align-top">
                    <th scope="row" class="py-3 pl-4 pr-2 text-left font-normal">
                        @if ($linked)
                            <a href="{{ route('pemilik.stok.show', $row['id']) }}" class="touch -my-2.5 inline-flex items-center text-base font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $row['name'] }}</a>
                        @else
                            <span class="text-base font-semibold text-ink">{{ $row['name'] }}</span>
                        @endif
                    </th>
                    <td class="tnum px-2 py-3 text-right">{{ $row['stock_label'] }}</td>
                    <td class="tnum px-2 py-3 text-right text-ink-2">{{ $row['min_label'] }}</td>
                    @if ($linked)
                        <td class="tnum px-2 py-3 text-right text-ink-2">{{ $row['services'] > 0 ? $row['services'].' layanan' : 'Belum dipakai' }}</td>
                    @endif
                    <td class="px-2 py-3">
                        <x-status-label :tone="$tone" :icon="$icon">{{ $row['status_label'] }}</x-status-label>
                        @if ($row['shortfall'])
                            <span class="tnum mt-1 block text-ink-2">Kurang {{ $row['shortfall'] }}</span>
                        @endif
                    </td>
                    @if ($linked)
                        <td class="py-0.5 pl-2 pr-4 text-right">
                            <x-button variant="secondary" :href="route('pemilik.stok.show', $row['id']).'#stok-masuk'">Stok masuk<span class="sr-only"> {{ $row['name'] }}</span></x-button>
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<ul class="divide-y divide-line rounded-card border border-line bg-surface-raised md:hidden" aria-label="{{ $caption }}">
    @foreach ($rows as $row)
        @php [$tone, $icon] = $tones[$row['status']]; @endphp
        <li class="p-4">
            <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                @if ($linked)
                    <a href="{{ route('pemilik.stok.show', $row['id']) }}" class="touch inline-flex min-w-0 items-center text-base font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $row['name'] }}</a>
                @else
                    <p class="min-w-0 text-base font-semibold text-ink">{{ $row['name'] }}</p>
                @endif
                <x-status-label :tone="$tone" :icon="$icon">{{ $row['status_label'] }}</x-status-label>
            </div>
            <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                <div>
                    <dt class="text-ink-2">Stok</dt>
                    <dd class="tnum font-semibold text-ink">{{ $row['stock_label'] }}</dd>
                </div>
                <div>
                    <dt class="text-ink-2">Batas minimum</dt>
                    <dd class="tnum font-semibold text-ink">{{ $row['min_label'] }}</dd>
                </div>
                @if ($row['shortfall'])
                    <div>
                        <dt class="text-ink-2">Kurang</dt>
                        <dd class="tnum font-semibold text-ink">{{ $row['shortfall'] }}</dd>
                    </div>
                @endif
                @if ($linked)
                    <div>
                        <dt class="text-ink-2">Dipakai di</dt>
                        <dd class="font-semibold text-ink">{{ $row['services'] > 0 ? $row['services'].' layanan' : 'Belum dipakai' }}</dd>
                    </div>
                @endif
            </dl>
            @if ($linked)
                <div class="mt-3">
                    <x-button variant="secondary" :href="route('pemilik.stok.show', $row['id']).'#stok-masuk'" class="w-full sm:w-auto">Stok masuk<span class="sr-only"> {{ $row['name'] }}</span></x-button>
                </div>
            @endif
        </li>
    @endforeach
</ul>
