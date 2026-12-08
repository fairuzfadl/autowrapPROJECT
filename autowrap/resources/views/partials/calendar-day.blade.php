{{--
  S9 tampilan hari: tabel jam x area. Baris = slot 30 menit, kolom = area kerja; pesanan menjadi satu sel yang membentang beberapa
  baris (rowspan) berisi plat, layanan, pelanggan, jam, teknisi, tahap, dan penanda Terlambat. Sel kosong tertulis "Kosong" untuk
  pembaca layar. Garis arsir di tepi kiri sel pesanan adalah penanda "terisi" yang sama dengan rel slot di S2 (`.hatch-full`).
  Tidak ada warna sebagai satu-satunya pembeda: tahap selalu berupa ikon dan teks. Di md ke atas wadah menggulir dengan kepala dan
  kolom jam menempel; di HP hanya satu area tampil (tautan ?area=) dan halaman yang menggulir.
  Variabel: $data (CalendarPresenter::day), $role (kasir | pemilik).
--}}
@if ($data['closed'])
    <x-alert variant="info" title="Bengkel tutup pada tanggal ini" class="mt-4">
        {{ $data['closedReason'] }}.@if ($data['rows'] !== []) Pesanan yang sudah ada tetap tampil di bawah.@endif
    </x-alert>
@endif

@if ($data['areas'] === [])
    <x-empty-state class="mt-4" icon="calendar" title="Belum ada area kerja yang aktif."
        text="Jadwal terisi setelah ada area kerja. Pemilik menambahkannya di Pengaturan." />
