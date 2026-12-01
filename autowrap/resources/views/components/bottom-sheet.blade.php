{{--
  Same dialog as <x-dialog>, shaped as a bottom sheet on phones (slides up, 200ms) and a side panel
  from 1024px. Used for the walk-in form (S10).
  Props:
    name   string  required
    title  string  required
  Slots: default body, actions footer. Opening and closing work exactly as in <x-dialog>.
--}}
@props(['name', 'title'])

<x-dialog :name="$name" :title="$title" :sheet="true" {{ $attributes }}>
    {{ $slot }}
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
</x-dialog>
