{{--
  Button or link styled as a button.
  Props:
    variant      primary | secondary | danger-outline | ghost      default primary
    size         md (44px) | lg (56px, teknisi, full width)         default md
    href         string|null   renders <a> when set, else <button>
    type         button | submit | reset                            default button (ignored for <a>)
    loading      bool    show the loading state now (spinner + loading-text, aria-busy)
    loadingText  string|null  text shown while busy, e.g. "Menyimpan...". When set on a submit
                  button, resources/js/forms.js swaps to it on submit and blocks a second submit.
    disabled     bool    <button> only. Always show the reason near the button (04-UIUX-FLOW 5).
  Any other attribute (name, value, form, x-on:click, ...) is passed through.
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'loading' => false,
    'loadingText' => null,
    'disabled' => false,
])

@php
    $variants = [
        'primary' => 'bg-action text-action-on border border-transparent hover:bg-action-hover',
        'secondary' => 'bg-surface-raised text-action border border-action hover:bg-primary-50 hover:text-action-hover',
        'danger-outline' => 'bg-surface-raised text-danger border border-danger hover:bg-danger-bg',
        'ghost' => 'bg-transparent text-action border border-transparent hover:bg-primary-50 hover:text-action-hover',
    ];
    $sizes = [
        'md' => 'touch px-4 py-2 text-base',
        'lg' => 'touch-lg px-6 py-3 text-lg w-full',
    ];
    $classes = 'inline-flex items-center justify-center gap-2 rounded-control font-semibold leading-tight text-center transition-colors duration-fast '
        .($variants[$variant] ?? $variants['primary']).' '
        .($sizes[$size] ?? $sizes['md']).' '
        .'disabled:cursor-not-allowed disabled:border-line disabled:bg-surface-sunken disabled:text-ink-2 aria-disabled:cursor-not-allowed';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}"
        {{ $attributes->merge(['class' => $classes]) }}
        @if ($disabled) disabled @endif
        @if ($loading) aria-busy="true" aria-disabled="true" @endif
        @if ($loadingText !== null) data-loading-text @endif>
        @if ($loadingText !== null)
            <span data-btn-label @class(['hidden' => $loading])>{{ $slot }}</span>
            <span data-btn-loading @class(['inline-flex items-center gap-2', 'hidden' => ! $loading])>
                <x-icon name="loader" class="size-5 shrink-0 animate-spin" />
                {{ $loadingText }}
            </span>
        @else
            {{ $slot }}
        @endif
    </button>
@endif
