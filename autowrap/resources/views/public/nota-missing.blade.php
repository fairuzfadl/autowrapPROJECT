{{-- S20 saat tautan nota tidak dikenal: satu jawaban untuk token salah bentuk maupun tidak ada, tanpa petunjuk tentang nota apa pun. --}}
<x-layouts.public title="Nota tidak ditemukan" :noindex="true">
    <h1 class="sr-only">Nota tidak ditemukan</h1>
    <x-empty-state
        icon="search"
        title="Nota tidak bisa dibuka"
        text="Tautan nota tidak ditemukan. Periksa kembali tautan dari WhatsApp, atau hubungi kami untuk meminta tautan yang benar."
    >
        <div class="flex flex-wrap justify-center gap-2">
            @if ($whatsapp !== '')
                <x-button :href="'https://wa.me/'.$whatsapp" variant="secondary" target="_blank" rel="noopener noreferrer">Hubungi WhatsApp<span class="sr-only"> (tab baru)</span></x-button>
            @endif
            <x-button :href="route('beranda')">Kembali ke beranda</x-button>
        </div>
    </x-empty-state>
</x-layouts.public>
