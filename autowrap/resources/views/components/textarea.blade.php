{{--
  Multi-line text with label above, optional help text, error below. Same anatomy as <x-input>.
  Props:
    name      string   required; also used for old() and the $errors bag
    label     string   required, visible label
    value     mixed    default value; old($name) wins after a failed submit
    help      string|null   hint shown under the label, linked via aria-describedby
    error     string|null   override; defaults to $errors->first($name)
    optional  bool     appends "(opsional)" to the label
    required  bool     sets the required attribute
    rows      int      visible lines, default 3
    id        string|null   defaults to the name; must be unique on the page
    restore   bool     default true. Set false on every copy of a field that shares its name with others on one page
                       (S14 has one form per claim): that copy then ignores old() and the error bag, so only the form
                       that was actually submitted shows the rejected text and its message.
  Passthrough: maxlength, placeholder, autocomplete, ...
  Use <form novalidate> and server validation so error text is Indonesian.
--}}
@props([
    'name',
    'label',
    'value' => null,
    'help' => null,
    'error' => null,
    'optional' => false,
    'required' => false,
    'rows' => 3,
    'id' => null,
    'restore' => true,
])

@php
    $id = $id ?: $name;
    $bag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $message = $error ?? ($restore ? $bag->first($name) : null);
    $current = $restore ? old($name, $value) : $value;
    $describedBy = trim(($help ? $id.'-help ' : '').($message ? $id.'-error' : ''));
    $classes = 'block w-full rounded-control border bg-surface-raised px-3 py-2 text-base text-ink placeholder:text-ink-2 '
        .($message ? 'border-danger' : 'border-control');
@endphp

<div>
    <label for="{{ $id }}" class="mb-1.5 block font-semibold text-ink">
        {{ $label }}@if ($optional) <span class="font-normal text-ink-2">(opsional)</span>@endif
    </label>

    @if ($help)
        <p id="{{ $id }}-help" class="mb-1.5 text-sm text-ink-2">{{ $help }}</p>
    @endif

    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($message) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => $classes]) }}
    >{{ $current }}</textarea>

    @if ($message)
        <p id="{{ $id }}-error" class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
            <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
            <span>{{ $message }}</span>
        </p>
    @endif
</div>
