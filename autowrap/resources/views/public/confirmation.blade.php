<x-layouts.public title="Konfirmasi Pemesanan">
    <div class="space-y-6">
        <x-alert variant="success" title="Pesanan tersimpan">
            Jadwal Anda sudah terkunci. Simpan kode booking dan tautan status di bawah ini.
        </x-alert>

        {{-- 1. Kode booking besar dengan latar lakban + tombol Salin kode --}}
        <section aria-labelledby="judul-konfirmasi" class="rounded-card border border-line bg-surface-raised p-5">
            <h1 id="judul-konfirmasi" class="text-sm font-semibold uppercase tracking-wide text-ink-2">
                Kode booking Anda
            </h1>
            <div class="mt-2">
                <x-booking-code :code="$booking->booking_code" />
            </div>

            {{-- 2. Rel slot potongan --}}
            <div class="mt-5 border-t border-line pt-4">
                <p class="text-sm font-semibold text-ink">Jadwal terpilih</p>
                <p class="tnum mt-1 text-base font-semibold text-ink">
                    {{ $startLocal->locale('id')->isoFormat('ddd, D MMM YYYY') }} ·
                    {{ $startLocal->format('H.i') }}–{{ $endLocal->format('H.i') }} WIB ·
                    {{ $booking->service->name }} ({{ $booking->car_size->label() }})
                </p>

                <div class="mt-3 flex flex-wrap gap-1.5" aria-label="Potongan rel slot {{ $slotCount }} blok 30 menit">
                    @foreach ($booking->slots->sortBy('slot_start') as $slot)
                        <span class="tnum inline-flex items-center rounded-control border border-accent-on bg-accent px-2.5 py-1 font-mono text-xs font-medium text-accent-on">
                            {{ $slot->slot_start->timezone('Asia/Jakarta')->format('H.i') }}
                        </span>
                    @endforeach
                </div>
                <p class="mt-1.5 text-xs text-ink-2">
                    {{ $slotCount }} blok × 30 menit ({{ $booking->service->duration_minutes }} menit).
                </p>
            </div>

            {{-- 3. Rincian plat, harga, pembayaran --}}
            <dl class="mt-5 space-y-3 border-t border-line pt-4 text-sm">
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-ink-2">Plat nomor</dt>
                    <dd><x-plate :number="$booking->vehicle->plate_number" /></dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-ink-2">Atas nama</dt>
                    <dd class="font-semibold text-ink">{{ $booking->customer->name }}</dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-ink-2">Estimasi biaya</dt>
                    <dd class="text-base font-bold text-ink"><x-money :amount="$booking->price" /></dd>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-ink-2">Pembayaran</dt>
                    <dd class="font-semibold text-ink">Bayar di tempat</dd>
                </div>
            </dl>

            {{-- 4. Aksi utama & sekunder --}}
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-button :href="$statusUrl" variant="primary" class="sm:flex-1">
                    Lihat status pesanan
                </x-button>
                <x-button :href="$saveToOwnWaUrl" variant="secondary" target="_blank" rel="noopener" class="sm:flex-1">
                    Simpan tautan ke WhatsApp saya
                </x-button>
            </div>
        </section>

        {{-- 5. Catatan ubah jadwal / batal (SRS 2.5) --}}
        <div class="rounded-card border border-line bg-surface-raised p-4 text-sm text-ink-2">
            <p>
                Ingin ubah jadwal atau batal? Hubungi kasir
                @if ($contactCashierUrl)
                    di <a href="{{ $contactCashierUrl }}" target="_blank" rel="noopener" class="font-semibold text-action underline hover:text-action-hover">WhatsApp {{ $businessWhatsapp }}</a>.
                @else
                    secara langsung di bengkel.
                @endif
            </p>
            <p class="mt-2">
                <a href="{{ route('beranda') }}" class="font-semibold text-action hover:text-action-hover">
                    Kembali ke beranda
                </a>
            </p>
        </div>
    </div>
</x-layouts.public>
