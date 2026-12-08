{{--
  License plate in mono, e.g. "D 1234 ABC".
  Props:
    number  string|null   plate text (or put it in the slot)
    size    sm | md | lg  lg = job-card size (teknisi, status page header); sm = 14px, for plates inside table cells and calendar blocks
--}}
@props(['number' => null, 'size' => 'md'])

@php
    $sizes = [
        'sm' => 'px-1.5 py-0 text-table',
        'md' => 'px-2 py-0.5 text-base',
        'lg' => 'px-2 py-0.5 text-xl',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-block whitespace-nowrap rounded-control border border-control bg-surface-raised font-mono font-medium uppercase tracking-wide text-ink '.($sizes[$size] ?? $sizes['md'])]) }}>{{ $number }}{{ $slot }}</span>