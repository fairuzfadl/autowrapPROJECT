{{--
  S7 Tugas saya (Teknisi): kartu kerja besar, satu tombol utama 56 px, unggah foto dengan progres terlihat.
  resources/js/tech-tasks.js menyegarkan daftar tiap 30 detik (diam saat tab tersembunyi, dialog terbuka, atau unggahan berjalan).
  Tanpa JS: foto dikirim lewat formulir biasa dengan tombol Unggah, tombol tahap adalah formulir PATCH biasa.
--}}
<x-layouts.staff title="Tugas saya" role="teknisi" active="tugas">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-screen-2xl"
        x-data="techTasks(@js([
            'pollUrl' => route('teknisi.tugas.data'),
            'interval' => 30000,
            'updatedAt' => $updatedAt,
            'stages' => $stages,
            'hash' => $hash,
        ]))">

        <h1 class="text-2xl font-bold sm:text-3xl">Halo, {{ $firstName }}</h1>

        <div class="mt-3 space-y-3">
            @include('partials.flash')
            <div x-show="offline" x-cloak>
                <x-alert variant="warning">Koneksi terputus. Data mungkin tidak terbaru.</x-alert>
            </div>
        </div>

        <p class="mt-3 text-sm text-ink-2">Diperbarui <span class="tnum" x-text="updatedAt">{{ $updatedAt }}</span></p>
        <div class="sr-only" role="status" aria-live="polite" aria-atomic="true" x-text="announcement"></div>

        <div class="mt-1" data-task-region x-on:change="onChange($event)" x-on:click="onClick($event)">
            @include('teknisi.partials.cards', ['tasks' => $tasks, 'flashTask' => $flashTask])
        </div>

        <div class="mt-6 flex flex-col gap-1 text-sm text-ink-2 sm:flex-row sm:justify-between">
            <p>Foto dikompres otomatis saat diunggah.</p>
            <p>Tahap Selesai hanya dapat diubah oleh Kasir.</p>
        </div>

        @include('partials.photo-warning-dialog')
    </div>
</x-layouts.staff>
