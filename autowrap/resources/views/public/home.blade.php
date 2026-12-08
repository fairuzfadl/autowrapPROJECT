<x-layouts.public title="Beranda" :wide="true">
    <section class="border-b border-line pb-6 sm:pb-8">
        <p class="font-mono text-sm font-medium uppercase tracking-wide text-ink-2">Salon &amp; Detailing Mobil · Cimahi</p>
        <h1 class="mt-2 text-2xl font-bold tracking-tight text-ink sm:text-3xl">
            Pesan jadwal detailing tanpa antre bentrok
        </h1>
        <p class="mt-2 max-w-xl text-base text-ink-2">
            Pilih layanan, ukuran mobil, dan jam yang masih kosong. Harga dan perkiraan selesai tampil sebelum Anda memesan.
        </p>

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <x-button :href="route('booking.create')" variant="primary">
                Booking sekarang
            </x-button>
            <x-button href="#layanan" variant="secondary">
                Lihat layanan
            </x-button>
            <x-button href="#cek-status" variant="ghost">
                Cek status pesanan
            </x-button>
        </div>

        <dl class="mt-6 grid grid-cols-1 gap-3 border-t border-line pt-4 text-sm sm:grid-cols-2">
            <div>
                <dt class="font-semibold text-ink">Jam operasional</dt>
                <dd class="tnum text-ink-2">Setiap hari, {{ str_replace(':', '.', $openTime) }}–{{ str_replace(':', '.', $closeTime) }} WIB</dd>
            </div>
            @if ($address !== '')
                <div>
                    <dt class="font-semibold text-ink">Lokasi</dt>
                    <dd class="text-ink-2">{{ $address }}</dd>
                </div>
            @endif
        </dl>
    </section>

    <section id="layanan" aria-labelledby="judul-layanan" class="pt-6 sm:pt-8">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="judul-layanan" class="text-xl font-bold text-ink">Layanan dan harga mulai</h2>
            <p class="text-sm text-ink-2">Harga menyesuaikan ukuran mobil: Kecil, Sedang, Besar (SUV).</p>
        </div>

        @if ($services->isEmpty())
            <div class="mt-4">
                <x-empty-state
                    title="Daftar layanan sedang diperbarui"
                    text="Daftar layanan sedang diperbarui. Hubungi kami di WhatsApp untuk info jadwal dan harga."
                >
                    @if ($whatsapp !== '')
                        <x-button :href="'https://wa.me/'.$whatsapp" variant="secondary" target="_blank" rel="noopener">
                            Hubungi WhatsApp
                        </x-button>
                    @endif
                </x-empty-state>
            </div>
        @else
            <ul class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($services as $service)
                    <li class="flex flex-col justify-between rounded-card border border-line bg-surface-raised p-4">
                        <div>
                            <h3 class="text-lg font-bold text-ink">{{ $service['name'] }}</h3>
                            <p class="mt-1 text-sm text-ink-2">
                                Estimasi durasi: <span class="tnum font-semibold text-ink">{{ $service['duration_label'] }}</span>
                            </p>
                        </div>

                        <div class="mt-4 flex items-end justify-between gap-3 border-t border-line pt-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-ink-2">Mulai dari</p>
                                <p class="text-lg font-bold text-ink">
                                    <x-money :amount="$service['starting_price']" />
                                </p>
                            </div>

                            <x-button
                                :href="route('booking.create', ['layanan' => $service['id']])"
                                variant="secondary"
                            >
                                Pilih
                            </x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Cek status (FR-23.3, T-311): dua isian agar kode booking saja tidak cukup untuk menebak pesanan orang lain.
         Semua kegagalan dijawab satu kalimat; isian yang kosong dijawab terpisah karena tidak membuka data apa pun. --}}
    @php
        $lookupError = $errors->has('lookup') || $errors->has('kode') || $errors->has('digit')
            ? (string) collect($errors->all())->unique()->first()
            : null;
    @endphp
    <section id="cek-status" aria-labelledby="judul-cek-status" class="mt-8 border-t border-line pt-6 sm:pt-8">
        <h2 id="judul-cek-status" class="text-xl font-bold text-ink">Cek status pesanan</h2>
        <p class="mt-1 max-w-xl text-base text-ink-2">
            Masukkan kode booking dan 4 digit terakhir nomor WhatsApp yang dipakai saat memesan.
        </p>

        @if ($lookupError)
            <x-alert variant="danger" id="cek-status-error" class="mt-4 max-w-xl">{{ $lookupError }}</x-alert>
        @endif

        <form method="POST" action="{{ route('status.cek') }}" novalidate class="mt-4 grid max-w-xl gap-4 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:items-end">
            @csrf
            {{-- error="" mematikan pesan per kolom: satu pesan umum di atas, kedua kolom ditandai tidak valid dan merujuknya. --}}
            <x-input name="kode" id="cek-kode" label="Kode booking" error="" required
                autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="BK-261207-7K3P" class="font-mono uppercase"
                :aria-invalid="$lookupError ? 'true' : null"
                :aria-describedby="$lookupError ? 'cek-status-error' : null" />
            <x-input name="digit" id="cek-digit" label="4 digit terakhir WhatsApp" error="" required
                inputmode="numeric" autocomplete="off" maxlength="4" placeholder="7890" class="tnum"
                :aria-invalid="$lookupError ? 'true' : null"
                :aria-describedby="$lookupError ? 'cek-status-error' : null" />
            <x-button type="submit" loadingText="Memeriksa...">Cek status</x-button>
        </form>
    </section>

    <x-slot:footer>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="space-y-0.5">
                <p class="font-semibold text-ink">{{ $businessName }}</p>
                <p class="tnum">Buka {{ str_replace(':', '.', $openTime) }}–{{ str_replace(':', '.', $closeTime) }} WIB{{ $address !== '' ? ' · '.$address : '' }}</p>
            </div>
            <div class="flex items-center gap-4">
                @if ($whatsapp !== '')
                    <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="touch inline-flex items-center font-semibold text-action hover:text-action-hover">
                        WhatsApp
                    </a>
                @endif
                <a href="/login" class="touch inline-flex items-center font-semibold text-ink-2 hover:text-ink">
                    Masuk staf
                </a>
            </div>
        </div>
    </x-slot:footer>
</x-layouts.public>
