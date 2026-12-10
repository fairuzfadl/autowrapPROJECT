{{--
  S1 Beranda (FR-23, UC-03), mengikuti mockup SDD Gambar 5.1: header dengan navigasi, bagian atas dua kolom,
  Layanan Kami, Cara Memesan, Cek Status + Jam Buka dan Lokasi, footer.
  Pengganti "Foto banner": potongan rel slot dengan jam kosong yang sebenarnya (signature, DESIGN.md 4), karena
  belum ada foto hasil kerja 317 Autowrap dan foto stok mobil dilarang (DESIGN.md 12).
--}}
@php
    $hours = str_replace(':', '.', $openTime).'–'.str_replace(':', '.', $closeTime);
    $railShown = $rail ? array_slice($rail['slots'], 0, 12) : [];
    $railMore = $rail ? count($rail['slots']) - count($railShown) : 0;
    $railTitle = match (true) {
        $rail === null => null,
        $rail['is_today'] => 'Jam kosong hari ini',
        $rail['day']->isSameDay(now(\App\Support\TimeHelper::TIMEZONE)->addDay()) => 'Jam kosong besok',
        default => 'Jam kosong '.$rail['day']->locale('id')->translatedFormat('l, j F'),
    };
    $navLink = 'touch hidden items-center rounded-control px-3 text-sm font-semibold text-ink-2 hover:bg-primary-50 hover:text-ink lg:inline-flex';
@endphp

