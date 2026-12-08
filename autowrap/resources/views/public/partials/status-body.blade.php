{{--
  Isi halaman status S4 yang diperbarui otomatis tiap 30 detik (StatusController::data). Hanya data aman untuk pelanggan:
  plat, layanan, perkiraan selesai, tahap, dan foto lewat tautan bertoken. Tanpa nomor WhatsApp pelanggan, tanpa nama teknisi.
  Variabel: $plate, $serviceName, $endLabel, $dayLabel, $stage, $cancelled, $late, $steps, $photoIds, $whatsapp, $trackingToken.
--}}
{{-- Mockup SDD Gambar 5.4: 1 plat · layanan dan estimasi selesai, 2 deret tahap, 3 Terlambat, 4 foto sebelum/sesudah. --}}
<section class="pb-1">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <h1 class="flex flex-wrap items-center gap-x-3 gap-y-2 text-2xl font-bold text-ink sm:text-3xl">
            <x-plate :number="$plate" size="lg" />
            <span><span aria-hidden="true" class="text-ink-2">·</span> {{ $serviceName }}</span>
        </h1>
        <x-stage-badge :stage="$stage" class="sm:ml-auto" />
    </div>
    @unless ($cancelled)
        <p class="tnum mt-2 text-base text-ink-2">Perkiraan selesai: <strong class="text-ink">{{ $dayLabel }}, {{ $endLabel }} WIB</strong></p>
    @endunless
</section>

@if ($cancelled)
    <x-alert variant="warning" title="Pesanan ini dibatalkan" class="mt-4">
        @if ($whatsapp !== '')
            Hubungi kasir di WhatsApp <a class="font-semibold text-action underline" href="https://wa.me/{{ preg_replace('/\D+/', '', $whatsapp) }}">{{ $whatsapp }}</a> bila ingin menjadwalkan ulang.
        @else
            Hubungi kasir bila ingin menjadwalkan ulang.
        @endif
    </x-alert>
@else
    <section aria-labelledby="linimasa" class="mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-6">
        <h2 id="linimasa" class="sr-only">Tahap pengerjaan</h2>
        <x-stage-timeline :steps="$steps" />
    </section>

    @if ($late)
        <x-alert variant="warning" title="Terlambat dari estimasi" class="mt-4">Pengerjaan melewati perkiraan. Kasir akan menghubungi Anda.</x-alert>
    @endif
@endif

@php($hasPhotos = count($photoIds['sebelum']) + count($photoIds['sesudah']) > 0)
<section aria-labelledby="foto-status" class="mt-6">
    <h2 id="foto-status" class="text-2xl font-bold">Foto Pengerjaan</h2>

    @if (! $hasPhotos)
        <p class="mt-3 rounded-card border border-dashed border-control bg-surface-raised px-4 py-8 text-center text-base text-ink-2">Foto akan muncul setelah teknisi mengunggahnya.</p>
    @else
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
            @foreach (['sebelum' => 'Sebelum', 'sesudah' => 'Sesudah'] as $type => $typeLabel)
                <div class="min-w-0">
                    <h3 class="font-semibold">{{ $typeLabel }}</h3>
                    @if (count($photoIds[$type]) === 0)
                        <p class="mt-2 text-sm text-ink-2">Belum ada foto {{ $type }}.</p>
                    @else
                        <ul class="mt-2 space-y-2">
                            @foreach ($photoIds[$type] as $photoId)
                                <li>
                                    <a href="{{ route('status.foto', [$trackingToken, $photoId]) }}" target="_blank" rel="noopener" class="block">
                                        <img src="{{ route('status.foto', [$trackingToken, $photoId]) }}" loading="lazy" width="320" height="240"
                                            alt="Foto {{ $type }} pengerjaan mobil {{ $plate }}"
                                            class="aspect-[4/3] w-full rounded-control border border-line object-cover">
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</section>
