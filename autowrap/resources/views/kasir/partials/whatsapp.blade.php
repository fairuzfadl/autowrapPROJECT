{{--
  Status/tombol WhatsApp untuk baris Selesai di S6 (T-306 FR-09.1 & T-504 FR-09.2).
  - Mode manual (R1-R2): formulir POST biasa di tab baru menuju wa.me dengan draf terisi.
  - Mode api (R3, WA_MODE=api): tombol manual diganti status otomatis ("WhatsApp terkirim otomatis HH.MM",
    "Gagal kirim · Coba lagi", atau "Mengirim WhatsApp otomatis...") sehingga pelanggan tidak menerima pesan ganda.
  Variabel: $row['wa'] (QueueRowPresenter), $key (t|l; menjaga data-focus-key unik).
--}}
@php($wa = $row['wa'])
@if ($wa !== null)
    <div @class(['flex flex-wrap items-center gap-x-3 gap-y-2', 'justify-end' => $key === 't'])>
        @if (($wa['mode'] ?? 'manual') === 'api')
            @if ($wa['sent'])
                <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-success">
                    <x-icon name="check-circle" class="size-4 shrink-0" />
                    WhatsApp terkirim otomatis {{ $wa['sent_at'] }}
                </span>
            @elseif (! $wa['reachable'])
                <p class="inline-flex items-start gap-1.5 text-sm text-ink-2">
                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                    <span>Tidak bisa dikirim: nomor WhatsApp tidak valid atau data pelanggan sudah dihapus.</span>
                </p>
            @elseif ($wa['failed'])
                <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-danger">
                    <x-icon name="alert-triangle" class="size-4 shrink-0" />
                    Gagal kirim
                </span>
                <form method="POST" action="{{ $wa['url'] }}">
                    @csrf
                    <x-button type="submit" variant="secondary" data-focus-key="wa-retry-{{ $row['id'] }}-{{ $key }}">
                        Coba lagi<span class="sr-only"> kirim WhatsApp otomatis untuk {{ $row['plate'] }}</span>
                    </x-button>
                </form>
            @else
                <span class="inline-flex items-center gap-1.5 text-sm text-ink-2">
                    <x-icon name="clock" class="size-4 shrink-0" />
                    Mengirim WhatsApp otomatis...
                </span>
            @endif
        @else
            @if ($wa['sent'])
                <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-success">
                    <x-icon name="check-circle" class="size-4 shrink-0" />
                    Terkirim {{ $wa['sent_at'] }}
                </span>
            @endif

            @if ($wa['reachable'])
                <form method="POST" action="{{ $wa['url'] }}" target="_blank" rel="noopener noreferrer">
                    @csrf
                    <x-button type="submit" :variant="$wa['sent'] ? 'ghost' : 'secondary'" data-focus-key="wa-{{ $row['id'] }}-{{ $key }}">
                        <x-icon name="send" class="size-4 shrink-0" />
                        {{ $wa['sent'] ? 'Kirim ulang' : 'Kirim WhatsApp' }}<span class="sr-only"> ke pelanggan {{ $row['plate'] }}, membuka WhatsApp di tab baru</span>
                    </x-button>
                </form>
            @else
                <p class="inline-flex items-start gap-1.5 text-sm text-ink-2">
                    <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                    <span>Tidak bisa dikirim: nomor WhatsApp tidak valid atau data pelanggan sudah dihapus.</span>
                </p>
            @endif
        @endif
    </div>
@endif
