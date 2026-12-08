{{--
  E429 Terlalu banyak percobaan. Saat ini hanya cek status di beranda (5 percobaan per menit per IP, T-311) yang dibatasi,
  jadi halaman ini ke publik: menyebut berapa detik lagi dan jalan kembali, tanpa membuka isian yang sudah diketik.
--}}
@php
    $wait = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));
@endphp

<x-layouts.public title="Terlalu banyak percobaan">
    <h1 class="sr-only">Terlalu banyak percobaan</h1>
    <x-empty-state
        icon="clock"
        title="Terlalu banyak percobaan"
        :text="'Tunggu '.$wait.' detik, lalu coba lagi.'"
    >
        <x-button :href="route('beranda').'#cek-status'">Kembali ke cek status</x-button>
    </x-empty-state>
</x-layouts.public>
