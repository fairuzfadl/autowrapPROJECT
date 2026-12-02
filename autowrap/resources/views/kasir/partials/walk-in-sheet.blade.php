{{--
  S10 Walk-in: lembar bawah (HP) atau panel samping (laptop) dengan empat isian: Layanan, Ukuran, Plat, WhatsApp.
  Nama opsional dan tertutup. Jam mulai otomatis = slot 30 menit berikutnya ("Mulai 10.30"), dengan tautan "Ubah jam"
  yang membuka rel slot hari ini. Bila penuh, server menjawab hingga 3 saran jam sebagai tombol kirim ulang (`time`)
  dengan semua isian tetap. Target selesai di bawah 2 menit (NFR-01).
  Variabel: $services, $carSizes, $walkIn, $today.
--}}
@php
    $taken = session('slot_taken');
    $takenHere = is_array($taken) && ($taken['context'] ?? null) === 'walkin';
    $serviceOptions = $services->mapWithKeys(fn ($service): array => [$service->id => $service->name.' · '.$service->duration_minutes.' menit'])->all();
    $sizeOptions = collect($carSizes)->mapWithKeys(fn ($size): array => [$size->value => $size->label()])->all();
    $nameOpen = $errors->has('name') || filled(old('name'));
@endphp

<x-bottom-sheet name="walk-in" title="Walk-in baru" id="walk-in" data-nojs-show>
    <form id="walk-in-form" method="POST" action="{{ route('kasir.walkin.store') }}" novalidate class="space-y-4"
        x-data="walkInForm(@js([
            'startLabel' => $walkIn['start_label'],
            'openTime' => $walkIn['open_time'],
            'closeTime' => $walkIn['close_time'],
            'railUrl' => route('kasir.jam-kosong'),
            'today' => $today,
            // Jam yang baru ditolak (SlotTaken) tidak dibawa lagi: pilihan ulang dari saran atau rel.
            'time' => $takenHere ? '' : (string) old('time', ''),
        ]))"
        x-on:open-dialog.window="if ($event.detail === 'walk-in') refreshStart()">
        @csrf
        <input type="hidden" name="_dialog" value="walk-in">

        @if ($takenHere)
            <x-alert variant="warning" title="Jam tersebut penuh">
                <p>{{ $taken['message'] }}</p>
                @if (! empty($taken['times']))
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach (array_slice($taken['times'], 0, 3) as $suggestion)
                            <button type="submit" name="time" value="{{ $suggestion }}" x-on:click="pickSuggestion()"
                                class="touch inline-flex items-center rounded-control border border-action bg-surface-raised px-4 py-2 font-mono text-base font-semibold text-action transition-colors duration-fast hover:bg-primary-50">
                                {{ str_replace(':', '.', $suggestion) }}<span class="sr-only"> pakai jam ini</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </x-alert>
        @endif

        <x-select name="service_id" label="Layanan" :options="$serviceOptions" :selected="$services->first()?->id" required autofocus
            x-on:change="onChoiceChanged()" />

        <x-select name="car_size" label="Ukuran mobil" :options="$sizeOptions" selected="sedang" required
            x-on:change="onChoiceChanged()" />

        <x-input name="plate_number" label="Plat nomor" placeholder="D 1234 ABC" required autocomplete="off" autocapitalize="characters" spellcheck="false"
            class="font-mono uppercase" />

        <x-input name="whatsapp" label="Nomor WhatsApp" type="tel" inputmode="tel" placeholder="081234567890" required autocomplete="off" />

        <details class="rounded-control border border-line px-3 py-2" @if ($nameOpen) open @endif>
            <summary class="touch flex cursor-pointer items-center font-semibold text-action">Tambah nama pelanggan (opsional)</summary>
            <div class="pb-2 pt-1">
                <x-input name="name" label="Nama" optional autocomplete="off" help="Kosong: pelanggan lama dikenali dari nomor WhatsApp." />
            </div>
        </details>

        <div class="rounded-control border border-line bg-surface-sunken px-3 py-3">
            <p class="text-base text-ink">
                Mulai <strong class="tnum" x-text="time ? dotted(time) : startLabel">{{ $walkIn['start_label'] }}</strong>
                <span class="text-ink-2" x-text="time ? '(dipilih)' : '(otomatis)'">(otomatis)</span>
                <button type="button" data-js-only class="touch ml-1 inline-flex items-center rounded-control px-2 font-semibold text-action hover:bg-primary-50"
                    aria-controls="walk-in-rail" x-bind:aria-expanded="railOpen.toString()" aria-expanded="false"
                    x-on:click="toggleRail()">Ubah jam</button>
            </p>
            <input type="hidden" name="time" x-bind:value="time" x-bind:disabled="time === ''" disabled>
            <div id="walk-in-rail" x-show="railOpen" x-cloak class="mt-3" x-on:change="onRailChange($event)">
                <p class="text-sm text-ink-2" x-show="railLoading" role="status">Memuat jam kosong...</p>
                <div x-ref="rail"></div>
            </div>
            @error('time')
                <p class="mt-2 flex items-start gap-1.5 text-sm font-semibold text-danger">
                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                    <span>{{ $message }}</span>
                </p>
            @enderror
        </div>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" x-on:click="close()">Batal</x-button>
            <x-button type="submit" loadingText="Menyimpan...">Simpan walk-in</x-button>
        </div>
    </form>
</x-bottom-sheet>
