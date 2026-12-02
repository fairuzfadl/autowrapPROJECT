{{--
  Tombol menu ⋯ satu baris. Panel menunya satu saja, di luar area yang di-polling (lihat kasir/antrean.blade.php), dan
  diisi dari data-ctx. Tanpa JS tombol ini disembunyikan dan diganti tautan "Detail" ke S11.
  Variabel: $row, $key (t|l).
--}}
<button type="button" data-js-only data-row-menu data-focus-key="menu-{{ $row['id'] }}-{{ $key }}"
    data-ctx="{{ json_encode($row['ctx']) }}"
    aria-haspopup="menu" aria-expanded="false" aria-label="Aksi lain untuk {{ $row['plate'] }}"
    class="touch inline-flex shrink-0 items-center justify-center rounded-control border border-control bg-surface-raised text-ink transition-colors duration-fast hover:bg-surface-sunken">
    <x-icon name="more" class="size-6 shrink-0" />
</button>
<a href="{{ $row['ctx']['urls']['detail'] }}" data-nojs-only
    class="touch inline-flex shrink-0 items-center justify-center rounded-control border border-control bg-surface-raised px-3 text-sm font-semibold text-ink hover:bg-surface-sunken">
    Detail<span class="sr-only"> {{ $row['plate'] }}</span>
</a>
