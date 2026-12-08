{{--
  Status label for records that are not a work stage: invoice payment status, warranty Aktif/Kedaluwarsa, claim status.
  Icon + text, never color alone. Rounded like a control, not a pill: the pill is reserved for the stage label
  (DESIGN.md section 8). For stages use <x-stage-badge>.
  Props:
    tone  success | warning | danger | info | neutral   default neutral
    icon  string   an <x-icon> name, default info
  Slot: the label text.
--}}
@props(['tone' => 'neutral', 'icon' => 'info'])

@php
    $tones = [
        'success' => 'border-success bg-success-bg text-success',
        'warning' => 'border-warning-border bg-warning-bg text-warning',
        'danger' => 'border-danger bg-danger-bg text-danger',
        'info' => 'border-info-border bg-info-bg text-info',
        'neutral' => 'border-control bg-transparent text-ink-2',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-control border px-2.5 py-1 text-sm font-semibold '.($tones[$tone] ?? $tones['neutral'])]) }}>
    <x-icon :name="$icon" class="size-4 shrink-0" />
    {{ $slot }}
</span>
