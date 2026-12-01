{{--
  Stage label: icon + Indonesian text, never color alone. The only pill-shaped element in the system.
  Props:
    stage  string  menunggu | dikerjakan | qc | selesai | diambil | batal
  Terlambat is a separate marker: use <x-late-badge>.
  Add class "animate-stage-flash" (600ms, once) when the stage just changed.
--}}
@props(['stage'])

@php
    $map = [
        'menunggu' => ['Menunggu', 'clock', 'bg-stage-menunggu-bg text-stage-menunggu border-transparent'],
        'dikerjakan' => ['Dikerjakan', 'wrench', 'bg-stage-dikerjakan-bg text-stage-dikerjakan border-transparent'],
        'qc' => ['Pemeriksaan akhir (QC)', 'search', 'bg-stage-qc-bg text-stage-qc border-transparent'],
        'selesai' => ['Selesai', 'check', 'bg-stage-selesai-bg text-stage-selesai border-transparent'],
        'diambil' => ['Diambil', 'car', 'bg-transparent text-ink-2 border-control'],
        'batal' => ['Batal', 'x', 'bg-transparent text-ink-2 border-line line-through'],
    ];
    [$text, $icon, $classes] = $map[$stage] ?? [ucfirst((string) $stage), 'info', 'bg-transparent text-ink-2 border-control'];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-pill border px-2.5 py-1 text-sm font-semibold '.$classes]) }}>
    <x-icon :name="$icon" class="size-4 shrink-0" />
    {{ $text }}
</span>