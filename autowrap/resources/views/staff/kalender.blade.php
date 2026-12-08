{{--
  S9 Kalender (FR-05.1, FR-05.2, UC-09; belum ada mockup SDD, mengikuti gaya S8): jadwal per area kerja untuk satu hari atau satu
  pekan, hanya dibaca. Hari = tabel jam (baris 30 menit) x area (kolom); pekan = tabel area x hari. Semua tab, tautan, dan
  formulir adalah GET, jadi jalan tanpa JS. Di HP tampilan hari memperlihatkan satu area (pilihan lewat tautan ?area=) dan
  tampilan pekan menggulir di dalam wadahnya.
  Variabel: $view (CalendarView), $state (CalendarState), $today, $problems, $data (CalendarPresenter), $role, $userName.
--}}
@use('App\Http\Presenters\CalendarState')

@php
    $isWeek = $state->isWeek();
    $isCurrent = $state->isCurrent($today);
    $stepLabels = $isWeek ? ['Pekan sebelumnya', 'Pekan berikutnya', 'Pekan ini'] : ['Hari sebelumnya', 'Hari berikutnya', 'Hari ini'];
    $summary = $data['summary'];
    $closedDays = $isWeek ? count(array_filter($data['days'], fn (array $day): bool => $day['closed'])) : 0;
    $hasLate = ! $isWeek && $summary['late'] > 0;
@endphp

<x-layouts.staff title="Kalender" :role="$role" active="kalender">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-2xl">
        <header>
            <h1 class="text-2xl font-bold sm:text-3xl">Kalender</h1>
            <p class="mt-1 text-lg text-ink-2">{{ $view->title }}</p>
        </header>

        {{-- Pemilih tampilan: dua tab, lalu pemilih tanggal dan tombol pindah. Semuanya GET. --}}
        <div class="mt-4 flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-end lg:justify-between">
            <nav aria-label="Jenis tampilan kalender" class="flex gap-2">
                @foreach ([CalendarState::DAY => 'Hari', CalendarState::WEEK => 'Pekan'] as $tab => $label)
                    @php $active = $state->view === $tab; @endphp
                    <a href="{{ $state->inView($tab)->url() }}"
                        @if ($active) aria-current="page" @endif
                        @class([
                            'touch inline-flex min-w-24 items-center justify-center rounded-control border px-4 py-2 text-base transition-colors duration-fast',
                            'border-action bg-primary-50 font-bold text-action-hover' => $active,
                            'border-control bg-surface-raised font-semibold text-ink hover:bg-surface-sunken' => ! $active,
                        ])>{{ $label }}</a>
                @endforeach
            </nav>

            <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
                <form method="GET" action="{{ route('kalender') }}" class="flex flex-wrap items-end gap-2" novalidate>
                    <input type="hidden" name="tampilan" value="{{ $state->view }}">
                    @if ($state->area !== null)
                        <input type="hidden" name="area" value="{{ $state->area }}">
                    @endif
                    <div>
                        <label for="tanggal" class="mb-1.5 block font-semibold text-ink">{{ $isWeek ? 'Tanggal dalam pekan' : 'Tanggal' }}</label>
                        <input type="date" id="tanggal" name="tanggal" value="{{ $state->date }}" min="2000-01-01" max="2100-12-31"
                            class="touch block rounded-control border border-control bg-surface-raised px-3 py-2 text-base text-ink">
                    </div>
                    <x-button type="submit" variant="secondary">Tampilkan</x-button>
                </form>

                <div class="flex flex-wrap items-center gap-1" role="group" aria-label="Pindah tanggal">
                    <a href="{{ $state->step(-1)->url() }}" class="touch inline-flex items-center gap-1.5 rounded-control px-2 font-semibold text-action hover:bg-primary-50 hover:text-action-hover sm:px-3">
                        <x-icon name="arrow-left" class="size-4 shrink-0" />{{ $stepLabels[0] }}
                    </a>
                    <a href="{{ $state->step(1)->url() }}" class="touch inline-flex items-center gap-1.5 rounded-control px-2 font-semibold text-action hover:bg-primary-50 hover:text-action-hover sm:px-3">
                        {{ $stepLabels[1] }}<x-icon name="arrow-left" class="size-4 shrink-0 rotate-180" />
                    </a>
                    @unless ($isCurrent)
                        <a href="{{ $state->onDate($today->toDateString())->url() }}" class="touch inline-flex items-center rounded-control px-2 font-semibold text-action hover:bg-primary-50 hover:text-action-hover sm:px-3">{{ $stepLabels[2] }}</a>
                    @endunless
                </div>
            </div>
        </div>

        @if ($problems !== [])
            <x-alert variant="danger" title="Kalender tidak bisa ditampilkan sesuai permintaan" class="mt-4">
                <ul class="list-inside list-disc">
                    @foreach ($problems as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
                <p class="mt-1">Yang tampil sekarang adalah jadwal {{ $isWeek ? 'pekan ini' : 'hari ini' }}.</p>
            </x-alert>
        @endif

        {{-- Angka ringkas rentang yang tampil, satu baris supaya tabel mulai setinggi mungkin di layar. --}}
        <dl class="mt-3 flex flex-wrap gap-x-2 gap-y-1.5 sm:gap-y-2">
            <div class="flex items-baseline gap-2 rounded-card border border-line bg-surface-raised px-3 py-1.5 sm:px-4 sm:py-2">
                <dt class="text-sm font-semibold text-ink-2">Pesanan</dt>
                <dd class="tnum text-xl font-bold leading-tight">{{ $summary['bookings'] }}</dd>
            </div>
            <div class="flex flex-wrap items-baseline gap-x-2 rounded-card border border-line bg-surface-raised px-3 py-1.5 sm:px-4 sm:py-2">
                <dt class="text-sm font-semibold text-ink-2">Slot terisi</dt>
                <dd class="tnum text-xl font-bold leading-tight">{{ $summary['occupied'] }}<span class="text-base font-semibold text-ink-2"> dari {{ $summary['total'] }}</span></dd>
                <dd class="text-sm text-ink-2">{{ $summary['percent'] }}% terpakai</dd>
            </div>
            <div @class(['flex items-baseline gap-2 rounded-card border bg-surface-raised px-3 py-1.5 sm:px-4 sm:py-2', 'border-line' => ! $hasLate, 'border-stage-terlambat' => $hasLate])>
                @if ($isWeek)
                    <dt class="text-sm font-semibold text-ink-2">Hari tutup</dt>
                    <dd class="tnum text-xl font-bold leading-tight">{{ $closedDays }}</dd>
                @else
                    <dt @class(['text-sm font-semibold', 'text-ink-2' => ! $hasLate, 'text-stage-terlambat' => $hasLate])>Terlambat</dt>
                    <dd class="tnum text-xl font-bold leading-tight">{{ $summary['late'] }}</dd>
                @endif
            </div>
        </dl>

        @if ($isWeek)
            @include('partials.calendar-week', ['data' => $data, 'view' => $view])
        @else
            @include('partials.calendar-day', ['data' => $data, 'role' => $role])
        @endif
    </div>
</x-layouts.staff>
