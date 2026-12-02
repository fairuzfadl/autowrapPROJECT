{{--
  Konfirmasi "Foto sesudah belum diunggah" (UC-13), dibuka oleh resources/js/photo-guard.js untuk formulir tahap
  yang bertanda data-warn-after-photo. Hanya peringatan: kasir atau teknisi tetap boleh melanjutkan.
  Tanpa JS, server yang menahan lebih dulu (kunci flash confirm_after_photo, lihat partials/flash).
--}}
<x-dialog name="konfirmasi-foto" title="Konfirmasi tahap">
    <p class="text-base text-ink" x-text="$store.photoGuard.question"></p>

    <x-slot:actions>
        <x-button variant="secondary" x-on:click="$store.photoGuard.cancel(); close()">Batal</x-button>
        <x-button x-on:click="$store.photoGuard.confirm(); close()">
            <span x-text="$store.photoGuard.confirmLabel">Tetap lanjutkan</span>
        </x-button>
    </x-slot:actions>
</x-dialog>
