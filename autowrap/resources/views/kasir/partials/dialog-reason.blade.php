{{--
  Dialog alasan wajib untuk mundur tahap dan batal (04-UIUX-FLOW F5): judul menyebut akibatnya, pilihan cepat,
  kolom teks, tombol konfirmasi nonaktif sampai alasan terisi. Server tetap memvalidasi alasan.
  Dua bentuk dari satu berkas, seperti dialog-assign:
    - papan S6: tanpa $booking, diisi dari `ctx` (Alpine);
    - detail S11: dengan $booking dan $ctx, dirender server sehingga jalan juga tanpa JS.
  Variabel: $mode (rollback|cancel), $from (antrean|detail), $booking (opsional), $ctx (bila $booking).
--}}
@php
    $static = isset($booking) && $booking !== null;
    $isRollback = $mode === 'rollback';
    $name = $isRollback ? 'mundur' : 'batalkan';
    $quick = $isRollback ? ['QC tidak lolos', 'Salah tekan', 'Lainnya'] : ['Tidak datang', 'Dibatalkan pelanggan', 'Lainnya'];

    if ($static) {
        $title = $isRollback ? 'Kembalikan '.$ctx['plate'].' ke '.$ctx['rollbackTo'].'?' : 'Batalkan pesanan '.$ctx['plate'].'?';
        $titleBind = null;
    } else {
        $title = $isRollback ? 'Kembalikan tahap pesanan?' : 'Batalkan pesanan?';
        $titleBind = $isRollback
            ? '\'Kembalikan \' + (ctx ? ctx.plate : \'\') + \' ke \' + (ctx ? ctx.rollbackTo : \'\') + \'?\''
            : '\'Batalkan pesanan \' + (ctx ? ctx.plate : \'\') + \'?\'';
    }
@endphp

<x-dialog :name="$name" :title="$title" :title-bind="$titleBind" :data-nojs-show="$static">
    <form method="POST"
        @if ($static)
            action="{{ $isRollback ? route('bookings.stage', $booking) : route('bookings.cancel', $booking) }}"
        @else
            x-bind:action="ctx ? ctx.urls.{{ $isRollback ? 'stage' : 'cancel' }} : ''"
        @endif
        novalidate
        x-data="reasonForm({ text: @js(old('_dialog') === $name ? (string) old('reason', '') : '') })"
        x-on:open-dialog.window="if ($event.detail === @js($name)) reset()">
        @csrf
        @method('PATCH')
        <input type="hidden" name="from" value="{{ $from }}">
        <input type="hidden" name="_dialog" value="{{ $name }}">
        @if ($isRollback)
            <input type="hidden" name="action" value="rollback">
            @if ($static)
                <input type="hidden" name="expected_from" value="{{ $ctx['stage'] }}">
            @else
                <input type="hidden" name="expected_from" x-bind:value="ctx ? ctx.stage : ''">
            @endif
        @endif

        @if ($isRollback)
            @if ($static && $ctx['rollbackFromSelesai'])
                <x-alert variant="info" class="mb-3">Stok bahan untuk pesanan ini akan dikembalikan.</x-alert>
            @elseif (! $static)
                <x-alert variant="info" class="mb-3" x-show="ctx && ctx.rollbackFromSelesai" x-cloak>Stok bahan untuk pesanan ini akan dikembalikan.</x-alert>
            @endif
        @endif

        <fieldset data-js-only class="mb-3">
            <legend class="mb-2 font-semibold text-ink">Pilih alasan cepat</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($quick as $option)
                    <button type="button" x-on:click="pick(@js($option))" x-bind:aria-pressed="isPicked(@js($option)).toString()" aria-pressed="false"
                        class="touch inline-flex items-center rounded-control border border-control bg-surface-raised px-3 py-2 text-base font-semibold text-ink transition-colors duration-fast hover:bg-surface-sunken aria-pressed:border-action aria-pressed:bg-primary-50 aria-pressed:text-action-hover">
                        {{ $option }}
                    </button>
                @endforeach
            </div>
        </fieldset>

        <div>
            <label for="alasan-{{ $name }}" class="mb-1.5 block font-semibold text-ink">Alasan</label>
            <textarea id="alasan-{{ $name }}" name="reason" rows="3" maxlength="255" required x-model="text" x-ref="reason"
                @if ($errors->has('reason') && old('_dialog') === $name) aria-invalid="true" aria-describedby="alasan-{{ $name }}-error" @endif
                class="block w-full rounded-control border bg-surface-raised px-3 py-2 text-base text-ink placeholder:text-ink-2 {{ $errors->has('reason') && old('_dialog') === $name ? 'border-danger' : 'border-control' }}"
                placeholder="Tulis alasan singkat">{{ old('_dialog') === $name ? old('reason') : '' }}</textarea>
            @if ($errors->has('reason') && old('_dialog') === $name)
                <p id="alasan-{{ $name }}-error" class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                    <span>{{ $errors->first('reason') }}</span>
                </p>
            @endif
            <p class="mt-1.5 text-sm text-ink-2" x-show="! canSubmit()">Tulis alasan agar tercatat di riwayat.</p>
        </div>

        <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" x-on:click="close()">Kembali</x-button>
            @if ($isRollback)
                <x-button type="submit" loadingText="Menyimpan..." ::disabled="! canSubmit()">Kembalikan tahap</x-button>
            @else
                <x-button type="submit" variant="danger-outline" loadingText="Menyimpan..." ::disabled="! canSubmit()">Batalkan pesanan</x-button>
            @endif
        </div>
    </form>
</x-dialog>
