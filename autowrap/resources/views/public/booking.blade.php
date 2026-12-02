@php
    $slotTaken = session('slot_taken');
    $initialConsentData = old('consent_data') ? true : false;
    $initialConsentReminder = old('consent_reminder') ? true : false;
@endphp

<x-layouts.public title="Pesan Layanan" :wide="true">
    <div class="mb-5">
        <a href="{{ route('beranda') }}" class="touch -ml-2 inline-flex items-center gap-1.5 rounded-control px-2 text-sm font-semibold text-action hover:text-action-hover">
            <x-icon name="arrow-left" class="size-4" />
            Kembali ke beranda
        </a>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-ink">Pesan Layanan</h1>
        <p class="mt-1 text-base text-ink-2">Tanpa akun. Area kerja ditentukan otomatis sesuai jam yang masih kosong.</p>
    </div>

    @if ($services->isEmpty())
        <x-empty-state
            title="Belum ada layanan aktif"
            text="Belum ada layanan aktif. Hubungi kami di WhatsApp untuk menanyakan jadwal."
        >
            @if ($whatsapp !== '')
                <x-button :href="'https://wa.me/'.$whatsapp" variant="primary" target="_blank" rel="noopener">
                    Hubungi WhatsApp
                </x-button>
            @endif
        </x-empty-state>
    @else
        <div
            x-data="bookingForm({
                services: @js($serviceCatalog),
                slotsUrl: @js(route('booking.slots')),
                serviceId: @js($preselectedService),
                carSize: @js($preselectedSize),
                date: @js($preselectedDate),
                time: @js($preselectedTime),
                consentData: @js($initialConsentData),
                slotTaken: @js($slotTaken),
            })"
            x-init="init()"
            class="pb-28 lg:pb-0"
        >
            {{-- Panel bentrok jadwal (FR-03.2) --}}
            <template x-if="slotTaken && slotTaken.requested_time">
                <div class="mb-5 rounded-card border border-warning-border bg-warning-bg p-4" role="alert">
                    <div class="flex items-start gap-3">
                        <x-icon name="alert-triangle" class="mt-0.5 size-5 shrink-0 text-warning" />
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-ink">
                                Jam <span class="tnum" x-text="formatDotTime(slotTaken.requested_time)"></span> baru saja diambil pelanggan lain.
                            </p>
                            <p class="mt-1 text-sm text-ink-2">
                                Pilih salah satu jam kosong terdekat. Data Anda tetap tersimpan di formulir.
                            </p>
                            <template x-if="slotTaken.nearest_slots && slotTaken.nearest_slots.length > 0">
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <template x-for="alt in slotTaken.nearest_slots" :key="alt.time">
                                        <button
                                            type="button"
                                            class="touch rounded-control border border-action bg-surface-raised px-4 py-2 font-mono text-base font-medium text-action transition-colors duration-fast hover:bg-primary-50"
                                            x-on:click="pickSuggestedTime(alt.time)"
                                            x-text="formatDotTime(alt.time)"
                                        ></button>
                                    </template>
                                </div>
                            </template>
                            <template x-if="! slotTaken.nearest_slots || slotTaken.nearest_slots.length === 0">
                                <p class="mt-2 text-sm font-semibold text-ink">
                                    Tidak ada jam kosong tersisa pada tanggal ini. Silakan pilih tanggal lain di bawah.
                                </p>
                            </template>
                        </div>
                    </div>
                </div>
            </template>

            @if ($errors->any())
                <div class="mb-5">
                    <x-alert variant="danger" title="Periksa kembali isian formulir">
                        Beberapa kolom belum lengkap atau perlu diperbaiki. Isian lain tetap tersimpan.
                    </x-alert>
                </div>
            @endif

            <form
                id="form-booking"
                method="POST"
                action="{{ route('booking.store') }}"
                novalidate
                class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start"
            >
                @csrf
                <input type="hidden" name="service_id" :value="serviceId">
                <input type="hidden" name="car_size" :value="carSize">
                <input type="hidden" name="date" :value="date">
                <input type="hidden" name="time" :value="time">

                <div class="space-y-6 lg:col-span-8">
                    {{-- LANGKAH 1: Layanan & Ukuran Mobil --}}
                    <section aria-labelledby="langkah-1" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex size-6 items-center justify-center rounded-full bg-action font-mono text-xs font-medium text-action-on">1</span>
                            <h2 id="langkah-1" class="text-lg font-bold text-ink">Pilih layanan dan ukuran mobil</h2>
                        </div>

                        <fieldset class="mt-4">
                            <legend class="mb-2 text-sm font-semibold text-ink">Jenis layanan</legend>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Jenis layanan">
                                @foreach ($serviceCatalog as $item)
                                    <label
                                        class="touch flex cursor-pointer items-start justify-between gap-3 rounded-control border p-3 transition-colors duration-fast"
                                        :class="Number(serviceId) === {{ $item['id'] }}
                                            ? 'border-action bg-primary-50'
                                            : 'border-line bg-surface-raised hover:border-control'"
                                    >
                                        <span class="flex items-start gap-2.5">
                                            <input
                                                type="radio"
                                                name="service_radio"
                                                value="{{ $item['id'] }}"
                                                :checked="Number(serviceId) === {{ $item['id'] }}"
                                                x-on:change="selectService({{ $item['id'] }})"
                                                class="mt-1 size-5 shrink-0 accent-primary-700"
                                            >
                                            <span>
                                                <span class="block font-semibold text-ink">{{ $item['name'] }}</span>
                                                <span class="tnum block text-sm text-ink-2">
                                                    {{ $item['duration_minutes'] >= 60 ? intdiv($item['duration_minutes'], 60).' jam'.($item['duration_minutes'] % 60 ? ' '.($item['duration_minutes'] % 60).' menit' : '') : $item['duration_minutes'].' menit' }}
                                                </span>
                                            </span>
                                        </span>
                                        <span class="tnum shrink-0 text-right text-sm font-semibold text-ink">
                                            mulai <x-money :amount="$item['min_price']" />
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('service_id')
                                <p class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
                                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </fieldset>

                        <fieldset class="mt-5">
                            <legend class="mb-2 text-sm font-semibold text-ink">Ukuran mobil</legend>
                            <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Ukuran mobil">
                                @foreach ($carSizes as $size)
                                    <button
                                        type="button"
                                        role="radio"
                                        :aria-checked="(carSize === '{{ $size->value }}').toString()"
                                        x-on:click="selectSize('{{ $size->value }}')"
                                        class="touch rounded-control border px-3 py-2 text-center text-sm font-semibold transition-colors duration-fast sm:text-base"
                                        :class="carSize === '{{ $size->value }}'
                                            ? 'border-action bg-action text-action-on'
                                            : 'border-control bg-surface-raised text-ink hover:bg-surface-sunken'"
                                    >
                                        {{ $size->label() }}
                                    </button>
                                @endforeach
                            </div>
                            @error('car_size')
                                <p class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
                                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </fieldset>
                    </section>

                    {{-- LANGKAH 2 & 3: Tanggal dan Rel Slot Jam --}}
                    <section aria-labelledby="langkah-2" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex size-6 items-center justify-center rounded-full bg-action font-mono text-xs font-medium text-action-on">2</span>
                            <h2 id="langkah-2" class="text-lg font-bold text-ink">Pilih tanggal dan jam kosong</h2>
                        </div>

                        <div class="mt-4">
                            <p class="mb-2 text-sm font-semibold text-ink">7 hari ke depan</p>
                            <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                                @foreach ($quickDates as $qd)
                                    <button
                                        type="button"
                                        @if ($qd['is_closed']) disabled @endif
                                        x-on:click="selectDate('{{ $qd['date'] }}')"
                                        class="touch flex flex-col items-center justify-center rounded-control border px-2 py-2 text-center transition-colors duration-fast disabled:cursor-not-allowed disabled:border-line disabled:bg-surface-sunken disabled:text-ink-2"
                                        :class="date === '{{ $qd['date'] }}'
                                            ? 'border-action bg-action text-action-on'
                                            : 'border-line bg-surface-raised text-ink hover:border-control'"
                                    >
                                        <span class="text-xs font-semibold uppercase">{{ $qd['is_today'] ? 'Hari ini' : $qd['day_name'] }}</span>
                                        <span class="tnum text-base font-bold">{{ $qd['day_number'] }}</span>
                                        <span class="text-xs">{{ $qd['is_closed'] ? 'Tutup' : $qd['month_short'] }}</span>
                                    </button>
                                @endforeach
                            </div>

                            <div class="mt-3">
                                <label for="date_picker" class="mb-1 block text-sm font-semibold text-ink">
                                    Atau pilih tanggal lain <span class="font-normal text-ink-2">(maks. {{ $maxAdvanceDays }} hari ke depan)</span>
                                </label>
                                <input
                                    id="date_picker"
                                    type="date"
                                    min="{{ $minDate }}"
                                    max="{{ $maxDate }}"
                                    :value="date"
                                    x-on:change="selectDate($event.target.value)"
                                    class="touch block w-full max-w-xs rounded-control border border-control bg-surface-raised px-3 py-2 text-base text-ink"
                                >
                            </div>
                            @error('date')
                                <p class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
                                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        {{-- Rel Slot (Signature UI) --}}
                        <div class="mt-5 border-t border-line pt-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="text-sm font-semibold text-ink">Jam mulai tersedia</p>
                                <p class="text-xs text-ink-2">
                                    Jam operasional {{ str_replace(':', '.', $openTime) }}–{{ str_replace(':', '.', $closeTime) }} WIB
                                </p>
                            </div>

                            {{-- Loading skeleton --}}
                            <div x-show="loadingSlots" class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5" aria-busy="true">
                                @for ($i = 0; $i < 10; $i++)
                                    <div class="h-12 animate-pulse rounded-control bg-surface-sunken"></div>
                                @endfor
                            </div>

                            {{-- Error loading slots --}}
                            <div x-show="! loadingSlots && slotsError" x-cloak class="mt-3">
                                <x-alert variant="danger" title="Gagal memuat daftar jam">
                                    <p x-text="slotsError"></p>
                                    <button type="button" class="mt-2 font-semibold text-action underline" x-on:click="fetchSlots()">Coba muat ulang</button>
                                </x-alert>
                            </div>

                            {{-- Closed day --}}
                            <div x-show="! loadingSlots && ! slotsError && isClosed" x-cloak class="mt-3">
                                <x-alert variant="info" title="Bengkel tutup pada tanggal ini">
                                    Silakan pilih tanggal operasional lainnya.
                                </x-alert>
                            </div>

                            {{-- All full state --}}
                            <div x-show="! loadingSlots && ! slotsError && ! isClosed && allFull" x-cloak class="mt-3">
                                <x-alert variant="warning" title="Tanggal ini sudah penuh">
                                    <template x-if="nextAvailable">
                                        <div>
                                            <p>
                                                Jam kosong terdekat: <strong class="tnum" x-text="nextAvailable.label"></strong>.
                                            </p>
                                            <button
                                                type="button"
                                                class="touch mt-2 inline-flex items-center rounded-control border border-action bg-surface-raised px-3 py-1.5 text-sm font-semibold text-action hover:bg-primary-50"
                                                x-on:click="jumpToNextAvailable()"
                                            >
                                                Pilih jadwal tersebut
                                            </button>
                                        </div>
                                    </template>
                                    <template x-if="! nextAvailable">
                                        <p>Belum ada jam kosong dalam {{ $maxAdvanceDays }} hari ke depan. Silakan hubungi kasir di WhatsApp.</p>
                                    </template>
                                </x-alert>
                            </div>

                            {{-- Rel slot radiogroup --}}
                            <div
                                x-show="! loadingSlots && ! slotsError && ! isClosed && slots.length > 0"
                                x-cloak
                                role="radiogroup"
                                aria-label="Pilih jam mulai"
                                class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5"
                            >
                                <template x-for="slot in slots" :key="slot.time">
                                    <button
                                        type="button"
                                        role="radio"
                                        :aria-checked="(time === slot.time).toString()"
                                        :disabled="! slot.available"
                                        x-on:click="selectTime(slot.time)"
                                        class="touch flex flex-col items-center justify-center rounded-control border px-2 py-2 font-mono text-sm font-medium transition-colors duration-fast"
                                        :class="{
                                            'border-accent-on bg-accent text-accent-on font-semibold': slot.available && time === slot.time,
                                            'border-control bg-surface-raised text-ink hover:border-action hover:bg-primary-50': slot.available && time !== slot.time,
                                            'hatch-full cursor-not-allowed border-line bg-surface-sunken text-ink-2': ! slot.available,
                                        }"
                                    >
                                        <span class="tnum" x-text="formatDotTime(slot.time)"></span>
                                        <span x-show="! slot.available" class="font-sans text-[11px] font-semibold">Penuh</span>
                                    </button>
                                </template>
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-4 text-xs text-ink-2">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="inline-block size-3.5 rounded border border-control bg-surface-raised"></span> Kosong
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="inline-block size-3.5 rounded border border-accent-on bg-accent"></span> Terpilih
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="hatch-full inline-block size-3.5 rounded border border-line bg-surface-sunken"></span> Penuh
                                </span>
                            </div>

                            @error('time')
                                <p class="mt-2 flex items-start gap-1.5 text-sm font-semibold text-danger">
                                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>
                    </section>

                    {{-- LANGKAH 4: Data Pelanggan & Persetujuan --}}
                    <section aria-labelledby="langkah-3" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex size-6 items-center justify-center rounded-full bg-action font-mono text-xs font-medium text-action-on">3</span>
                            <h2 id="langkah-3" class="text-lg font-bold text-ink">Data pemesan dan kendaraan</h2>
                        </div>

                        <div class="mt-4 space-y-4">
                            <x-input
                                name="name"
                                label="Nama lengkap"
                                autocomplete="name"
                                placeholder="Contoh: Budi Santoso"
                                :required="true"
                            />

                            <x-input
                                name="whatsapp"
                                label="Nomor WhatsApp"
                                type="tel"
                                inputmode="tel"
                                autocomplete="tel"
                                placeholder="081234567890"
                                help="Dipakai untuk mengirim tautan status dan pemberitahuan mobil selesai."
                                :required="true"
                            />

                            <x-input
                                name="plate_number"
                                label="Plat nomor kendaraan"
                                autocapitalize="characters"
                                placeholder="D 1234 ABC"
                                class="font-mono uppercase"
                                :required="true"
                            />
                        </div>

                        <div class="mt-5 space-y-1 border-t border-line pt-4">
                            <x-checkbox
                                name="consent_data"
                                :checked="$initialConsentData"
                                x-model="consentData"
                            >
                                Saya setuju 317 Autowrap memakai nama, nomor WhatsApp, dan plat nomor saya untuk melayani pesanan ini.
                            </x-checkbox>

                            <x-checkbox
                                name="consent_reminder"
                                :checked="$initialConsentReminder"
                                :optional="true"
                            >
                                Kirimi saya pengingat perawatan lewat WhatsApp.
                            </x-checkbox>
                        </div>
                    </section>
                </div>

                {{-- RINGKASAN PESANAN (Desktop: sticky right column) --}}
                <aside class="lg:sticky lg:top-6 lg:col-span-4">
                    <div class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                        <h2 class="text-lg font-bold text-ink">Ringkasan pesanan</h2>

                        <dl class="mt-3 space-y-2.5 border-b border-line pb-4 text-sm">
                            <div class="flex justify-between gap-2">
                                <dt class="text-ink-2">Layanan</dt>
                                <dd class="text-right font-semibold text-ink" x-text="selectedService ? selectedService.name : '–'"></dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-ink-2">Ukuran mobil</dt>
                                <dd class="text-right font-semibold text-ink" x-text="sizeLabel"></dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-ink-2">Estimasi durasi</dt>
                                <dd class="tnum text-right font-semibold text-ink" x-text="durationLabel"></dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-ink-2">Jadwal</dt>
                                <dd class="tnum text-right font-semibold text-ink" x-text="scheduleLabel"></dd>
                            </div>
                        </dl>

                        <div class="mt-4 flex items-baseline justify-between">
                            <span class="text-sm font-semibold text-ink-2">Total estimasi</span>
                            <span class="tnum text-xl font-bold text-ink" x-text="formatRupiah(currentPrice)"></span>
                        </div>
                        <p class="mt-1 text-xs text-ink-2">Pembayaran dilakukan di tempat (tunai, QRIS kasir, atau transfer).</p>

                        <div class="mt-4 hidden lg:block">
                            <x-button
                                type="submit"
                                variant="primary"
                                loadingText="Menyimpan..."
                                class="w-full"
                                x-bind:disabled="! consentData"
                            >
                                Pesan
                            </x-button>
                            <p x-show="! consentData" class="mt-2 text-xs text-ink-2">
                                Centang persetujuan penggunaan data pribadi di langkah 3 untuk mengaktifkan tombol Pesan.
                            </p>
                        </div>
                    </div>
                </aside>
            </form>

            {{-- RINGKASAN MENEMPEL DI BAWAH (HP / Tablet < 1024px) --}}
            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface-raised px-4 py-3 shadow-float lg:hidden">
                <div class="mx-auto flex max-w-screen-sm items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-xs font-semibold text-ink-2">
                            <span x-text="selectedService ? selectedService.name : 'Pilih layanan'"></span>
                            <span x-show="time" x-text="' · ' + formatDotTime(time)"></span>
                        </p>
                        <p class="tnum text-lg font-bold text-ink" x-text="formatRupiah(currentPrice)"></p>
                        <p x-show="! consentData" class="text-[11px] text-ink-2">Centang persetujuan data untuk memesan</p>
                    </div>
                    <x-button
                        type="submit"
                        form="form-booking"
                        variant="primary"
                        loadingText="Menyimpan..."
                        class="shrink-0 px-6"
                        x-bind:disabled="! consentData"
                    >
                        Pesan
                    </x-button>
                </div>
            </div>
        </div>

        <script>
            function bookingForm(config) {
                return {
                    services: config.services,
                    slotsUrl: config.slotsUrl,
                    serviceId: Number(config.serviceId) || (config.services[0]?.id ?? 0),
                    carSize: config.carSize || 'sedang',
                    date: config.date,
                    time: config.time || '',
                    consentData: Boolean(config.consentData),
                    slotTaken: config.slotTaken || null,
                    slots: [],
                    loadingSlots: false,
                    slotsError: '',
                    isClosed: false,
                    allFull: false,
                    nextAvailable: null,
                    abortController: null,

                    get selectedService() {
                        return this.services.find(s => Number(s.id) === Number(this.serviceId)) || null;
                    },

                    get currentPrice() {
                        if (!this.selectedService || !this.selectedService.prices) return null;
                        const val = this.selectedService.prices[this.carSize];
                        return val !== undefined ? val : null;
                    },

                    get sizeLabel() {
                        return { kecil: 'Kecil', sedang: 'Sedang', besar: 'Besar (SUV)' }[this.carSize] || '–';
                    },

                    get durationLabel() {
                        if (!this.selectedService) return '–';
                        const m = this.selectedService.duration_minutes;
                        const h = Math.floor(m / 60);
                        const rem = m % 60;
                        if (h > 0 && rem > 0) return `${h} jam ${rem} menit`;
                        if (h > 0) return `${h} jam`;
                        return `${rem} menit`;
                    },

                    get scheduleLabel() {
                        if (!this.date) return 'Belum dipilih';
                        if (!this.time) return `${this.date} · pilih jam`;
                        const slot = this.slots.find(s => s.time === this.time);
                        if (slot && slot.end_at) {
                            const endTime = slot.end_at.slice(11, 16);
                            return `${this.date}, ${this.formatDotTime(this.time)}–${this.formatDotTime(endTime)}`;
                        }
                        return `${this.date}, ${this.formatDotTime(this.time)}`;
                    },

                    init() {
                        this.fetchSlots();
                    },

                    selectService(id) {
                        this.serviceId = Number(id);
                        this.time = '';
                        this.slotTaken = null;
                        this.fetchSlots();
                    },

                    selectSize(size) {
                        this.carSize = size;
                        this.fetchSlots();
                    },

                    selectDate(newDate) {
                        if (!newDate) return;
                        this.date = newDate;
                        this.time = '';
                        this.slotTaken = null;
                        this.fetchSlots();
                    },

                    selectTime(t) {
                        this.time = t;
                        this.slotTaken = null;
                    },

                    pickSuggestedTime(t) {
                        this.time = t;
                        this.slotTaken = null;
                    },

                    jumpToNextAvailable() {
                        if (!this.nextAvailable) return;
                        const targetTime = this.nextAvailable.time;
                        this.date = this.nextAvailable.date;
                        this.slotTaken = null;
                        this.fetchSlots(targetTime);
                    },

                    async fetchSlots(preselectTime = null) {
                        if (!this.serviceId || !this.carSize || !this.date) return;

                        if (this.abortController) {
                            this.abortController.abort();
                        }
                        this.abortController = new AbortController();
                        this.loadingSlots = true;
                        this.slotsError = '';

                        try {
                            const params = new URLSearchParams({
                                service_id: String(this.serviceId),
                                car_size: this.carSize,
                                date: this.date,
                            });
                            const res = await fetch(`${this.slotsUrl}?${params.toString()}`, {
                                headers: { 'Accept': 'application/json' },
                                signal: this.abortController.signal,
                            });

                            if (!res.ok) {
                                throw new Error('Tidak dapat memeriksa jam kosong. Periksa koneksi Anda.');
                            }

                            const data = await res.json();
                            this.slots = data.slots || [];
                            this.isClosed = Boolean(data.is_closed);
                            this.allFull = Boolean(data.all_full);
                            this.nextAvailable = data.next_available || null;

                            if (preselectTime && this.slots.some(s => s.time === preselectTime && s.available)) {
                                this.time = preselectTime;
                            } else if (this.time && !this.slots.some(s => s.time === this.time && s.available)) {
                                this.time = '';
                            }
                        } catch (err) {
                            if (err.name === 'AbortError') return;
                            this.slotsError = err.message || 'Gagal memuat jam kosong.';
                        } finally {
                            this.loadingSlots = false;
                        }
                    },

                    formatDotTime(hhmm) {
                        return String(hhmm || '').replace(':', '.');
                    },

                    formatRupiah(amount) {
                        if (amount === null || amount === undefined || isNaN(Number(amount))) return '–';
                        return 'Rp' + Math.round(Number(amount)).toLocaleString('id-ID');
                    },
                };
            }
        </script>
    @endif
</x-layouts.public>
