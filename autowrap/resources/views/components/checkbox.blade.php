{{--
  Checkbox with a 44px-tall label hit area. Label text comes from the slot (so it may contain a link)
  or from the label prop.
  Props:
    name      string   required
    label     string|null   plain label; use the slot for markup
    value     string   submitted value, default "1"
    checked   bool     default state; old($name) wins after a failed submit (only reliable when the default is unchecked)
    help      string|null   extra line under the label
    optional  bool     appends "(opsional)"
    error     string|null   override; defaults to $errors->first($name)
    id        string|null   defaults to the name
  Consent checkboxes must never default to checked.
--}}
@props([
    'name',
    'label' => null,
    'value' => '1',
    'checked' => false,
    'help' => null,
    'optional' => false,
    'error' => null,
    'id' => null,
])

@php
    $id = $id ?: $name;
    $bag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $message = $error ?? $bag->first($name);
    $isChecked = old($name) !== null ? (string) old($name) === (string) $value : (bool) $checked;
    $describedBy = trim(($help ? $id.'-help ' : '').($message ? $id.'-error' : ''));
@endphp

<div>
    <label for="{{ $id }}" class="flex min-h-touch cursor-pointer items-start gap-3 py-2.5">
        <input
            id="{{ $id }}"
            type="checkbox"
            name="{{ $name }}"
            value="{{ $value }}"
            @checked($isChecked)
            @if ($message) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => 'mt-0.5 size-6 shrink-0 cursor-pointer accent-primary-700']) }}
        >
        <span class="text-base text-ink">
            {{ $label }}{{ $slot }}@if ($optional) <span class="text-ink-2">(opsional)</span>@endif
        </span>
    </label>

    @if ($help)
        <p id="{{ $id }}-help" class="-mt-1.5 pl-9 text-sm text-ink-2">{{ $help }}</p>
    @endif

    @if ($message)
        <p id="{{ $id }}-error" class="mt-1 flex items-start gap-1.5 pl-9 text-sm font-semibold text-danger">
            <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $message }}</span>
        </p>
    @endif
</div>
