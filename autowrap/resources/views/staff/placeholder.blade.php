{{-- Penanda halaman awal per peran sampai layar aslinya dibangun. --}}
<x-layouts.staff :title="$screen" :role="$role" :active="$active">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <h1 class="text-2xl font-bold">{{ $screen }}</h1>

    <x-empty-state
        class="mt-6"
        icon="clock"
        title="Layar ini belum tersedia"
        text="Layar ini akan dibuat di sprint berikutnya."
    />
</x-layouts.staff>
