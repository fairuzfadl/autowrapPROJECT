{{--
  S8 Laporan Operasional (FR-19.2, FR-20, FR-21, UC-16; mockup SDD Gambar 5.8): tab Harian/Bulanan dengan pemilih, angka utama,
  grafik batang pendapatan per hari, peringatan stok, rincian per layanan dan per tahap, serta unduhan Excel dan CSV.
  Semua formulir dan tautan GET, jadi jalan tanpa JS. Grafik berupa CSS (tanpa pustaka): pembaca layar mendapat ringkasan
  teks dan tabel data di bawahnya (A11Y-18), pengguna HP menggulir grafik bulanan di dalam wadahnya.
  Periode kosong menampilkan kalimat "Belum ada transaksi pada periode ini." sebagai ganti deretan angka nol.
  Variabel: $report (Report), $state (ReportPeriodState), $today, $problems, $bars, $chartSummary, $stages, $tabs, $userName.
--}}
@use('App\Enums\ReportPeriod')
@use('Illuminate\Support\Str')

@php
    $isDaily = $report->period === ReportPeriod::Harian;
    $messages = array_values(array_unique([...$problems, ...$errors->all()]));
    $monthNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
    $download = fn (string $format): string => route('pemilik.laporan.unduh', $state->query() + ['format' => $format]);
    $isCurrent = $state->query() === $state->current($today);
    $stepLabels = $isDaily ? ['Hari sebelumnya', 'Hari berikutnya', 'Hari ini'] : ['Bulan sebelumnya', 'Bulan berikutnya', 'Bulan ini'];
    $lowStock = $report->lowStock;
    $totalCars = array_sum(array_column($report->series, 'cars'));
    $totalRevenue = array_sum(array_column($report->series, 'revenue'));
@endphp

