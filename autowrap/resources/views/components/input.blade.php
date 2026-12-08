{{--
  Text input with label above, optional help text, error below.
  Props:
    name      string   required; also used for old() and the $errors bag
    label     string   required, visible label
    type      string   default text. type=password adds a "Tampilkan/Sembunyikan" toggle and never re-fills
    value     mixed    default value; old($name) wins after a failed submit
    help      string|null   hint shown under the label, linked via aria-describedby
    error     string|null   override; defaults to $errors->first($name)
    optional  bool     appends "(opsional)" to the label
    required  bool     sets the required attribute
    size      md | lg  lg = 56px height (teknisi)
    id        string|null   defaults to the name
    restore   bool     default true. false ignores old() and the error bag, for one of several same-name fields on a page
                       (see <x-textarea>): S18/S19 rename forms, one per row
  Passthrough: inputmode, autocomplete, autocapitalize, placeholder, maxlength, pattern, ...
  Use <form novalidate> and server validation so error text is Indonesian.
--}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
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
    $isPassword = $type === 'password';
    $current = $isPassword ? null : ($restore ? old($name, $value) : $value);
    $describedBy = trim(($help ? $id.'-help ' : '').($message ? $id.'-error' : ''));
    $inputClasses = 'block w-full rounded-control border bg-surface-raised px-3 py-2 text-base text-ink placeholder:text-ink-2 '
        .($size === 'lg' ? 'touch-lg' : 'touch').' '
        .($message ? 'border-danger' : 'border-control').' '
        .($isPassword ? 'pr-28' : '')
        .' disabled:cursor-not-allowed disabled:bg-surface-sunken disabled:text-ink-2';
@endphp

<div @if ($isPassword) x-data="{ show: false }" @endif>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold text-ink">
        {{ $label }}@if ($optional) <span class="font-normal text-ink-2">(opsional)</span>@endif
    </label>

    @if ($help)
        <p id="{{ $id }}-help" class="mb-1.5 text-sm text-ink-2">{{ $help }}</p>
    @endif

    <div class="relative">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($isPassword) x-bind:type="show ? 'text' : 'password'" @endif
            @if ($current !== null && $current !== '') value="{{ $current }}" @endif
            @if ($required) required @endif
            @if ($message) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $inputClasses]) }}
        >
        @if ($isPassword)
            <button type="button"
                class="touch absolute inset-y-0 right-0 rounded-control px-3 text-base font-semibold text-action hover:text-action-hover"
                x-on:click="show = ! show"
                x-bind:aria-pressed="show.toString()"
                aria-pressed="false"
                aria-controls="{{ $id }}">
                <span x-text="show ? 'Sembunyikan' : 'Tampilkan'">Tampilkan</span>
                <span class="sr-only"> kata sandi</span>
            </button>
        @endif
    </div>

    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
            <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $message }}</span>
        </p>
    @endif
</div>
