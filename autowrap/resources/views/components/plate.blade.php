{{--
  License plate in mono, e.g. "D 1234 ABC".
  Props:
    number  string|null   plate text (or put it in the slot)
    size    md | lg       lg = job-card size (teknisi, status page header)
--}}
@props(['number' => null, 'size' => 'md'])

<span {{ $attributes->merge(['class' => 'inline-block whitespace-nowrap rounded-control border border-control bg-surface-raised px-2 py-0.5 font-mono font-medium uppercase tracking-wide text-ink '.($size === 'lg' ? 'text-xl' : 'text-base')]) }}>{{ $number }}{{ $slot }}</span>