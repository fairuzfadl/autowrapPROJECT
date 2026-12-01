{{--
  Empty list/board. Say what is missing and what to do next (04-UIUX-FLOW 5).
  Props:
    title  string        required
    text   string|null   one supporting sentence
    icon   string|null   optional <x-icon> name
  Slot: optional action (a <x-button>).
--}}
@props(['title', 'text' => null, 'icon' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center gap-3 rounded-card border border-dashed border-control px-4 py-10 text-center']) }}>
    @if ($icon)
        <x-icon :name="$icon" class="size-8 text-ink-2" />
    @endif
    <p class="text-lg font-semibold text-ink">{{ $title }}</p>
    @if ($text)
        <p class="max-w-prose text-base text-ink-2">{{ $text }}</p>
    @endif
    @if (trim((string) $slot) !== '')
        <div class="mt-1">{{ $slot }}</div>
    @endif
</div>
