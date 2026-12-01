{{--
  Loading placeholder rows. Static (no shimmer) so it never moves; sized to match the loaded rows.
  Props:
    rows      int     default 3
    rowClass  string  height utility per row, default "h-12" (queue rows: "h-14")
    label     string  announced to screen readers, default "Memuat data"
--}}
@props(['rows' => 3, 'rowClass' => 'h-12', 'label' => 'Memuat data'])

<div role="status" {{ $attributes->merge(['class' => 'space-y-2']) }}>
    <span class="sr-only">{{ $label }}</span>
    @for ($i = 0; $i < $rows; $i++)
        <div aria-hidden="true" class="{{ $rowClass }} rounded-control border border-line bg-surface-sunken"></div>
    @endfor
</div>
