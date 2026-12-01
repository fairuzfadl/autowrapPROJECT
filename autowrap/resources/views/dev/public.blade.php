{{-- Public layout sample. Not routed here. --}}
<x-layouts.public title="Contoh halaman publik">
    <h1 class="text-2xl font-bold">Booking sekarang</h1>
    <p class="mt-1 text-ink-2">Satu kolom, lebar maksimal 640 px pada tablet.</p>

    <form class="mt-6 space-y-4" novalidate>
        <x-input name="nama" label="Nama" autocomplete="name" :required="true" />
        <x-input name="wa" label="Nomor WhatsApp" type="tel" inputmode="tel" autocomplete="tel" help="Diawali 08 atau 62, contoh 081234567890." :required="true" />
        <x-button type="submit" loading-text="Menyimpan...">Pesan</x-button>
    </form>

    <x-slot:footer>
        <p>Jam buka, alamat, dan WhatsApp diisi dari Pengaturan usaha.</p>
    </x-slot:footer>
</x-layouts.public>
