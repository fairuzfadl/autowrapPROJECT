{{--
  Native select with label above, help, error below.
  Props:
    name         string   required
    label        string   required
    options      array    [value => label]; or pass <option> elements in the slot instead
    selected     mixed    default selected value; old($name) wins after a failed submit
    placeholder  string|null  adds a first empty option with this text
    help, error, optional, required, size, id   same as <x-input>
    restore      bool     default true. false ignores old() and the error bag, for one of several same-name fields on a page
                  (see <x-textarea>).
--}}
@props([
    'name',
    'label',
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'help' => null,
    'error' => null,
    'optional' => false,
    'required' => false,
    'size' => 'md',
    'id' => null,
    'restore' => true,
])

@php
    $id = $id ?: $name;
    $bag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $message = $error ?? ($restore ? $bag->first($name) : null);
    $current = $restore ? old($name, $selected) : $selected;
    $describedBy = trim(($help ? $id.'-help ' : '').($message ? $id.'-error' : ''));
    $selectClasses = 'block w-full appearance-none rounded-control border bg-surface-raised py-2 pl-3 pr-10 text-base text-ink '
        .($size === 'lg' ? 'touch-lg' : 'touch').' '
        .($message ? 'border-danger' : 'border-control');
@endphp

<div>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold text-ink">
        {{ $label }}@if ($optional) <span class="font-normal text-ink-2">(opsional)</span>@endif
    </label>

    @if ($help)
        <p id="{{ $id }}-help" class="mb-1.5 text-sm text-ink-2">{{ $help }}</p>
    @endif

    <div class="relative">
        <select
            id="{{ $id }}"
            name="{{ $name }}"
            @if ($required) required @endif
            @if ($message) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $selectClasses]) }}
        >
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
            {{ $slot }}
        </select>
        <x-icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 size-5 -translate-y-1/2 text-ink-2" />
    </div>

    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
            <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $message }}</span>
        </p>
    @endif
</div>
