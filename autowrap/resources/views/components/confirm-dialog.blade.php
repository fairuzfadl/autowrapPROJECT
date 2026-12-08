{{--
  Konfirmasi destruktif (DESIGN.md bagian 8): <dialog role="alertdialog"> yang menyebut akibatnya, dengan "Batal" di satu sisi
  dan tombol merah garis luar di sisi lain. Tanpa JS dialog tampil sebagai bagian halaman (data-nojs-show), jadi aksinya
  tetap bisa dikonfirmasi dengan formulir biasa. Pemicu: <x-button data-js-only x-on:click="$dispatch('open-dialog', 'nama')">.
  Props:
    name     string  required; unik di halaman (satu dialog per baris: "nonaktifkan-pengguna-7")
    title    string  required; pertanyaan yang menyebut objeknya ("Nonaktifkan akun Dedi?")
    action   string  required; URL formulir
    method   string  POST (default) | PATCH | DELETE
    confirm  string  required; label tombol, memakai kata kerja yang sama dengan pemicunya
    loading  string  teks saat menyimpan, default "Memproses..."
    cancel   string  default "Batal"
  Slot: akibat tindakan, satu per baris; kalimat "tidak dapat dibatalkan" hanya bila memang begitu.
--}}
@props(['name', 'title', 'action', 'method' => 'POST', 'confirm', 'loading' => 'Memproses...', 'cancel' => 'Batal'])

<x-dialog :name="$name" :title="$title" data-nojs-show role="alertdialog" aria-describedby="{{ $name }}-isi">
    <div id="{{ $name }}-isi" class="space-y-3 text-base text-ink">
        {{ $slot }}
    </div>
    <form method="POST" action="{{ $action }}" class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        @csrf
        @if (strtoupper($method) !== 'POST')
            @method($method)
        @endif
        <x-button variant="secondary" data-js-only x-on:click="close()">{{ $cancel }}</x-button>
        <x-button type="submit" variant="danger-outline" :loadingText="$loading">{{ $confirm }}</x-button>
    </form>
</x-dialog>
