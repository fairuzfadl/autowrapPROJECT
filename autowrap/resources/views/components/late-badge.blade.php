{{--
  "Terlambat" marker (warning triangle + text). Separate from the stage; the row also gets a red left border
  in the queue table. No props.
--}}
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 whitespace-nowrap rounded-pill border border-stage-terlambat bg-stage-terlambat-bg px-2.5 py-1 text-sm font-semibold text-stage-terlambat']) }}>
    <x-icon name="alert-triangle" class="size-4 shrink-0" />
    Terlambat
</span>