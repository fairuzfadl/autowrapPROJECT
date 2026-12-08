{{--
  S13 Profil pelanggan (FR-14.3, UC-11): kontak, kendaraan, dan riwayat pesanan terbaru dulu dengan nota dan garansinya.
  Kasir membuka detail pesanan (S11) dan nota (S12) dari riwayat; Pemilik melihat riwayat yang sama tanpa tautan itu.
  Hanya Pemilik yang melihat "Hapus data pribadi" (NFR-07): dialog konfirmasi yang menyebut bahwa ini tidak dapat dibatalkan;
  tanpa JS dialognya tampil sebagai bagian halaman (data-nojs-show). Pelanggan yang sudah dianonimkan tidak punya tombolnya.
  Variabel: $profile (CustomerPresenter::profile), $canAnonymize, $role, $userName.
--}}
@php
    $anonymized = $profile['anonymized'];
    $history = $profile['history'];
@endphp

<x-layouts.staff :title="'Pelanggan '.$profile['name']" :role="$role" active="pelanggan">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <a href="{{ route('pelanggan.index') }}" class="touch -ml-2 inline-flex items-center gap-2 rounded-control px-2 font-semibold text-action hover:text-action-hover">
            <x-icon name="arrow-left" />
            Kembali ke daftar pelanggan
        </a>

        <h1 class="mt-2 text-2xl font-bold">{{ $profile['name'] }}</h1>

        <div class="mt-4 space-y-3">
            @include('partials.flash')
            @if ($anonymized)
                <x-alert variant="info" title="Data pribadi sudah dihapus">
                    Pada {{ $profile['anonymized_on'] }} nama, nomor WhatsApp, dan plat kendaraan pelanggan ini diganti. Riwayat pesanan dan nota tetap tersimpan untuk laporan.
                </x-alert>
            @endif
        </div>

        @unless ($anonymized)
            <section aria-labelledby="judul-kontak" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-kontak" class="text-lg font-bold">Kontak</h2>
                <dl class="mt-3 grid gap-x-6 gap-y-3 text-base sm:grid-cols-2">
                    <div><dt class="text-sm text-ink-2">WhatsApp</dt><dd class="tnum font-semibold">{{ $profile['whatsapp'] }}</dd></div>
                    <div><dt class="text-sm text-ink-2">Pengingat perawatan</dt><dd class="font-semibold">{{ $profile['consent_reminder'] ? 'Setuju dikirimi' : 'Tidak setuju' }}</dd></div>
                </dl>
            </section>

            <section aria-labelledby="judul-kendaraan" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-kendaraan" class="text-lg font-bold">Kendaraan</h2>
                @if (count($profile['vehicles']) === 0)
                    <p class="mt-3 text-base text-ink-2">Belum ada kendaraan tercatat.</p>
                @else
                    <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-3">
                        @foreach ($profile['vehicles'] as $vehicle)
                            <li class="flex items-center gap-2">
                                <x-plate :number="$vehicle['plate']" />
                                @if ($vehicle['model'])
                                    <span class="text-base text-ink-2">{{ $vehicle['model'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endunless

        <section aria-labelledby="judul-riwayat" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-riwayat" class="text-lg font-bold">Riwayat pesanan</h2>
            @if (count($history) === 0)
                <p class="mt-3 text-base text-ink-2">Belum ada pesanan.</p>
            @else
                <ol class="mt-2 divide-y divide-line">
                    @foreach ($history as $item)
                        <li class="py-3">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <p class="font-semibold"><span>{{ $item['when'] }}</span><span class="tnum font-normal text-ink-2"> · {{ $item['time'] }}</span></p>
                                <x-stage-badge :stage="$item['stage']" />
                            </div>
                            <p class="mt-1 text-base">
                                @if ($anonymized)
                                    <span class="text-ink-2">Kendaraan dihapus</span>
                                @else
                                    <span class="font-mono font-medium">{{ $item['plate'] }}</span>
                                @endif
                                · {{ $item['service'] }} <span class="text-ink-2">· {{ $item['size'] }}</span>
                            </p>

                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                @unless ($item['cancelled'])
                                    <span class="text-base font-semibold"><x-money :amount="$item['price']" /></span>
                                @endunless

                                @if ($item['invoice'])
                                    <span class="inline-flex flex-wrap items-center gap-2">
                                        <x-invoice-status :status="$item['invoice']['status']" />
                                        @if ($item['invoice']['url'])
                                            <a href="{{ $item['invoice']['url'] }}" class="touch inline-flex items-center font-mono font-medium text-action underline underline-offset-2 hover:text-action-hover">{{ $item['invoice']['number'] }}<span class="sr-only">, lihat nota</span></a>
                                        @else
                                            <span class="font-mono text-ink-2">{{ $item['invoice']['number'] }}</span>
                                        @endif
                                    </span>
                                @elseif (! $item['cancelled'])
                                    <span class="text-ink-2">Belum ada nota</span>
                                @endif

                                @if ($item['warranty'])
                                    <span class="inline-flex flex-wrap items-center gap-2">
                                        @if ($item['warranty']['expired'])
                                            <x-status-label tone="neutral" icon="clock">Garansi kedaluwarsa</x-status-label>
                                        @else
                                            <x-status-label tone="success" icon="shield">Garansi aktif</x-status-label>
                                        @endif
                                        <span class="text-ink-2">s.d. {{ $item['warranty']['until'] }}</span>
                                        @if ($item['warranty']['claims'] > 0)
                                            @if ($item['warranty']['url'])
                                                <a href="{{ $item['warranty']['url'] }}" class="touch inline-flex items-center font-semibold text-action underline underline-offset-2 hover:text-action-hover">{{ $item['warranty']['claims'] }} keluhan</a>
                                            @else
                                                <span class="text-ink-2">{{ $item['warranty']['claims'] }} keluhan</span>
                                            @endif
                                        @endif
                                    </span>
                                @endif

                                @if ($item['booking_url'])
                                    <a href="{{ $item['booking_url'] }}" class="touch inline-flex items-center font-semibold text-action underline underline-offset-2 hover:text-action-hover">Detail pesanan<span class="sr-only"> {{ $item['when'] }}</span></a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        @if ($canAnonymize)
            <section aria-labelledby="judul-hapus" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-hapus" class="text-lg font-bold">Hapus data pribadi</h2>
                <p class="mt-2 max-w-prose text-base text-ink-2">
                    Atas permintaan pelanggan, nama, nomor WhatsApp, dan plat kendaraannya diganti dan tidak bisa dikembalikan.
                    Pesanan, nota, dan pembayaran tetap tersimpan agar laporan keuangan utuh.
                </p>
                <div class="mt-3">
                    <x-button variant="danger-outline" data-js-only x-on:click="$dispatch('open-dialog', 'hapus-data')">Hapus data pribadi</x-button>
                </div>
            </section>

            <x-dialog name="hapus-data" :title="'Hapus data pribadi '.$profile['name'].'?'" data-nojs-show role="alertdialog" aria-describedby="hapus-data-isi">
                <div id="hapus-data-isi" class="space-y-3 text-base text-ink">
                    <p class="font-semibold">Tindakan ini tidak dapat dibatalkan.</p>
                    <ul class="list-inside list-disc space-y-1">
                        <li>Nama diganti menjadi &ldquo;Dihapus&rdquo;.</li>
                        <li>Nomor WhatsApp dihapus. Pesan dan pengingat tidak bisa dikirim lagi.</li>
                        <li>Plat nomor dan jenis mobil dikosongkan. Pelanggan dengan plat yang sama dianggap pelanggan baru.</li>
                        <li>Pengingat yang masih menunggu dilewati.</li>
                    </ul>
                    <p>Pesanan, nota, pembayaran, dan garansi tetap tersimpan.</p>
                </div>
                <form method="POST" action="{{ route('pelanggan.anonimkan', $profile['id']) }}" class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    @csrf
                    <x-button variant="secondary" data-js-only x-on:click="close()">Batal</x-button>
                    <x-button type="submit" variant="danger-outline" loadingText="Menghapus...">Ya, hapus data pribadi</x-button>
                </form>
            </x-dialog>
        @endif
    </div>
</x-layouts.staff>
