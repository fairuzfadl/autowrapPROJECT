{{--
  S20 Nota publik (FR-12.1, temuan SDD #7): halaman nota untuk pelanggan, dibuka dari tautan WhatsApp tanpa login.
  Angkanya dari sumber yang sama dengan nota PDF (InvoiceService::receiptData), jadi tidak pernah berbeda dengan berkas
  yang diunduh. Hanya yang juga tertulis di PDF: tanpa nomor WhatsApp pelanggan, nama staf pencatat, atau id internal
  (ReceiptPresenter::forPublic). Satu kolom, nyaman di 360 px.
  Variabel: $receipt (ReceiptPresenter::forPublic), $pdfUrl.
--}}
<x-layouts.public :title="'Nota '.$receipt['number']" :noindex="true">
    <div class="space-y-4">
        <section aria-labelledby="judul-nota" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <p class="text-sm text-ink-2">{{ $receipt['business']['name'] }}</p>
            <h1 id="judul-nota" class="mt-1 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <span class="text-xl font-bold text-ink">Nota</span>
                <span class="font-mono text-xl font-medium text-ink">{{ $receipt['number'] }}</span>
            </h1>
            <p class="text-sm text-ink-2">Terbit {{ $receipt['issued_long'] }}</p>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <x-invoice-status :status="$receipt['status']" />
                <p class="text-base text-ink-2">
                    Sisa tagihan <x-money :amount="$receipt['remaining']" class="text-xl font-bold text-ink" />
                </p>
            </div>

            <div class="mt-4">
                <x-button :href="$pdfUrl">
                    <x-icon name="download" class="size-5 shrink-0" />
                    Unduh PDF<span class="sr-only"> nota {{ $receipt['number'] }}</span>
                </x-button>
            </div>
        </section>

        @if ($receipt['cancelled'])
            <x-alert variant="warning">Pesanan ini sudah dibatalkan.</x-alert>
        @endif

        <section aria-labelledby="judul-pesanan" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-pesanan" class="text-lg font-bold">Pesanan</h2>
            <div class="mt-3"><x-booking-code :code="$receipt['code']" :copy="false" /></div>
            <dl class="mt-4 grid gap-x-6 gap-y-3 text-base sm:grid-cols-2">
                <div><dt class="text-sm text-ink-2">Pelanggan</dt><dd class="font-semibold">{{ $receipt['customer'] }}</dd></div>
                <div>
                    <dt class="text-sm text-ink-2">Kendaraan</dt>
                    <dd class="font-semibold"><span class="font-mono">{{ $receipt['plate'] }}</span>@if ($receipt['car_model']) <span class="font-normal text-ink-2">· {{ $receipt['car_model'] }}</span>@endif</dd>
                </div>
                <div class="sm:col-span-2"><dt class="text-sm text-ink-2">Jadwal</dt><dd class="tnum font-semibold">{{ $receipt['schedule'] }}</dd></div>
            </dl>
        </section>

        <section aria-labelledby="judul-rincian" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-rincian" class="text-lg font-bold">Rincian</h2>
            <table class="mt-3 w-full border-collapse text-base">
                <caption class="sr-only">Layanan pada nota ini</caption>
                <thead class="border-b border-control text-left text-sm text-ink-2">
                    <tr>
                        <th scope="col" class="py-2 pr-3 font-semibold">Layanan</th>
                        <th scope="col" class="py-2 pr-3 font-semibold">Ukuran mobil</th>
                        <th scope="col" class="py-2 text-right font-semibold">Harga</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="align-top">
                        <td class="py-2 pr-3">{{ $receipt['service'] }}</td>
                        <td class="py-2 pr-3">{{ $receipt['size'] }}</td>
                        <td class="py-2 text-right"><x-money :amount="$receipt['total']" /></td>
                    </tr>
                </tbody>
            </table>

            <dl class="mt-3 space-y-2 border-t border-line pt-3 text-base">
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
                    <dd class="text-xl font-bold"><x-money :amount="$receipt['remaining']" /></dd>
                </div>
            </dl>
        </section>

        <section aria-labelledby="judul-bayar" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-bayar" class="text-lg font-bold">Riwayat pembayaran</h2>
            @if (count($receipt['payments']) === 0)
                <p class="mt-3 text-base text-ink-2">Belum ada pembayaran tercatat.</p>
            @else
                <table class="mt-3 w-full border-collapse text-base">
                    <caption class="sr-only">Pembayaran yang tercatat pada nota ini</caption>
                    <thead class="border-b border-control text-left text-sm text-ink-2">
                        <tr>
                            <th scope="col" class="py-2 pr-3 font-semibold">Tanggal</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Metode</th>
                            <th scope="col" class="py-2 text-right font-semibold">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($receipt['payments'] as $payment)
                            <tr class="align-top">
                                <td class="tnum py-2 pr-3">{{ $payment['when'] }}</td>
                                <td class="py-2 pr-3">{{ $payment['method'] }}</td>
                                <td class="py-2 text-right"><x-money :amount="$payment['amount']" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @unless ($receipt['cancelled'])
            @if ($receipt['warranty'])
                <x-alert variant="info" title="Garansi pengerjaan">
                    Garansi pengerjaan {{ $receipt['service'] }} berlaku {{ $receipt['warranty']['start'] }} sampai {{ $receipt['warranty']['end'] }}.
                    Bawa nota ini bila ingin mengajukan klaim garansi.
                </x-alert>
            @elseif ($receipt['warranty_days'] > 0)
                <x-alert variant="info" title="Garansi pengerjaan">
                    Layanan ini bergaransi {{ $receipt['warranty_days'] }} hari, dihitung sejak pekerjaan selesai.
                </x-alert>
            @endif
        @endunless

        <section aria-labelledby="judul-penerbit" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-penerbit" class="text-lg font-bold">Diterbitkan oleh</h2>
            <p class="mt-2 font-semibold text-ink">{{ $receipt['business']['name'] }}</p>
            @if ($receipt['business']['address'] !== '')
                <p class="text-base text-ink-2">{{ $receipt['business']['address'] }}</p>
            @endif
            @if ($receipt['business']['whatsapp'] !== '')
                <p class="mt-1 text-base">
                    WhatsApp
                    @if (ctype_digit($receipt['business']['whatsapp']))
                        <a href="https://wa.me/{{ $receipt['business']['whatsapp'] }}" target="_blank" rel="noopener noreferrer" class="tnum font-semibold text-action underline underline-offset-2 hover:text-action-hover">{{ $receipt['business']['whatsapp_text'] }}<span class="sr-only"> (tab baru)</span></a>
                    @else
                        <span class="tnum font-semibold">{{ $receipt['business']['whatsapp_text'] }}</span>
                    @endif
                </p>
            @endif
            <p class="mt-3 text-sm text-ink-2">
                Terima kasih telah mempercayakan mobil Anda kepada {{ $receipt['business']['name'] }}. Simpan nota ini sebagai bukti pembayaran.
            </p>
        </section>
    </div>
</x-layouts.public>
