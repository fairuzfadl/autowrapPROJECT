{{--
  S9 tampilan pekan: tabel area x hari (Senin sampai Minggu). Tiap sel menyebut jumlah pesanan dan slot terisi dalam teks; potongan
  rel di bawahnya (satu petak per slot 30 menit) hanya gambar untuk pembaca yang melihat (aria-hidden), jadi tidak ada informasi
  yang hanya berupa warna. Kepala hari menaut ke tampilan hari tanggal itu. Tabel menggulir ke samping di dalam wadahnya di HP,
  dengan kolom area menempel.
  Variabel: $data (CalendarPresenter::week), $view (CalendarView).
--}}
@if ($data['areas'] === [])
    <x-empty-state class="mt-4" icon="calendar" title="Belum ada area kerja yang aktif."
        text="Jadwal terisi setelah ada area kerja. Pemilik menambahkannya di Pengaturan." />
@else
    <div role="region" tabindex="0" aria-label="Jadwal pekan per area kerja, geser ke samping bila tabel terpotong"
        class="relative isolate mt-4 overflow-x-auto rounded-card border border-line bg-surface-raised">
        <table class="w-full min-w-[46rem] border-separate border-spacing-0 text-table">
            <caption class="sr-only">
                Jadwal pekan {{ $view->title }}. Setiap baris adalah satu area kerja, setiap kolom satu hari. Isinya jumlah pesanan dan slot terisi.
            </caption>
            <thead>
                <tr>
                    <th scope="col" class="sticky left-0 z-20 w-24 bg-primary-900 px-3 py-2.5 text-left font-semibold text-white">Area</th>
                    @foreach ($data['days'] as $day)
                        <th scope="col" @if ($day['today']) aria-current="date" @endif @class([
                            'min-w-28 px-2 py-2.5 text-left font-semibold text-white',
                            'bg-primary-900' => ! $day['today'],
                            'bg-primary-700' => $day['today'],
                        ])>
                            <a href="{{ $day['url'] }}" class="inline-block rounded-control underline decoration-white/60 underline-offset-2 hover:decoration-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                {{ $day['weekday'] }} <span class="tnum">{{ $day['short'] }}</span><span class="sr-only">: buka jadwal hari ini</span>
                            </a>
                            @if ($day['today'])
                                <span class="block text-sm font-normal">Hari ini</span>
                            @endif
                            @if ($day['closed'])
                                <span class="line-clamp-2 block text-sm font-normal">{{ $day['closedShort'] }}</span>
                            @endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($data['areas'] as $area)
                    <tr>
                        <th scope="row" class="sticky left-0 z-10 border-b border-r border-line bg-surface-raised px-3 py-2 text-left align-top">
                            <span class="font-mono text-base font-medium text-ink">{{ $area['name'] }}</span>
                            @unless ($area['active'])
                                <span class="block text-sm font-normal text-ink-2">Nonaktif</span>
                            @endunless
                        </th>
                        @foreach ($area['cells'] as $position => $cell)
                            <td @class(['border-b border-r border-line px-2 py-2 align-top', 'bg-primary-50' => $data['days'][$position]['today'], 'bg-surface-raised' => ! $data['days'][$position]['today']])>
                                @if ($cell['closed'])
                                    <p class="text-ink-2">Tutup</p>
                                @else
                                    <p class="tnum font-semibold text-ink">{{ $cell['bookings'] === 0 ? 'Kosong' : $cell['bookings'].' pesanan' }}</p>
                                    <p class="tnum text-sm text-ink-2">{{ $cell['occupied'] }} dari {{ $cell['total'] }} slot</p>
                                    <div class="mt-1.5 grid h-2 auto-cols-fr grid-flow-col gap-px" aria-hidden="true">
                                        @foreach ($cell['bar'] as $status)
                                            <span @class(['block', 'bg-action' => $status === 'terisi', 'bg-line' => $status === 'kosong', 'bg-surface-sunken' => $status === 'lewat'])></span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" class="sticky left-0 z-10 border-r border-line bg-surface-sunken px-3 py-2 text-left align-top font-semibold text-ink">Semua area</th>
                    @foreach ($data['days'] as $day)
                        <td class="border-r border-line bg-surface-sunken px-2 py-2 align-top">
                            @if ($day['closed'] && $day['total'] === 0)
                                <p class="text-ink-2">Tutup</p>
                            @else
                                <p class="tnum font-semibold text-ink">{{ $day['bookings'] }} pesanan</p>
                                <p class="tnum text-sm text-ink-2">{{ $day['percent'] }}% terpakai</p>
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-ink-2">
        <span>Garis di bawah angka menggambarkan slot 30 menit tiap hari: petrol = terisi, abu-abu = kosong.</span>
    </div>
@endif
