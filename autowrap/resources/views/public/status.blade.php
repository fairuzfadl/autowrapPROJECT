{{--
  S4 Status pengerjaan (publik, tanpa login): diakses dengan tautan bertoken. Layout satu kolom, nyaman di 360 px.
  resources/js/status-page.js memperbarui isi tiap 30 detik saat halaman terbuka (diam saat tab tersembunyi).
--}}
<x-layouts.public title="Status pengerjaan" current="status" :wide="true">
    <div x-data="statusPage(@js([
        'pollUrl' => route('status.data', $trackingToken),
        'interval' => 30000,
        'updatedAt' => $updatedAt,
        'stageLabel' => $stageLabel,
        'hash' => $hash,
    ]))">
        <div data-status-region>
            @include('public.partials.status-body')
        </div>

        <div class="mt-4" x-show="offline" x-cloak>
            <x-alert variant="warning">Koneksi terputus. Data mungkin tidak terbaru.</x-alert>
        </div>

        <p class="mt-4 text-sm text-ink-2">Diperbarui <span class="tnum" x-text="updatedAt">{{ $updatedAt }}</span></p>
        <div class="sr-only" role="status" aria-live="polite" aria-atomic="true" x-text="announcement"></div>

        <noscript>
            <p class="mt-2 text-sm text-ink-2">Muat ulang halaman ini untuk melihat tahap terbaru.</p>
        </noscript>
    </div>
</x-layouts.public>