@elseif ($data['rows'] !== [])
    {{-- Pemilih area untuk HP: tautan biasa, jadi jalan tanpa JS. --}}
    <nav aria-label="Pilih area kerja" class="mt-4 md:hidden">
        <ul class="flex flex-wrap gap-2">
            @foreach ($data['areas'] as $area)
                <li>
                    <a href="{{ $area['url'] }}"
                        @if ($area['selected']) aria-current="true" @endif
                        @class([
                            'touch inline-flex items-center justify-center rounded-control border px-4 py-2 font-mono text-base transition-colors duration-fast',
                            'border-action bg-primary-50 font-bold text-action-hover' => $area['selected'],
                            'border-control bg-surface-raised font-medium text-ink hover:bg-surface-sunken' => ! $area['selected'],
                        ])>{{ $area['name'] }}@unless ($area['active'])<span class="sr-only"> (nonaktif)</span>@endunless</a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div x-data="calendarGrid" role="region" tabindex="0" aria-label="Jadwal {{ $data['label'] }} per area kerja"
        class="relative isolate mt-4 overflow-x-auto rounded-card border border-line bg-surface-raised md:max-h-[calc(100dvh-19rem)] md:min-h-[24rem] md:overflow-auto">
        <table class="w-full border-separate border-spacing-0 text-table">
            <caption class="sr-only">
                Jadwal {{ $data['label'] }}@if ($data['hours']), jam buka {{ $data['hours'] }}@endif.
                Setiap baris adalah satu slot 30 menit, setiap kolom satu area kerja. Pesanan menempati beberapa baris.
            </caption>
            <thead>
                <tr>
                    <th scope="col" class="sticky left-0 top-0 z-30 w-20 bg-primary-900 px-2 py-2.5 text-left font-semibold text-white">Jam</th>
                    @foreach ($data['areas'] as $area)
                        <th scope="col" @class([
                            'sticky top-0 z-20 bg-primary-900 px-3 py-2.5 text-left font-semibold text-white md:min-w-36',
                            'max-md:hidden' => ! $area['selected'],
                        ])>
                            <span class="font-mono text-base">{{ $area['name'] }}</span>
                            <span class="tnum block text-sm font-normal">
                                @if ($area['bookings'] === 0) Tidak ada pesanan @else {{ $area['bookings'] }} pesanan, {{ $area['occupied'] }}/{{ $area['total'] }} slot @endif
                            </span>
                            @unless ($area['active'])
                                <span class="block text-sm font-normal">Nonaktif</span>
                            @endunless
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($data['rows'] as $row)
                    @php $dim = $row['past'] || $row['outside']; @endphp
                    <tr @if ($row['now']) data-now @endif class="h-12">
                        <th scope="row" @if ($row['now']) aria-current="time" @endif @class([
                            'sticky left-0 z-10 w-20 border-b border-r border-line px-2 py-1.5 text-left align-top',
                            'bg-primary-50 text-action-hover' => $row['now'],
                            'bg-surface-sunken text-ink-2' => ! $row['now'] && $dim,
                            'bg-surface-raised text-ink' => ! $row['now'] && ! $dim,
                        ])>
                            <span class="tnum font-mono text-sm font-medium">{{ $row['label'] }}</span>
                            @if ($row['now'])
                                <span class="block text-xs font-bold">Sekarang</span>
                            @endif
                        </th>
                        @foreach ($row['cells'] as $position => $cell)
                            @php $hide = $data['areas'][$position]['selected'] ? '' : 'max-md:hidden'; @endphp
                            @if ($cell['kind'] === 'free')
                                <td @class(['border-b border-r border-line', $hide => $hide !== '', 'bg-surface-sunken' => $dim, 'bg-surface-raised' => ! $dim])>
                                    <span class="sr-only">Kosong{{ $cell['outside'] ? ', di luar jam buka' : ($cell['past'] ? ', sudah lewat' : '') }}</span>
                                </td>
                            @elseif ($cell['kind'] === 'block')
                                <td rowspan="{{ $cell['span'] }}" @class([
                                    'relative min-w-0 border-b border-r border-line p-0 align-top focus-within:outline focus-within:outline-2 focus-within:-outline-offset-2 focus-within:outline-focus',
                                    $hide => $hide !== '',
                                    'bg-stage-terlambat-bg' => $cell['late'],
                                    'bg-stage-menunggu-bg' => ! $cell['late'] && $cell['stage'] === 'menunggu',
                                    'bg-stage-dikerjakan-bg' => ! $cell['late'] && $cell['stage'] === 'dikerjakan',
                                    'bg-stage-qc-bg' => ! $cell['late'] && $cell['stage'] === 'qc',
                                    'bg-stage-selesai-bg' => ! $cell['late'] && $cell['stage'] === 'selesai',
                                    'bg-surface-sunken' => ! $cell['late'] && $cell['stage'] === 'diambil',
                                ])>
                                    <span class="hatch-full absolute inset-y-0 left-0 w-2 border-r border-line" aria-hidden="true"></span>
                                    <div class="min-w-0 py-1.5 pl-4 pr-2">
                                        <div class="flex flex-wrap items-center gap-x-1.5 gap-y-1">
                                            @if ($cell['url'])
                                                <a href="{{ $cell['url'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">
                                                    <x-plate :number="$cell['plate']" size="sm" /><span class="sr-only">, {{ $cell['service'] }}, {{ $cell['time'] }}, {{ $cell['stageLabel'] }}{{ $cell['late'] ? ', terlambat' : '' }}. Buka detail pesanan {{ $cell['code'] }}</span>
                                                </a>
                                            @else
                                                <x-plate :number="$cell['plate']" size="sm" />
                                            @endif
                                            <x-stage-badge :stage="$cell['stage']" compact />
                                            @if ($cell['late'])
                                                <x-late-badge />
                                            @endif
                                        </div>
                                        <p class="mt-1 font-semibold text-ink">{{ $cell['service'] }}</p>
                                        <p class="text-ink-2">{{ $cell['customer'] }}@if ($cell['car']) <span aria-hidden="true">&middot;</span><span class="sr-only">,</span> {{ $cell['car'] }}@endif</p>
                                        <p class="text-ink-2"><span class="tnum">{{ $cell['time'] }}</span> <span aria-hidden="true">&middot;</span><span class="sr-only">,</span> {{ $cell['technician'] ? 'Teknisi: '.$cell['technician'] : 'Belum ada teknisi' }}</p>
                                    </div>
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-ink-2">
        <span class="inline-flex items-center gap-1.5">
            <span class="inline-block size-4 rounded border border-control bg-surface-raised" aria-hidden="true"></span> Kosong
        </span>
        <span class="inline-flex items-center gap-1.5">
            <span class="hatch-full inline-block size-4 rounded border border-control bg-surface-raised" aria-hidden="true"></span> Terisi pesanan
        </span>
        <span class="inline-flex items-center gap-1.5">
            <span class="inline-block size-4 rounded border border-line bg-surface-sunken" aria-hidden="true"></span> Sudah lewat atau di luar jam buka
        </span>
        @if ($role === 'kasir')
            <span>Sentuh pesanan untuk membuka detailnya.</span>
        @endif
    </div>
@endif
