<x-layouts.public title="Status Pengerjaan">
    @if ($booking === null)
        <x-empty-state
            title="Tautan tidak ditemukan"
            text="Tautan tidak ditemukan. Periksa kembali tautan dari WhatsApp, atau cek dengan kode booking di beranda."
        >
            <x-button :href="route('beranda')" variant="primary">Kembali ke beranda</x-button>
        </x-empty-state>
    @else
        <section class="rounded-card border border-line bg-surface-raised p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <x-plate :number="$booking->vehicle->plate_number" size="lg" />
                <x-stage-badge :stage="$booking->stage" />
            </div>
            <h1 class="mt-3 text-xl font-bold text-ink">{{ $booking->service->name }}</h1>
            <p class="tnum mt-1 text-sm text-ink-2">
                Perkiraan selesai {{ $booking->end_at->timezone('Asia/Jakarta')->format('H.i') }} WIB · Kode {{ $booking->booking_code }}
            </p>
            <p class="mt-4 text-sm text-ink-2">
                Linimasa tahap dan foto pengerjaan akan dilengkapi pada Sprint S2 (T-213).
            </p>
        </section>
    @endif
</x-layouts.public>
