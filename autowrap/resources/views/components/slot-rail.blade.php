{{--
  Rel slot (staff): jam mulai per 30 menit sebagai grup radio asli. Kosong = bisa dipilih, Terpilih = latar lakban,
  Penuh/Lewat = nonaktif, berpola arsir, dan teks terbaca (bukan warna saja). Dipakai "Ubah jam" (S11) dan walk-in (S10).
  Props:
    slots     array        hasil AvailabilityService::getAvailableSlots
    name      string       nama radio yang dikirim, default "time"
    selected  string|null  jam terpilih awal (H:i); old($name) menang setelah formulir ditolak
    legend    string       judul grup
  Data berasal dari server; JS hanya mengganti isi wadah rel dengan pecahan baru (SlotRailController).
--}}
@props(['slots', 'name' => 'time', 'selected' => null, 'legend' => 'Pilih jam mulai'])

@php
    $chosen = old($name, $selected);
    $anyAvailable = collect($slots)->contains('available', true);
@endphp

<fieldset class="min-w-0">
    <legend class="mb-2 font-semibold text-ink">{{ $legend }}</legend>

    @if (count($slots) === 0)
        <p class="rounded-control border border-dashed border-control px-3 py-4 text-base text-ink-2">
            Tidak ada jam pada tanggal ini: bengkel tutup, tanggal sudah lewat, atau di luar batas pemesanan.
        </p>
    @else
        @unless ($anyAvailable)
            <p class="mb-2 flex items-center gap-1.5 text-base font-semibold text-warning">
                <x-icon name="alert-triangle" class="size-4 shrink-0" />
                Semua jam pada tanggal ini penuh.
            </p>
        @endunless

        <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
            @foreach ($slots as $slot)
                <label class="block">
                    <input type="radio" name="{{ $name }}" value="{{ $slot['time'] }}" class="peer sr-only"
                        @checked($slot['available'] && $chosen === $slot['time'])
                        @disabled(! $slot['available'])>
                    <span class="touch flex cursor-pointer flex-col items-center justify-center rounded-control border border-control bg-surface-raised px-2 py-2 font-mono text-sm font-medium text-ink transition-colors duration-fast hover:border-action hover:bg-primary-50 peer-checked:border-accent-on peer-checked:bg-accent peer-checked:font-semibold peer-checked:text-accent-on peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus peer-disabled:hatch-full peer-disabled:cursor-not-allowed peer-disabled:border-line peer-disabled:bg-surface-sunken peer-disabled:text-ink-2 peer-disabled:hover:border-line peer-disabled:hover:bg-surface-sunken">
                        <span class="tnum">{{ str_replace(':', '.', $slot['time']) }}</span>
                        @unless ($slot['available'])
                            <span class="font-sans text-[11px] font-semibold">{{ $slot['is_past'] ? 'Lewat' : 'Penuh' }}</span>
                        @endunless
                    </span>
                </label>
            @endforeach
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-ink-2">
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block size-3.5 rounded border border-control bg-surface-raised"></span> Kosong
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block size-3.5 rounded border border-accent-on bg-accent"></span> Terpilih
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="hatch-full inline-block size-3.5 rounded border border-line bg-surface-sunken"></span> Penuh
            </span>
        </div>
    @endif

    @error($name)
        <p class="mt-2 flex items-start gap-1.5 text-sm font-semibold text-danger">
            <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $message }}</span>
        </p>
    @enderror
</fieldset>
