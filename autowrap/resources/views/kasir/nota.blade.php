{{--
  S12 Nota dan pembayaran (Kasir; alur F6 di 04-UIUX-FLOW). Tiga keadaan dari satu halaman:
    1. belum ada nota: rincian pesanan + "Buat nota" (Batal: alasan tertulis, tanpa tombol aktif);
    2. nota ada: ringkasan tagihan, formulir pembayaran (nominal terisi sisa tagihan), riwayat pembayaran, bagikan;
    3. nota lunas atau pesanan Batal: formulir diganti keterangan, bagikan dan riwayat tetap ada.
  Semua formulir biasa (tanpa JS tetap jalan); "Salin tautan" saja yang butuh JS, dan kolom tautannya tetap bisa disalin manual.
  Nominal melebihi sisa: galat di bawah kolom nominal, isian tetap, sisa tagihan tertulis di bawah labelnya.
  Variabel: $booking, $cancelled, $receipt (ReceiptPresenter::forStaff atau null), $issued, $share, $canPay, $paymentUrl,
  $methods, $userName.
--}}
@use('App\Support\Rupiah')

@php
    $plate = $booking->vehicle->plate_number;
    $hasInvoice = $receipt !== null;
    $methodLabels = ['tunai' => 'Tunai', 'qris' => 'QRIS (mesin kasir)', 'transfer' => 'Transfer', 'dp' => 'DP (uang muka)'];
@endphp

