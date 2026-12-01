{{--
  Inline message with icon + text (never color alone).
  Props:
    variant  info | success | warning | danger     default info
    title    string|null   bold first line
  Slot: body text. danger uses role="alert" (announced at once); the others use role="status" (polite).
  Do not move focus to an alert unless it is a form error summary.
--}}
@props(['variant' => 'info', 'title' => null])

@php
    $map = [
        'info' => ['info', 'bg-info-bg border-info-border', 'text-info', 'status'],
        'success' => ['check-circle', 'bg-success-bg border-success', 'text-success', 'status'],
        'warning' => ['alert-triangle', 'bg-warning-bg border-warning-border', 'text-warning', 'status'],
        'danger' => ['x-circle', 'bg-danger-bg border-danger', 'text-danger', 'alert'],
    ];
    [$icon, $box, $iconColor, $role] = $map[$variant] ?? $map['info'];
@endphp

<div role="{{ $role }}" {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-card border p-3 text-base text-ink '.$box]) }}>
    <x-icon :name="$icon" class="mt-0.5 size-5 shrink-0 {{ $iconColor }}" />
    <div class="min-w-0">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif
        @if (trim((string) $slot) !== '')
            <div @class(['mt-0.5' => $title])>{{ $slot }}</div>
        @endif
    </div>
</div>
