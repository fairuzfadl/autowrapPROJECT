{{--
  Tombol "Mundur" satu baris (mockup SDD Gambar 5.6): membuka dialog alasan mundur tahap yang sama dengan menu ⋯.
  Hanya tampil bila tahap boleh dimundurkan. Butuh JS (dialognya); tanpa JS tersedia lewat tautan Detail (S11).
  Variabel: $row, $key (t|l).
--}}
@if ($row['ctx']['canRollback'] ?? false)
    <x-button variant="secondary" data-js-only data-rollback data-ctx="{{ json_encode($row['ctx']) }}"
        data-focus-key="rollback-{{ $row['id'] }}-{{ $key }}" class="shrink-0">
        Mundur<span class="sr-only"> {{ $row['plate'] }}</span>
    </x-button>
@endif
