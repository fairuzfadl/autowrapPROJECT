{{--
  S6 Antrean hari ini (Kasir). Render pertama dari server; resources/js/queue-board.js menyegarkan isi papan tiap 10 detik
  (diam saat dialog atau menu terbuka, atau tab tersembunyi) dan mengelola filter ringkasan, menu ⋯, dan dialog.
  Tanpa JS: semua tombol tahap adalah formulir PATCH biasa, filter adalah formulir GET, menu ⋯ diganti tautan Detail,
  dan lembar walk-in tampil sebagai bagian halaman.
  Tombol "Kalender" (04-UIUX-FLOW F5) membuka S9 (jadwal per area); "+ Walk-in" tetap satu-satunya tombol utama.
--}}
@php
    $filters = ['menunggu' => 'Menunggu', 'dikerjakan' => 'Dikerjakan', 'qc' => 'QC', 'selesai' => 'Selesai', 'diambil' => 'Diambil', 'late' => 'Terlambat'];
    $reopen = old('_dialog') ?? session('open_dialog');
    $walkInReopens = $reopen === 'walk-in';
    $walkInBlocked = $walkIn['closed'] || $walkIn['ended'];
@endphp

<x-layouts.staff title="Antrean hari ini" role="kasir" active="antrean">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-2xl"
        x-data="queueBoard(@js([
            'pollUrl' => route('kasir.antrean.data'),
            'interval' => 10000,
            'filter' => $filter,
            'counts' => $counts,
            'updatedAt' => $updatedAt,
            'stages' => $stages,
            'hash' => $hash,
            'openDialog' => $reopen,
            'from' => 'antrean',
        ]))">

        <header class="flex flex-wrap items-start justify-between gap-3">
            <h1 class="flex flex-wrap items-baseline gap-x-3 text-2xl font-bold sm:text-3xl">
                Antrean Hari Ini
                <span class="text-base font-semibold text-ink-2">{{ $dayLabel }}</span>
            </h1>
            <div class="flex flex-wrap items-center gap-2">
                <x-button variant="secondary" :href="route('kalender')"><x-icon name="calendar" />Kalender</x-button>
                @if ($walkInBlocked)
                    <x-button disabled>+ Walk-in</x-button>
                @else
                    <x-button data-js-only x-on:click="$dispatch('open-dialog', 'walk-in')">+ Walk-in</x-button>
                    <x-button data-nojs-only href="#walk-in">+ Walk-in</x-button>
                @endif
            </div>
        </header>

        @if ($walkInBlocked)
            <p class="mt-2 text-sm text-ink-2">
                {{ $walkIn['closed'] ? 'Bengkel tutup hari ini, walk-in tidak dapat dicatat.' : 'Jam operasional hari ini sudah selesai, walk-in tidak dapat dicatat.' }}
            </p>
        @endif

        <div class="mt-4 space-y-3">
            @include('partials.flash', ['showErrors' => ! $walkInReopens])
            <div x-show="offline" x-cloak>
                <x-alert variant="warning">Koneksi terputus. Data mungkin tidak terbaru.</x-alert>
            </div>
        </div>

        {{-- Ringkasan per tahap = filter. Formulir GET agar tetap jalan tanpa JS; dengan JS filter ditukar di tempat. --}}
        <form method="GET" action="{{ route('kasir.antrean') }}" class="mt-4" role="group" aria-label="Ringkasan antrean, pilih untuk menyaring">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                @foreach ($filters as $key => $label)
                    <button type="submit" name="tahap" value="{{ $key }}"
                        data-filter-btn="{{ $key }}"
                        aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                        x-bind:aria-pressed="(filter === '{{ $key }}').toString()"
                        x-on:click.prevent="toggleFilter('{{ $key }}')"
                        @class([
                            'flex min-h-[4.5rem] flex-col items-start justify-between rounded-card border bg-surface-raised px-4 py-3 text-left transition-colors duration-fast hover:bg-surface-sunken aria-pressed:border-action aria-pressed:bg-primary-50 aria-pressed:ring-1 aria-pressed:ring-action',
                            'border-line' => $key !== 'late',
                            'border-stage-terlambat' => $key === 'late',
                        ])>
                        <span @class(['text-sm font-semibold', 'text-ink-2' => $key !== 'late', 'text-stage-terlambat' => $key === 'late'])>{{ $label }}</span>
                        <span class="tnum text-3xl font-bold leading-none text-ink" x-text="counts['{{ $key }}'] ?? 0">{{ $counts[$key] ?? 0 }}</span>
                    </button>
                @endforeach
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if ($filter)
                    <a href="{{ route('kasir.antrean') }}" data-nojs-only class="touch inline-flex items-center px-2 font-semibold text-action">Tampilkan semua</a>
                @endif
                <button type="button" data-js-only x-show="filter" x-cloak x-on:click="toggleFilter(filter)"
                    class="touch inline-flex items-center px-2 font-semibold text-action hover:text-action-hover">Tampilkan semua</button>
            </div>
        </form>

        <p class="mt-3 text-sm text-ink-2">
            Diperbarui <span class="tnum" x-text="updatedAt">{{ $updatedAt }}</span>
        </p>
        <div class="sr-only" role="status" aria-live="polite" aria-atomic="true" x-text="announcement"></div>

        <div class="mt-3" data-board data-filter="{{ $filter }}" x-bind:data-filter="filter" x-on:click="onBoardClick($event)">
            <div data-board-region>
                @include('kasir.partials.board', ['rows' => $rows, 'flashRow' => $flashRow, 'walkIn' => $walkIn])
            </div>
        </div>

        <p class="mt-3 text-base text-ink-2" x-show="filter && (counts[filter] ?? 0) === 0 && (counts.total ?? 0) > 0" x-cloak>Tidak ada pesanan pada filter ini.</p>

        {{-- Menu ⋯: satu panel untuk seluruh papan, diposisikan di dekat tombol yang ditekan (fixed, jadi tidak terpotong gulir). --}}
        <div x-ref="menuPanel" x-show="menu.open" x-cloak role="menu" aria-label="Aksi pesanan"
            class="fixed z-40 w-60 rounded-card border border-line bg-surface-raised p-1 shadow-float"
            x-bind:style="`left:${menu.x}px;top:${menu.y}px`"
            x-on:keydown="onMenuKeydown($event)">
            <p class="px-3 py-2 text-sm text-ink-2" x-show="menu.ctx"><span class="font-mono font-medium text-ink" x-text="menu.ctx ? menu.ctx.plate : ''"></span></p>
            <button type="button" role="menuitem" tabindex="-1" x-show="menu.ctx && menu.ctx.canAssign" x-on:click="chooseAssign()"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-left text-base font-semibold text-ink hover:bg-surface-sunken">Tugaskan teknisi</button>
            <a role="menuitem" tabindex="-1" x-show="menu.ctx && menu.ctx.canReschedule" x-bind:href="menu.ctx ? menu.ctx.urls.reschedule : '#'"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">Ubah jam</a>
            <a role="menuitem" tabindex="-1" x-show="menu.ctx && menu.ctx.canMoveArea" x-bind:href="menu.ctx ? menu.ctx.urls.area : '#'"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">Pindah area</a>
            <button type="button" role="menuitem" tabindex="-1" x-show="menu.ctx && menu.ctx.canRollback" x-on:click="chooseReason('mundur')"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-left text-base font-semibold text-ink hover:bg-surface-sunken">Mundur tahap</button>
            <button type="button" role="menuitem" tabindex="-1" x-show="menu.ctx && menu.ctx.canCancel" x-on:click="chooseReason('batalkan')"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-left text-base font-semibold text-danger hover:bg-danger-bg">Batalkan</button>
            <a role="menuitem" tabindex="-1" x-bind:href="menu.ctx ? menu.ctx.urls.invoice : '#'"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">Nota dan pembayaran</a>
            <a role="menuitem" tabindex="-1" x-bind:href="menu.ctx ? menu.ctx.urls.detail : '#'"
                class="touch flex w-full items-center rounded-control px-3 py-2 text-base font-semibold text-ink hover:bg-surface-sunken">Detail dan riwayat</a>
        </div>

        @include('kasir.partials.dialog-assign', ['technicians' => $technicians, 'from' => 'antrean'])
        @include('kasir.partials.dialog-reason', ['mode' => 'rollback', 'from' => 'antrean'])
        @include('kasir.partials.dialog-reason', ['mode' => 'cancel', 'from' => 'antrean'])
        @include('partials.photo-warning-dialog')

        @unless ($walkInBlocked)
            @include('kasir.partials.walk-in-sheet', ['services' => $services, 'carSizes' => $carSizes, 'walkIn' => $walkIn, 'today' => $today])
        @endunless
    </div>
</x-layouts.staff>