<x-layouts.staff title="Laporan Operasional" role="pemilik" active="laporan">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-xl">
        <header class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
            <div>
                <h1 class="text-2xl font-bold sm:text-3xl">Laporan Operasional</h1>
                <p class="mt-1 text-lg text-ink-2">{{ $report->periodLabel }}</p>
            </div>

            <div class="w-full sm:w-auto">
                <div class="grid grid-cols-2 gap-2 sm:flex">
                    @if ($report->isEmpty())
                        <x-button disabled aria-describedby="alasan-unduh"><x-icon name="download" />Unduh Excel</x-button>
                        <x-button variant="secondary" disabled aria-describedby="alasan-unduh"><x-icon name="download" />Unduh CSV</x-button>
                    @else
                        <x-button :href="$download('xlsx')"><x-icon name="download" />Unduh Excel</x-button>
                        <x-button :href="$download('csv')" variant="secondary"><x-icon name="download" />Unduh CSV</x-button>
                    @endif
                </div>
                @if ($report->isEmpty())
                    <p id="alasan-unduh" class="mt-2 max-w-xs text-sm text-ink-2 sm:text-right">Tidak ada data pada periode ini, jadi belum ada yang bisa diunduh.</p>
                @endif
            </div>
        </header>

        {{-- Pemilih periode: dua tab, lalu pemilih tanggal atau bulan. Semuanya GET. --}}
        <div class="mt-4 flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-end lg:justify-between">
            <nav aria-label="Jenis periode laporan" class="flex gap-2">
                @foreach ([ReportPeriod::Harian, ReportPeriod::Bulanan] as $tab)
                    @php $active = $tab === $report->period; @endphp
                    <a href="{{ route('pemilik.laporan', $tabs[$tab->value]) }}"
                        @if ($active) aria-current="page" @endif
                        @class([
                            'touch inline-flex min-w-24 items-center justify-center rounded-control border px-4 py-2 text-base transition-colors duration-fast',
                            'border-action bg-primary-50 font-bold text-action-hover' => $active,
                            'border-control bg-surface-raised font-semibold text-ink hover:bg-surface-sunken' => ! $active,
                        ])>{{ $tab->label() }}</a>
                @endforeach
            </nav>

            <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
                <form method="GET" action="{{ route('pemilik.laporan') }}" class="flex flex-wrap items-end gap-2" novalidate>
                    <input type="hidden" name="periode" value="{{ $report->period->value }}">
                    @if ($isDaily)
                        <div>
                            <label for="tanggal" class="mb-1.5 block font-semibold text-ink">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal" value="{{ $state->date }}" min="2000-01-01" max="2100-12-31"
                                class="touch block rounded-control border border-control bg-surface-raised px-3 py-2 text-base text-ink">
                        </div>
                    @else
                        <div>
                            <label for="bulan" class="mb-1.5 block font-semibold text-ink">Bulan</label>
                            <div class="relative">
                                <select id="bulan" name="bulan" class="touch block w-40 appearance-none rounded-control border border-control bg-surface-raised py-2 pl-3 pr-10 text-base text-ink">
                                    @foreach ($monthNames as $number => $name)
                                        <option value="{{ $number }}" @selected((int) $state->month === $number)>{{ $name }}</option>
                                    @endforeach
                                </select>
                                <x-icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-ink-2" />
                            </div>
                        </div>
                        <div>
                            <label for="tahun" class="mb-1.5 block font-semibold text-ink">Tahun</label>
                            <div class="relative">
                                <select id="tahun" name="tahun" class="touch block w-28 appearance-none rounded-control border border-control bg-surface-raised py-2 pl-3 pr-10 text-base text-ink">
                                    @foreach ($state->years($today) as $year)
                                        <option value="{{ $year }}" @selected((int) $state->year === $year)>{{ $year }}</option>
                                    @endforeach
                                </select>
                                <x-icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-ink-2" />
                            </div>
                        </div>
                    @endif
                    <x-button type="submit" variant="secondary">Tampilkan</x-button>
                </form>

                <div class="flex flex-wrap items-center gap-1" role="group" aria-label="Pindah periode">
                    <a href="{{ route('pemilik.laporan', $state->step(-1)) }}" class="touch inline-flex items-center gap-1.5 rounded-control px-3 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">
                        <x-icon name="arrow-left" class="size-4 shrink-0" />{{ $stepLabels[0] }}
                    </a>
                    <a href="{{ route('pemilik.laporan', $state->step(1)) }}" class="touch inline-flex items-center gap-1.5 rounded-control px-3 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">
                        {{ $stepLabels[1] }}<x-icon name="arrow-left" class="size-4 shrink-0 rotate-180" />
                    </a>
                    @unless ($isCurrent)
                        <a href="{{ route('pemilik.laporan', $state->current($today)) }}" class="touch inline-flex items-center rounded-control px-3 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">{{ $stepLabels[2] }}</a>
                    @endunless
                </div>
            </div>
        </div>

        @if ($messages !== [])
            <x-alert variant="danger" title="Laporan tidak bisa ditampilkan sesuai permintaan" class="mt-4">
                <ul class="list-inside list-disc">
                    @foreach ($messages as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                <p class="mt-1">Yang tampil sekarang adalah {{ $isDaily ? 'laporan hari ini' : 'laporan bulan ini' }}.</p>
            </x-alert>
        @endif

        @if ($report->isEmpty())
            <x-empty-state class="mt-4" icon="chart" :title="$report->emptyMessage()"
                text="Laporan terisi setelah ada pesanan terjadwal atau nota yang lunas pada periode ini.">
                @unless ($isCurrent)
                    <x-button :href="route('pemilik.laporan', $state->current($today))" variant="secondary">Lihat {{ Str::lower($stepLabels[2]) }}</x-button>
                @endunless
            </x-empty-state>
        @else
            {{-- Angka utama: tiap angka menyebut periodenya. --}}
            <dl class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1.5fr)_repeat(3,minmax(0,1fr))]">
                <div class="rounded-card border border-line bg-surface-raised p-4">
                    <dt class="text-sm font-semibold text-ink-2">Total pendapatan</dt>
                    <dd class="mt-1 break-words text-3xl font-bold leading-tight"><x-money :amount="$report->revenue" /></dd>
                    <dd class="mt-1 text-sm text-ink-2">Nota lunas, {{ $report->periodLabel }}</dd>
                </div>
                <div class="rounded-card border border-line bg-surface-raised p-4">
                    <dt class="text-sm font-semibold text-ink-2">Nota lunas</dt>
                    <dd class="tnum mt-1 text-3xl font-bold leading-tight">{{ $report->paidInvoices }}</dd>
                    <dd class="mt-1 text-sm text-ink-2">{{ $report->periodLabel }}</dd>
                </div>
                <div class="rounded-card border border-line bg-surface-raised p-4">
                    <dt class="text-sm font-semibold text-ink-2">Jumlah mobil</dt>
                    <dd class="tnum mt-1 text-3xl font-bold leading-tight">{{ $report->carCount }}</dd>
                    <dd class="mt-1 text-sm text-ink-2">Selesai atau diambil, {{ $report->periodLabel }}</dd>
                </div>
                <div class="rounded-card border border-line bg-surface-raised p-4">
                    <dt class="text-sm font-semibold text-ink-2">Layanan terlaris</dt>
                    @if ($report->topService)
                        <dd class="mt-1 text-2xl font-bold leading-tight">{{ $report->topServiceName() }}</dd>
                        <dd class="mt-1 text-sm text-ink-2"><span class="tnum">{{ $report->topService['cars'] }}</span> mobil, <x-money :amount="$report->topService['revenue']" /></dd>
                    @else
                        <dd class="mt-1 text-2xl font-bold leading-tight text-ink-2">Belum ada</dd>
                        <dd class="mt-1 text-sm text-ink-2">Belum ada mobil selesai pada periode ini.</dd>
                    @endif
                </div>
            </dl>
        @endif

        <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            @unless ($report->isEmpty())
                <section aria-labelledby="judul-grafik" class="min-w-0 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                    <h2 id="judul-grafik" class="text-lg font-bold">Pendapatan per hari</h2>
                    <p class="text-sm text-ink-2">{{ Str::after($report->seriesTitle, 'Pendapatan per hari, ') }}</p>

                    <div class="mt-4 overflow-x-auto" tabindex="0" role="group" aria-label="Grafik batang pendapatan per hari. Gulir ke samping bila tidak muat.">
                        <div role="img" aria-label="{{ $chartSummary }}" @class(['pt-7' => $isDaily, 'pt-16' => ! $isDaily])>
                            <ol class="report-bars {{ $isDaily ? '[--col:3rem]' : '[--col:1.5rem]' }}" style="--cols: {{ count($bars) }}">
                                @foreach ($bars as $bar)
                                    <li class="flex h-52 flex-col items-center justify-end border-b border-control sm:h-60">
                                        @if ($bar['compact'])
                                            <span @class(['tnum text-xs font-semibold text-ink', '[writing-mode:vertical-rl] rotate-180 pb-1' => ! $isDaily, 'pb-1' => $isDaily])>{{ $bar['compact'] }}</span>
                                        @endif
                                        <span @class([
                                            'block w-full rounded-t-control',
                                            'mx-1 max-w-[2.5rem]' => $isDaily,
                                            'max-w-[1.25rem]' => ! $isDaily,
                                            'bg-primary-900' => $bar['selected'],
                                            'bg-primary-600' => ! $bar['selected'],
                                        ]) style="height: {{ $bar['height'] }}%"></span>
                                    </li>
                                @endforeach
                                @foreach ($bars as $bar)
                                    <li @class([
                                        'pt-1 text-center text-xs',
                                        'font-bold text-ink' => $bar['selected'],
                                        'text-ink-2' => ! $bar['selected'],
                                    ])>
                                        @if ($isDaily)
                                            {{ $bar['label'] }}<span class="tnum block">{{ $bar['day'] }}</span>
                                        @else
                                            <span class="tnum">{{ $bar['label'] }}</span>
                                        @endif
                                        @if ($bar['selected'])<span class="mx-auto mt-0.5 block h-1 w-5 rounded-control bg-primary-900"></span>@endif
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    </div>
                    <p class="mt-2 text-sm text-ink-2">
                        Label batang dalam rupiah: jt = juta, rb = ribu.
                        @if ($isDaily) Hari yang dipilih diberi garis bawah. @endif
                    </p>

                    <details class="mt-3 rounded-control border border-line">
                        <summary class="touch flex cursor-pointer items-center px-3 font-semibold text-action hover:text-action-hover">Lihat tabel pendapatan per hari</summary>
                        <div class="overflow-x-auto px-3 pb-3">
                            <table class="w-full border-collapse text-table">
                                <caption class="sr-only">{{ $report->seriesTitle }}</caption>
                                <thead class="bg-primary-900 text-left text-white">
                                    <tr>
                                        <th scope="col" class="rounded-tl-control py-2.5 pl-3 pr-2 font-semibold">Tanggal</th>
                                        <th scope="col" class="px-2 py-2.5 text-right font-semibold">Mobil</th>
                                        <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-3 text-right font-semibold">Pendapatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($bars as $bar)
                                        <tr @class(['bg-primary-50' => $bar['selected']]) @if ($bar['selected']) aria-current="date" @endif>
                                            <th scope="row" class="py-2 pl-3 pr-2 text-left font-normal">{{ $bar['full_label'] }}@if ($bar['selected']) <span class="font-semibold">(dipilih)</span>@endif</th>
                                            <td class="tnum px-2 py-2 text-right">{{ $bar['cars'] }}</td>
                                            <td class="py-2 pl-2 pr-3 text-right"><x-money :amount="$bar['revenue']" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="border-t-2 border-control font-semibold">
                                    <tr>
                                        <th scope="row" class="py-2 pl-3 pr-2 text-left">Total {{ $isDaily ? 'pekan' : 'bulan' }}</th>
                                        <td class="tnum px-2 py-2 text-right">{{ $totalCars }}</td>
                                        <td class="py-2 pl-2 pr-3 text-right"><x-money :amount="$totalRevenue" /></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </details>
                </section>
            @endunless

            <section aria-labelledby="judul-stok" @class(['min-w-0 rounded-card border border-line bg-surface-raised p-4 sm:p-5', 'xl:col-span-2' => $report->isEmpty()])>
                <h2 id="judul-stok" class="text-lg font-bold">Peringatan stok</h2>
                @if ($lowStock === [])
                    <p class="mt-3 flex items-center gap-2 text-base text-ink-2">
                        <x-icon name="check-circle" class="size-5 shrink-0 text-success" />
                        Tidak ada bahan di bawah batas minimum.
                    </p>
                @else
                    <p class="mt-0.5 text-sm text-ink-2">Stok sekarang dibanding batas minimum. Yang paling kurang di atas.</p>
                    <ul class="mt-2 divide-y divide-line">
                        @foreach ($lowStock as $material)
                            <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2">
                                <a href="{{ route('pemilik.stok.show', $material['material_id']) }}" class="touch inline-flex min-w-0 items-center font-semibold text-action underline-offset-2 hover:text-action-hover hover:underline">{{ $material['name'] }}</a>
                                <x-status-label :tone="$material['is_negative'] ? 'danger' : 'warning'" icon="alert-triangle">
                                    <span class="tnum" aria-hidden="true">{{ $material['is_negative'] ? 'Minus ' : '' }}{{ $material['ratio_label'] }} {{ $material['unit'] }}</span>
                                    <span class="sr-only">{{ $material['is_negative'] ? 'Stok minus, ' : 'Stok menipis, ' }}{{ $material['stock_label'] }} {{ $material['unit'] }} dari batas minimum {{ $material['min_label'] }} {{ $material['unit'] }}</span>
                                </x-status-label>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ route('pemilik.stok') }}" class="touch mt-1 inline-flex items-center font-semibold text-action hover:text-action-hover">Buka stok bahan</a>
                @endif
            </section>
        </div>

        @unless ($report->isEmpty())
            <div class="mt-6 grid gap-6 xl:grid-cols-2">
                <section aria-labelledby="judul-layanan" class="min-w-0 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                    <h2 id="judul-layanan" class="text-lg font-bold">Rincian per layanan</h2>
                    <p class="text-sm text-ink-2">{{ $report->periodLabel }}</p>
                    @if ($report->services === [])
                        <p class="mt-3 text-base text-ink-2">Belum ada mobil atau pembayaran pada periode ini.</p>
                    @else
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full border-collapse text-table">
                                <caption class="sr-only">Mobil dan pendapatan per layanan, {{ $report->periodLabel }}</caption>
                                <thead class="bg-primary-900 text-left text-white">
                                    <tr>
                                        <th scope="col" class="rounded-tl-control py-2.5 pl-3 pr-2 font-semibold">Layanan</th>
                                        <th scope="col" class="px-2 py-2.5 text-right font-semibold">Mobil</th>
                                        <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-3 text-right font-semibold">Pendapatan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($report->services as $service)
                                        <tr>
                                            <th scope="row" class="py-2 pl-3 pr-2 text-left font-normal">{{ $service['name'] }}</th>
                                            <td class="tnum px-2 py-2 text-right">{{ $service['cars'] }}</td>
                                            <td class="py-2 pl-2 pr-3 text-right"><x-money :amount="$service['revenue']" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="border-t-2 border-control font-semibold">
                                    <tr>
                                        <th scope="row" class="py-2 pl-3 pr-2 text-left">Total</th>
                                        <td class="tnum px-2 py-2 text-right">{{ $report->carCount }}</td>
                                        <td class="py-2 pl-2 pr-3 text-right"><x-money :amount="$report->revenue" /></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                </section>

                <section aria-labelledby="judul-tahap" class="min-w-0 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                    <h2 id="judul-tahap" class="text-lg font-bold">Pesanan per tahap</h2>
                    <p class="text-sm text-ink-2">Pesanan yang jadwalnya jatuh pada {{ $report->periodLabel }}</p>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full border-collapse text-table">
                            <caption class="sr-only">Jumlah pesanan per tahap, {{ $report->periodLabel }}</caption>
                            <thead class="bg-primary-900 text-left text-white">
                                <tr>
                                    <th scope="col" class="rounded-tl-control py-2.5 pl-3 pr-2 font-semibold">Tahap</th>
                                    <th scope="col" class="rounded-tr-control py-2.5 pl-2 pr-3 text-right font-semibold">Pesanan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($stages as $stage)
                                    <tr>
                                        <th scope="row" class="py-2 pl-3 pr-2 text-left font-normal"><x-stage-badge :stage="$stage['stage']" /></th>
                                        <td class="tnum py-2 pl-2 pr-3 text-right">{{ $stage['count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="border-t-2 border-control font-semibold">
                                <tr>
                                    <th scope="row" class="py-2 pl-3 pr-2 text-left">Total</th>
                                    <td class="tnum py-2 pl-2 pr-3 text-right">{{ array_sum($report->stageCounts) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            </div>

            <section aria-labelledby="judul-cara" class="mt-6 max-w-prose">
                <h2 id="judul-cara" class="text-base font-bold">Cara menghitung</h2>
                <ul class="mt-1 list-inside list-disc space-y-1 text-sm text-ink-2">
                    @foreach ($report->notes as $note)
                        <li>{{ $note }}</li>
                    @endforeach
                </ul>
            </section>
        @endunless
    </div>
</x-layouts.staff>
