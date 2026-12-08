{{--
  Isi papan antrean S6: tabel dari 1024px, daftar baris dua tingkat di bawahnya. Dua tampilan dari DOM yang sama-sama
  dirender server; CSS memilih salah satu, jadi tidak ada state yang hilang saat layar diputar (RS-13).
  Bagian inilah yang diganti polling (QueueBoardController::data); ringkasan dan menu ⋯ ada di luarnya.
  Variabel: $rows (QueueRowPresenter), $flashRow (id baris yang baru berubah, atau null), $walkIn (info walk-in).
--}}
@if (count($rows) === 0)
    <x-empty-state icon="list" title="Belum ada pesanan hari ini." text="Pesanan online dan walk-in hari ini muncul di sini.">
        @if (! $walkIn['closed'] && ! $walkIn['ended'])
            <x-button data-js-only data-focus-key="empty-walkin" x-on:click="$dispatch('open-dialog', 'walk-in')">+ Walk-in</x-button>
            <x-button data-nojs-only href="#walk-in">+ Walk-in</x-button>
        @else
            <p class="text-base text-ink-2">{{ $walkIn['closed'] ? 'Bengkel tutup hari ini.' : 'Jam operasional hari ini sudah selesai.' }}</p>
        @endif
    </x-empty-state>
@else
    {{-- Tabel, dari 1024px. Di 1024-1279px kolom Estimasi dilipat ke sel Jam agar tabel muat di samping bilah menu. --}}
    <div class="hidden lg:block">
        <table class="w-full border-collapse text-table">
            <caption class="sr-only">Antrean hari ini, diurutkan menurut jam mulai</caption>
            <thead class="bg-primary-900 text-left text-white">
                <tr>
                    <th scope="col" class="rounded-tl-control py-2.5 pl-5 pr-2 font-semibold">Jam</th>
                    <th scope="col" class="px-2 py-2.5 font-semibold">Plat dan layanan</th>
                    <th scope="col" class="px-2 py-2.5 font-semibold">Area</th>
                    <th scope="col" class="px-2 py-2.5 font-semibold">Teknisi</th>
                    <th scope="col" class="hidden px-2 py-2.5 font-semibold xl:table-cell">Estimasi</th>
                    <th scope="col" class="px-2 py-2.5 font-semibold">Tahap</th>
                    <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-4 text-right font-semibold">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($rows as $row)
                    @php
                        $edge = $row['late'] ? 'border-stage-terlambat' : 'border-transparent';
                        $isFlash = $flashRow !== null && (int) $flashRow === $row['id'];
                    @endphp
                    <tr id="baris-{{ $row['id'] }}" data-row data-stage="{{ $row['stage'] }}" data-late="{{ $row['late'] ? '1' : '0' }}"
                        @class(['bg-surface-raised align-top', 'animate-stage-flash' => $isFlash])>
                        <td class="border-l-4 py-3 pl-4 pr-2 {{ $edge }}">
                            <span class="tnum text-base font-semibold text-ink">{{ $row['start'] }}</span>
                            <span class="tnum block text-ink-2 xl:hidden">s.d. {{ $row['end'] }}</span>
                        </td>
                        <th scope="row" class="px-2 py-3 text-left font-normal">
                            <x-plate :number="$row['plate']" />
                            <span class="mt-1 block text-ink">{{ $row['service'] }} <span class="text-ink-2">· {{ $row['size'] }}</span></span>
                        </th>
                        <td class="px-2 py-3 font-mono font-medium text-ink">{{ $row['area'] }}</td>
                        <td class="px-2 py-3">@include('kasir.partials.technician-cell', ['row' => $row, 'key' => 't'])</td>
                        <td class="tnum hidden px-2 py-3 text-ink-2 xl:table-cell">{{ $row['end'] }}</td>
                        <td class="px-2 py-3">
                            <div class="flex flex-col items-start gap-1">
                                <x-stage-badge :stage="$row['stage']" compact />
                                @if ($row['late'])
                                    <x-late-badge />
                                @endif
                            </div>
                        </td>
                        <td class="py-3 pl-2 pr-4">
                            <div class="flex flex-col items-end gap-2">
                                <div class="flex flex-wrap items-start justify-end gap-2">
                                    @if ($row['advance_label'])
                                        @include('kasir.partials.advance-form', ['row' => $row, 'key' => 't'])
                                    @endif
                                    @include('kasir.partials.rollback-button', ['row' => $row, 'key' => 't'])
                                    @include('kasir.partials.row-menu', ['row' => $row, 'key' => 't'])
                                </div>
                                @include('kasir.partials.whatsapp', ['row' => $row, 'key' => 't'])
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Daftar baris dua tingkat, di bawah 1024px: plat + tahap, lalu jam, area, teknisi; aksi utama dan menu ⋯ di bawahnya. --}}
    <ul class="divide-y divide-line overflow-hidden rounded-card border border-line bg-surface-raised lg:hidden" aria-label="Antrean hari ini">
        @foreach ($rows as $row)
            @php
                $edge = $row['late'] ? 'border-stage-terlambat' : 'border-transparent';
                $isFlash = $flashRow !== null && (int) $flashRow === $row['id'];
            @endphp
            <li id="baris-{{ $row['id'] }}-l" data-row data-stage="{{ $row['stage'] }}" data-late="{{ $row['late'] ? '1' : '0' }}"
                @class(['border-l-4 px-3 py-3', $edge, 'animate-stage-flash' => $isFlash])>
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <x-plate :number="$row['plate']" />
                        <p class="mt-1 truncate text-ink">{{ $row['service'] }} <span class="text-ink-2">· {{ $row['size'] }}</span></p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <x-stage-badge :stage="$row['stage']" compact />
                        @if ($row['late'])
                            <x-late-badge />
                        @endif
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-2">
                    <span class="tnum font-semibold text-ink">{{ $row['start'] }}-{{ $row['end'] }}</span>
                    <span>Area <span class="font-mono font-medium text-ink">{{ $row['area'] }}</span></span>
                    <span class="inline-flex items-center gap-1">Teknisi @include('kasir.partials.technician-cell', ['row' => $row, 'key' => 'l'])</span>
                </div>
                <div class="mt-3 flex items-center gap-2">
                    @if ($row['advance_label'])
                        @include('kasir.partials.advance-form', ['row' => $row, 'key' => 'l'])
                    @else
                        <span class="flex-1 text-sm text-ink-2">Tidak ada tahap berikutnya.</span>
                    @endif
                    @include('kasir.partials.rollback-button', ['row' => $row, 'key' => 'l'])
                    @include('kasir.partials.row-menu', ['row' => $row, 'key' => 'l'])
                </div>
                @if ($row['wa'] !== null)
                    <div class="mt-3 border-t border-line pt-3">
                        @include('kasir.partials.whatsapp', ['row' => $row, 'key' => 'l'])
                    </div>
                @endif
            </li>
        @endforeach
    </ul>

@endif