<x-layouts.public title="Beranda" :bare="true">
    <x-slot:nav>
        <nav aria-label="Bagian beranda" class="contents">
            <a href="#layanan" class="{{ $navLink }}">Layanan</a>
            <a href="#cara-memesan" class="{{ $navLink }}">Cara Memesan</a>
            <a href="{{ route('beranda') }}#cek-status" class="{{ $navLink }}">Cek Status</a>
            <a href="#lokasi" class="{{ $navLink }}">Lokasi</a>
        </nav>
        <x-button :href="route('booking.create')" variant="primary" class="ml-2 hidden shrink-0 sm:inline-flex">Booking sekarang</x-button>
    </x-slot:nav>

    {{-- 1-2. Bagian atas --}}
    <section aria-labelledby="judul-beranda" class="border-b border-line">
        <div class="mx-auto grid w-full max-w-screen-sm gap-8 px-4 py-10 sm:py-12 lg:max-w-5xl lg:grid-cols-[minmax(0,1fr)_25rem] lg:items-center lg:gap-12 lg:py-16">
            <div>
                <h1 id="judul-beranda" class="text-balance text-3xl font-bold leading-tight tracking-tight text-ink sm:text-4xl">
                    Salon dan Detailing Mobil di Cimahi
                </h1>
                <p class="mt-4 max-w-md text-lg text-ink-2">
                    Pilih layanan, pilih jam kosong, dan pantau pengerjaan mobil Anda dari HP.
                </p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <x-button :href="route('booking.create')" variant="primary">Booking sekarang</x-button>
                    <x-button href="#layanan" variant="secondary">Lihat layanan</x-button>
                    {{-- Di HP navigasi header tersembunyi, jadi Cek status tetap terjangkau dari sini. --}}
                    <x-button href="#cek-status" variant="ghost" class="lg:hidden">Cek status pesanan</x-button>
                </div>
            </div>

            {{-- Rel slot: jam kosong yang sebenarnya, sama dengan yang tampil saat memesan. --}}
            <div class="rounded-card border border-line bg-surface-raised">
                @if ($rail)
                    <div class="border-b border-line px-4 py-3">
                        <h2 class="text-base font-bold text-ink">{{ $railTitle }}</h2>
                        <p class="mt-0.5 text-sm text-ink-2">
                            Untuk {{ $rail['service']['name'] }} ({{ $rail['service']['duration_label'] }}).
                            <span class="tnum font-semibold text-ink">{{ $rail['free'] }}</span> dari
                            <span class="tnum">{{ count($rail['slots']) }}</span> jam mulai masih kosong.
                        </p>
                    </div>
                    <ul class="grid grid-cols-4 gap-1.5 p-4 sm:grid-cols-6 lg:grid-cols-4" aria-label="{{ $railTitle }}">
                        @foreach ($railShown as $slot)
                            <li @class([
                                'flex min-h-11 flex-col items-center justify-center rounded-control border px-1 py-1.5 font-mono text-sm font-medium',
                                'border-control bg-surface-raised text-ink' => $slot['available'],
                                'hatch-full border-line bg-surface-sunken text-ink-2' => ! $slot['available'],
                            ])>
                                <span class="tnum">{{ str_replace(':', '.', $slot['time']) }}</span>
                                @if ($slot['available'])
                                    <span class="sr-only">kosong</span>
                                @else
                                    <span class="font-sans text-[11px] font-semibold">Penuh</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-line px-4 py-3">
                        <p class="flex items-center gap-4 text-xs text-ink-2">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="inline-block size-3.5 rounded border border-control bg-surface-raised"></span> Kosong
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="hatch-full inline-block size-3.5 rounded border border-line bg-surface-sunken"></span> Penuh
                            </span>
                            @if ($railMore > 0)
                                <span class="tnum">+{{ $railMore }} jam lagi</span>
                            @endif
                        </p>
                        <a href="{{ route('booking.create', ['layanan' => $rail['service']['id']]) }}"
                           class="touch inline-flex items-center text-sm font-semibold text-action hover:text-action-hover">
                            Pilih jam
                        </a>
                    </div>
                @else
                    <div class="px-4 py-6">
                        <h2 class="text-base font-bold text-ink">Jam kosong</h2>
                        <p class="mt-1 text-sm text-ink-2">Pilih layanan dan tanggal di halaman booking untuk melihat jam yang masih kosong.</p>
                    </div>
                @endif
            </div>
        </div>
    </section>

    {{-- 3. Layanan Kami --}}
    <section id="layanan" aria-labelledby="judul-layanan" class="scroll-mt-4 border-b border-line bg-surface-raised">
        <div class="mx-auto w-full max-w-screen-sm px-4 py-10 sm:py-12 lg:max-w-5xl">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="judul-layanan" class="text-2xl font-bold text-ink">Layanan Kami</h2>
                <p class="text-sm text-ink-2">Harga menyesuaikan ukuran mobil: Kecil, Sedang, Besar (SUV).</p>
            </div>

            @if ($services->isEmpty())
                <div class="mt-6">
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
                <ul class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($services as $service)
                        <li>
                            <a href="{{ route('booking.create', ['layanan' => $service['id']]) }}"
                               class="group flex h-full flex-col rounded-card border border-line bg-surface-raised p-4 hover:border-action focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus">
                                <h3 class="text-lg font-bold text-ink">{{ $service['name'] }}</h3>
                                <p class="mt-1 text-sm text-ink-2">Durasi <span class="tnum">{{ $service['duration_label'] }}</span></p>
                                <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-ink-2">Mulai dari</p>
                                <p class="tnum text-xl font-bold text-ink"><x-money :amount="$service['starting_price']" /></p>
                                <span class="mt-auto pt-4 text-sm font-semibold text-action group-hover:text-action-hover">
                                    Pesan layanan ini<span class="sr-only">: {{ $service['name'] }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- 4. Cara Memesan --}}
    <section id="cara-memesan" aria-labelledby="judul-cara" class="scroll-mt-4 border-b border-line">
        <div class="mx-auto w-full max-w-screen-sm px-4 py-10 sm:py-12 lg:max-w-5xl">
            <h2 id="judul-cara" class="text-2xl font-bold text-ink">Cara Memesan</h2>
            <ol class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    'Pilih layanan dan ukuran mobil',
                    'Pilih tanggal dan jam kosong',
                    'Isi data dan kirim pesanan',
                    'Terima kode booking',
                ] as $i => $step)
                    <li class="flex gap-3 rounded-card border border-line bg-surface-raised p-4 lg:flex-col lg:gap-2">
                        <span aria-hidden="true" class="font-mono text-3xl font-medium leading-none text-action">{{ $i + 1 }}</span>
                        <span class="text-base font-semibold text-ink">{{ $step }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- 5-6. Cek Status + Jam Buka dan Lokasi --}}
    @php
        $lookupError = $errors->has('lookup') || $errors->has('kode') || $errors->has('digit')
            ? (string) collect($errors->all())->unique()->first()
            : null;
    @endphp
    <div class="bg-surface-raised">
        <div class="mx-auto grid w-full max-w-screen-sm gap-10 px-4 py-10 sm:py-12 lg:max-w-5xl lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-16">
            {{-- Cek status (FR-23.3, T-311): dua isian agar kode booking saja tidak cukup untuk menebak pesanan orang lain.
                 Semua kegagalan dijawab satu kalimat; isian yang kosong dijawab terpisah karena tidak membuka data apa pun. --}}
            <section id="cek-status" aria-labelledby="judul-cek-status" class="scroll-mt-4">
                <h2 id="judul-cek-status" class="text-2xl font-bold text-ink">Cek Status Pesanan</h2>
                <p class="mt-2 text-base text-ink-2">
                    Masukkan kode booking dan 4 digit terakhir nomor WhatsApp yang dipakai saat memesan.
                </p>

                @if ($lookupError)
                    <x-alert variant="danger" id="cek-status-error" class="mt-4">{{ $lookupError }}</x-alert>
                @endif

                <form method="POST" action="{{ route('status.cek') }}" novalidate class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-end">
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

            <section id="lokasi" aria-labelledby="judul-lokasi" class="scroll-mt-4">
                <h2 id="judul-lokasi" class="text-2xl font-bold text-ink">Jam Buka dan Lokasi</h2>
                <dl class="mt-4 space-y-4 text-base">
                    <div class="flex gap-3">
                        <dt><x-icon name="clock" class="mt-0.5 size-5 text-ink-2" /><span class="sr-only">Jam buka</span></dt>
                        <dd>
                            <span class="tnum font-semibold text-ink">
                                {{ $closedDaysLabel ? 'Buka' : 'Setiap hari,' }} {{ $hours }} WIB
                            </span>
                            @if ($closedDaysLabel)
                                <span class="block text-sm text-ink-2">Tutup: {{ $closedDaysLabel }}</span>
                            @endif
                        </dd>
                    </div>
                    @if ($address !== '')
                        <div class="flex gap-3">
                            <dt><x-icon name="map-pin" class="mt-0.5 size-5 text-ink-2" /><span class="sr-only">Alamat</span></dt>
                            <dd class="text-ink-2">
                                <span>{{ $address }}</span>
                                @if ($mapUrl !== '')
                                    <a href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer"
                                       class="mt-1 inline-flex items-center text-sm font-semibold text-action underline hover:text-action-hover">
                                        Lihat di peta
                                    </a>
                                @endif
                            </dd>
                        </div>
                    @endif
                    @if ($areaCount > 0)
                        <div class="flex gap-3">
                            <dt><x-icon name="wrench" class="mt-0.5 size-5 text-ink-2" /><span class="sr-only">Kapasitas</span></dt>
                            <dd class="text-ink-2"><span class="tnum">{{ $areaCount }}</span> area kerja, jadwal per 30 menit</dd>
                        </div>
                    @endif
                </dl>
                @if ($whatsapp !== '')
                    <x-button :href="'https://wa.me/'.$whatsapp" variant="secondary" target="_blank" rel="noopener" class="mt-5">
                        Tanya lewat WhatsApp
                    </x-button>
                @endif
            </section>
        </div>
    </div>

    <x-slot:footer>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <p>&copy; {{ now()->year }} {{ $businessName }}, Cimahi</p>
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
