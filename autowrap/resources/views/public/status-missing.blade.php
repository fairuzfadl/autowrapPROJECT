{{-- S4 saat token tidak dikenal (04-UIUX-FLOW F2): kalimat persis dari dokumen, tanpa membocorkan apa pun tentang pesanan. --}}
<x-layouts.public title="Tautan tidak ditemukan" current="status">
    <h1 class="sr-only">Tautan tidak ditemukan</h1>
    <x-empty-state
        icon="search"
        title="Status pesanan tidak bisa dibuka"
        text="Tautan tidak ditemukan. Periksa kembali tautan dari WhatsApp, atau cek dengan kode booking di beranda."
    >
        <x-button :href="route('beranda')">Kembali ke beranda</x-button>
    </x-empty-state>
</x-layouts.public>
