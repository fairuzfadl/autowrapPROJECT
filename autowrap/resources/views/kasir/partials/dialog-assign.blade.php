{{--
  Dialog "Tugaskan teknisi": daftar radio teknisi aktif (sasaran sentuh besar), bukan dropdown.
  Dua bentuk dari satu berkas:
    - papan S6: tanpa $booking, formulir diisi dari `ctx` (Alpine) saat baris dipilih;
    - detail S11: dengan $booking, action dan pilihan awal dirender server (jalan tanpa JS).
  Variabel: $technicians, $from (antrean|detail), $booking (opsional).
--}}
@php
    $static = isset($booking) && $booking !== null;
@endphp

<x-dialog name="tugaskan" title="Tugaskan teknisi" :title-bind="$static ? null : '\'Tugaskan teknisi untuk \' + (ctx ? ctx.plate : \'\')'" :data-nojs-show="$static">
    <form method="POST"
        @if ($static) action="{{ route('bookings.technician', $booking) }}" @else x-bind:action="ctx ? ctx.urls.technician : ''" @endif
        novalidate>
        @csrf
        @method('PATCH')
        <input type="hidden" name="from" value="{{ $from }}">
        <input type="hidden" name="_dialog" value="tugaskan">

        @error('technician_id')
            <x-alert variant="danger" class="mb-3">{{ $message }}</x-alert>
        @enderror

        @if ($technicians->isEmpty())
            <x-alert variant="warning">Belum ada teknisi aktif. Minta Pemilik menambahkan teknisi di menu Pengguna.</x-alert>
        @else
            <fieldset>
                <legend class="mb-2 font-semibold text-ink">Pilih teknisi</legend>
                <div class="space-y-2">
                    @foreach ($technicians as $technician)
                        <label class="touch flex cursor-pointer items-center gap-3 rounded-control border border-control bg-surface-raised px-3 py-2 text-base text-ink has-[:checked]:border-action has-[:checked]:bg-primary-50 has-[:checked]:font-semibold">
                            <input type="radio" name="technician_id" value="{{ $technician->id }}" class="size-5 shrink-0 accent-action"
                                @if ($static) @checked((int) old('technician_id', $booking->technician_id) === $technician->id) @else x-model="techChoice" @endif>
                            <span>{{ $technician->name }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @unless ($static)
                <p class="mt-3 text-sm text-ink-2" x-show="techChoice === ''">Pilih satu teknisi untuk melanjutkan.</p>
            @endunless
        @endif

        <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" x-on:click="close()">Batal</x-button>
            @if ($technicians->isNotEmpty() && $static)
                <x-button type="submit" loadingText="Menyimpan...">Tugaskan</x-button>
            @elseif ($technicians->isNotEmpty())
                <x-button type="submit" loadingText="Menyimpan..." ::disabled="techChoice === ''">Tugaskan</x-button>
            @endif
        </div>
    </form>
</x-dialog>
