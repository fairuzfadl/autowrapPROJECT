{{-- S3 Konfirmasi pemesanan (mockup SDD Gambar 5.3): 1 pita berhasil, 2 kode booking besar, 3 rincian,
     4 Lihat status pengerjaan + Kembali ke beranda. --}}
<x-layouts.public title="Konfirmasi Pemesanan" current="booking">
    <div class="space-y-4">
        <p role="status" class="flex items-center justify-center gap-2 rounded-card bg-success px-4 py-3 text-center font-semibold text-white">
            <x-icon name="check-circle" class="size-5" />
            Pesanan Anda berhasil disimpan
        </p>

        <section aria-labelledby="judul-konfirmasi" class="rounded-card border border-line bg-surface-sunken px-4 py-6 text-center">
            <h1 id="judul-konfirmasi" class="text-sm font-semibold text-ink-2">Kode booking</h1>
            <div class="mt-2 flex justify-center">
                <x-booking-code :code="$booking->booking_code" />
            </div>
            <p class="mt-2 text-sm text-ink-2">Jadwal Anda sudah terkunci.</p>
        </section>

        <section aria-label="Rincian pesanan" class="rounded-card border border-line bg-surface-raised px-4 sm:px-5">
            <dl class="divide-y divide-line text-base">
                <div class="grid gap-1 py-3 sm:grid-cols-[9rem_minmax(0,1fr)]">
                    <dt class="text-sm text-ink-2">Layanan</dt>
                    <dd class="font-semibold text-ink">{{ $booking->service->name }} ({{ $booking->car_size->label() }})</dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[9rem_minmax(0,1fr)]">
                    <dt class="text-sm text-ink-2">Jadwal</dt>
                    <dd class="text-ink">
                        <span class="tnum">{{ $startLocal->locale('id')->isoFormat('dddd, D MMM YYYY') }}, {{ $startLocal->format('H.i') }}–{{ $endLocal->format('H.i') }} WIB</span>
                        <span class="mt-2 flex flex-wrap gap-1" aria-label="{{ $slotCount }} blok 30 menit">
                            @foreach ($booking->slots->sortBy('slot_start') as $slot)
                                <span class="tnum inline-flex items-center rounded-control border border-accent-on bg-accent px-2 py-0.5 font-mono text-xs font-medium text-accent-on">
                                    {{ $slot->slot_start->timezone('Asia/Jakarta')->format('H.i') }}
                                </span>
                            @endforeach
                        </span>
                    </dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[9rem_minmax(0,1fr)] sm:items-center">
                    <dt class="text-sm text-ink-2">Plat nomor</dt>
                    <dd><x-plate :number="$booking->vehicle->plate_number" /></dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[9rem_minmax(0,1fr)]">
                    <dt class="text-sm text-ink-2">Atas nama</dt>
                    <dd class="text-ink">{{ $booking->customer->name }}</dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[9rem_minmax(0,1fr)]">
                    <dt class="text-sm text-ink-2">Harga</dt>
                    <dd class="text-ink"><span class="tnum text-lg font-bold"><x-money :amount="$booking->price" /></span> <span class="text-sm text-ink-2">· bayar di tempat</span></dd>
                </div>
            </dl>
        </section>

        <div class="flex flex-col gap-3 sm:flex-row sm:justify-center">
            <x-button :href="$statusUrl" variant="primary">Lihat status pengerjaan</x-button>
            <x-button :href="route('beranda')" variant="secondary">Kembali ke beranda</x-button>
        </div>
        <p class="text-center text-sm text-ink-2">
            Simpan kode booking dan tautan status Anda.
            <a href="{{ $saveToOwnWaUrl }}" target="_blank" rel="noopener" class="font-semibold text-action underline hover:text-action-hover">Simpan tautan ke WhatsApp saya</a>
        </p>

        <p class="border-t border-line pt-4 text-center text-sm text-ink-2">
            Ingin ubah jadwal atau batal? Hubungi kasir
            @if ($contactCashierUrl)
                di <a href="{{ $contactCashierUrl }}" target="_blank" rel="noopener" class="font-semibold text-action underline hover:text-action-hover">WhatsApp {{ $businessWhatsapp }}</a>.
            @else
                secara langsung di bengkel.
            @endif
        </p>
    </div>
</x-layouts.public>
