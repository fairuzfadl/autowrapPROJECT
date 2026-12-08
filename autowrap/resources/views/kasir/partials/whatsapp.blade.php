{{--
  "Kirim WhatsApp" untuk baris Selesai di S6 (T-306, FR-09.1). Formulir POST biasa yang dibuka di tab baru: server mencatat
  pesan Terkirim lalu mengalihkan tab itu ke wa.me dengan draf terisi, jadi tombolnya berfungsi tanpa JS dan papan di tab
  semula tetap berjalan (polling 10 detik menampilkan "Terkirim" pada barisnya). Sengaja tanpa loadingText: forms.js
  menandai formulir yang sedang dikirim, dan itu akan menghentikan polling papan.
  Tiga keadaan: belum terkirim ("Kirim WhatsApp"), terkirim ("Terkirim 10.42" + "Kirim ulang"), dan pelanggan tidak dapat
  dihubungi (alasan tertulis, tanpa tombol). Variabel: $row['wa'] (QueueRowPresenter), $key (t|l; menjaga data-focus-key unik).
--}}
@php($wa = $row['wa'])
@if ($wa !== null)
    <div @class(['flex flex-wrap items-center gap-x-3 gap-y-2', 'justify-end' => $key === 't'])>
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
    </div>
@endif