<x-layouts.staff :title="'Nota '.$plate" role="kasir" active="antrean">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <a href="{{ route('kasir.pesanan.show', $booking) }}" class="touch -ml-2 inline-flex items-center gap-2 rounded-control px-2 font-semibold text-action hover:text-action-hover">
            <x-icon name="arrow-left" />
            Kembali ke detail pesanan
        </a>

        <header class="mt-2">
            <h1 class="text-2xl font-bold">Nota dan pembayaran</h1>
            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-base text-ink-2">
                <x-plate :number="$plate" />
                <span>{{ $booking->service->name }} · {{ $booking->car_size->label() }}</span>
            </p>
        </header>

        <div class="mt-4 space-y-3">
            {{-- Galat isian tampil di kolomnya sendiri selama formulir ada; tanpa formulir, ringkasannya tampil di sini. --}}
            @include('partials.flash', ['showErrors' => ! $canPay])
        </div>

        @if (! $hasInvoice)
            <section aria-labelledby="judul-rincian" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-rincian" class="text-lg font-bold">Rincian nota</h2>
                <div class="mt-3"><x-booking-code :code="$booking->booking_code" :copy="false" /></div>
                <dl class="mt-4 grid gap-x-6 gap-y-3 text-base sm:grid-cols-2">
                    <div><dt class="text-sm text-ink-2">Pelanggan</dt><dd class="font-semibold">{{ $booking->customer->name }}</dd></div>
                    <div>
                        <dt class="text-sm text-ink-2">Kendaraan</dt>
                        <dd class="font-semibold"><span class="font-mono">{{ $plate }}</span>@if (filled($booking->vehicle->car_model)) <span class="font-normal text-ink-2">· {{ $booking->vehicle->car_model }}</span>@endif</dd>
                    </div>
                    <div><dt class="text-sm text-ink-2">Layanan</dt><dd class="font-semibold">{{ $booking->service->name }}</dd></div>
                    <div><dt class="text-sm text-ink-2">Ukuran mobil</dt><dd class="font-semibold">{{ $booking->car_size->label() }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-sm text-ink-2">Total tagihan</dt><dd class="text-2xl font-bold"><x-money :amount="$booking->price" /></dd></div>
                </dl>

                @if ($cancelled)
                    <x-alert variant="info" class="mt-4">Pesanan ini dibatalkan, jadi nota tidak dapat dibuat.</x-alert>
                    <div class="mt-4"><x-button disabled>Buat nota</x-button></div>
                @else
                    <form method="POST" action="{{ route('bookings.invoice.store', $booking) }}" class="mt-4">
                        @csrf
                        <x-button type="submit" loadingText="Membuat nota...">Buat nota</x-button>
                        <p class="mt-2 text-sm text-ink-2">Satu pesanan satu nota. Total mengikuti harga saat pesanan dibuat.</p>
                    </form>
                @endif
            </section>
        @else
            @if ($cancelled)
                <x-alert variant="warning" class="mt-4">Pesanan ini dibatalkan. Pembayaran baru tidak dapat dicatat.</x-alert>
            @endif

            <section aria-labelledby="judul-tagihan" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="judul-tagihan" class="text-lg font-bold">Ringkasan tagihan</h2>
                        <p class="mt-1 font-mono text-base font-medium">{{ $receipt['number'] }}</p>
                        <p class="text-sm text-ink-2">Diterbitkan {{ $issued }}</p>
                    </div>
                    <x-invoice-status :status="$receipt['status']" />
                </div>
                <div class="mt-3"><x-booking-code :code="$receipt['code']" :copy="false" /></div>

                <dl class="mt-4 space-y-2 text-base">
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-2">Total tagihan</dt>
                        <dd class="font-semibold"><x-money :amount="$receipt['total']" /></dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-2">{{ $receipt['paid_label'] }}</dt>
                        <dd class="font-semibold"><x-money :amount="$receipt['paid']" /></dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-4 border-t border-line pt-3">
                        <dt class="text-lg font-bold">Sisa tagihan</dt>
                        <dd class="text-2xl font-bold"><x-money :amount="$receipt['remaining']" /></dd>
                    </div>
                </dl>
            </section>

            @if ($canPay)
                <section aria-labelledby="judul-bayar" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                    <h2 id="judul-bayar" class="text-lg font-bold">Catat pembayaran</h2>
                    <form method="POST" action="{{ $paymentUrl }}" novalidate class="mt-4 space-y-4">
                        @csrf

                        <fieldset>
                            <legend class="mb-1.5 font-semibold text-ink">Metode pembayaran</legend>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                @foreach ($methods as $method)
                                    <label class="touch flex cursor-pointer items-center gap-3 rounded-control border border-control bg-surface-raised px-3 py-2 text-base text-ink has-[:checked]:border-action has-[:checked]:bg-primary-50 has-[:checked]:font-semibold">
                                        <input type="radio" name="method" value="{{ $method->value }}" class="size-5 shrink-0 accent-action"
                                            @checked(old('method') === $method->value)
                                            @if ($errors->has('method')) aria-invalid="true" aria-describedby="method-error" @endif
                                            required>
                                        <span>{{ $methodLabels[$method->value] }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('method')
                                <p id="method-error" class="mt-1.5 flex items-start gap-1.5 text-sm font-semibold text-danger">
                                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </fieldset>

                        <x-input name="amount" label="Nominal (Rp)" inputmode="numeric" autocomplete="off" required
                            :value="$receipt['remaining']"
                            :help="'Sisa tagihan '.Rupiah::format($receipt['remaining']).'. Tulis angka saja, contoh 150000.'" />

                        <x-button type="submit" loadingText="Menyimpan...">Catat pembayaran</x-button>
                    </form>
                </section>
            @elseif (! $cancelled)
                <x-alert variant="success" class="mt-6">Nota ini sudah lunas. Tidak ada sisa tagihan yang perlu dibayar.</x-alert>
            @endif

            <section aria-labelledby="judul-riwayat" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-riwayat" class="text-lg font-bold">Riwayat pembayaran</h2>
                @if (count($receipt['payments']) === 0)
                    <p class="mt-3 text-base text-ink-2">Belum ada pembayaran tercatat.</p>
                @else
                    <table class="mt-3 w-full border-collapse text-table">
                        <caption class="sr-only">Pembayaran yang tercatat pada nota ini, dari yang paling awal</caption>
                        <thead class="border-b border-control text-left text-ink-2">
                            <tr>
                                <th scope="col" class="py-2 pr-3 font-semibold">Waktu</th>
                                <th scope="col" class="py-2 pr-3 font-semibold">Metode</th>
                                <th scope="col" class="py-2 text-right font-semibold">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($receipt['payments'] as $payment)
                                <tr class="align-top">
                                    <td class="py-2 pr-3">
                                        <span class="tnum">{{ $payment['when'] }}</span>
                                        @if (! empty($payment['by']))
                                            <span class="block text-ink-2">oleh {{ $payment['by'] }}</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3">{{ $payment['method'] }}</td>
                                    <td class="py-2 text-right font-semibold"><x-money :amount="$payment['amount']" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section aria-labelledby="judul-bagikan" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-bagikan" class="text-lg font-bold">Bagikan nota</h2>

                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        @if ($share['wa_link'])
                            <x-button :href="$share['wa_link']" target="_blank" rel="noopener noreferrer" class="w-full">
                                <x-icon name="send" class="size-5 shrink-0" />
                                Kirim nota ke WhatsApp<span class="sr-only">, membuka WhatsApp di tab baru</span>
                            </x-button>
                        @else
                            <x-button class="w-full" disabled>
                                <x-icon name="send" class="size-5 shrink-0" />
                                Kirim nota ke WhatsApp
                            </x-button>
                            <p class="mt-1 text-sm text-ink-2">Nomor WhatsApp pelanggan tidak valid atau datanya sudah dihapus.</p>
                        @endif
                    </div>
                    <div>
                        <x-button :href="$share['pdf_url']" variant="secondary" class="w-full">
                            <x-icon name="download" class="size-5 shrink-0" />
                            Unduh PDF<span class="sr-only"> nota {{ $receipt['number'] }}</span>
                        </x-button>
                    </div>
                </div>

                <div class="mt-4"
                    x-data="{
                        copied: false,
                        failed: false,
                        timer: null,
                        async copy() {
                            clearTimeout(this.timer);
                            try {
                                await navigator.clipboard.writeText(this.$refs.url.value);
                                this.copied = true;
                                this.failed = false;
                            } catch (e) {
                                this.copied = false;
                                this.failed = true;
                                this.$refs.url.select();
                            }
                            this.timer = setTimeout(() => { this.copied = false; this.failed = false; }, 3000);
                        },
                    }">
                    <label for="tautan-nota" class="mb-1.5 block font-semibold text-ink">Tautan nota untuk pelanggan</label>
                    <div class="flex gap-2">
                        <input id="tautan-nota" type="text" readonly value="{{ $share['url'] }}" x-ref="url" x-on:focus="$el.select()"
                            class="touch block min-w-0 flex-1 rounded-control border border-control bg-surface-sunken px-3 py-2 font-mono text-sm text-ink">
                        <button type="button" data-js-only x-on:click="copy()"
                            class="touch inline-flex shrink-0 items-center justify-center gap-2 rounded-control border border-action bg-surface-raised px-4 py-2 font-semibold text-action transition-colors duration-fast hover:bg-primary-50 hover:text-action-hover">
                            <x-icon name="copy" />
                            <span x-text="copied ? 'Tersalin' : 'Salin tautan'">Salin tautan</span>
                        </button>
                    </div>
                    <p role="status" class="mt-1 text-sm text-ink-2">
                        <span x-show="copied" x-cloak>Tautan nota tersalin.</span>
                        <span x-show="failed" x-cloak>Tidak bisa menyalin otomatis. Tautan sudah dipilih, salin secara manual.</span>
                    </p>
                    <p class="mt-1 text-sm">
                        <a href="{{ $share['view_url'] }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-action underline underline-offset-2 hover:text-action-hover">Buka sebagai pelanggan<span class="sr-only"> (tab baru)</span></a>
                    </p>
                </div>
            </section>
        @endif
    </div>
</x-layouts.staff>
