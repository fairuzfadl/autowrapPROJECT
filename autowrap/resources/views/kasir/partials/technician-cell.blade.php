{{--
  Sel Teknisi: nama, atau tombol "Tugaskan" bila belum ada (bukan sel kosong, 04-UIUX-FLOW F5).
  Variabel: $row, $key (t|l). Tanpa JS, "Tugaskan" menjadi tautan ke S11 yang memuat formulirnya.
--}}
@if ($row['technician_short'])
    <span class="text-ink">{{ $row['technician_short'] }}</span>
@elseif ($row['ctx']['canAssign'])
    <button type="button" data-js-only data-assign data-focus-key="assign-{{ $row['id'] }}-{{ $key }}"
        data-ctx="{{ json_encode($row['ctx']) }}"
        class="touch inline-flex items-center rounded-control border border-action bg-surface-raised px-3 text-sm font-semibold text-action transition-colors duration-fast hover:bg-primary-50">
        Tugaskan<span class="sr-only"> teknisi untuk {{ $row['plate'] }}</span>
    </button>
    <a href="{{ $row['ctx']['urls']['detail'] }}?buka=tugaskan" data-nojs-only
        class="touch inline-flex items-center rounded-control border border-action bg-surface-raised px-3 text-sm font-semibold text-action hover:bg-primary-50">
        Tugaskan<span class="sr-only"> teknisi untuk {{ $row['plate'] }}</span>
    </a>
@else
    <span class="text-ink-2">Tanpa teknisi</span>
@endif
