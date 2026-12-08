{{--
  S15 Pengingat perawatan (FR-16.1, UC-05, 04-UIUX-FLOW F7): "Siap kirim hari ini" dari ReminderJob, hanya pelanggan yang setuju
  dikirimi pengingat (TC-12). Tiap baris: pelanggan, layanan terakhir, "Kirim WhatsApp" (tautan wa.me berisi draf, tab baru),
  "Tandai terkirim" dan "Lewati" (formulir POST). Mengirim lewat WhatsApp dan menandai terkirim adalah dua langkah: Kasir yang
  mengirimnya, jadi tanda terkirim baru dipasang saat Kasir menekannya. Nomor tidak valid: tanpa tombol kirim, hanya "Lewati".
  Variabel: $rows (ReminderPresenter::row), $userName.
--}}
<x-layouts.staff title="Pengingat perawatan" role="kasir" active="pengingat">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold">Pengingat perawatan</h1>
        <p class="mt-1 max-w-prose text-base text-ink-2">
            Pelanggan yang setuju dikirimi pengingat dan jadwal perawatannya sudah tiba. Buka WhatsApp, kirim pesannya,
            lalu tekan Tandai terkirim. Lewati menghapus pengingat dari daftar tanpa mengirim.
        </p>

        <div class="mt-4 space-y-3">
            @include('partials.flash')
        </div>

        @if (count($rows) === 0)
            <x-empty-state class="mt-4" icon="bell" title="Tidak ada pengingat yang siap dikirim"
                text="Pengingat muncul di sini saat jadwal perawatan pelanggan yang setuju sudah tiba." />
        @else
            <p class="mt-4 text-base font-semibold text-ink" role="status"><span class="tnum">{{ count($rows) }}</span> pengingat siap dikirim</p>

            <ul class="mt-3 space-y-3">
                @foreach ($rows as $row)
                    <li id="pengingat-{{ $row['id'] }}" class="rounded-card border border-line bg-surface-raised p-4">
                        <div class="sm:flex sm:items-start sm:justify-between sm:gap-6">
                            <div class="min-w-0">
                                <h2 class="text-lg font-bold">{{ $row['customer'] }}</h2>
                                <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2">
                                    <x-plate :number="$row['plate']" />
                                    <span class="tnum text-base text-ink-2">{{ $row['whatsapp'] }}</span>
                                </div>
                                <p class="mt-2 text-base">
                                    {{ $row['service'] }}
                                    <span class="text-ink-2">· terakhir {{ $row['last_service'] }}</span>
                                </p>
                                <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-2">
                                    <span>Jatuh tempo <span class="font-semibold text-ink">{{ $row['due'] }}</span></span>
                                    @if ($row['overdue_days'] > 0)
                                        <x-status-label tone="warning" icon="clock">Terlambat {{ $row['overdue_days'] }} hari</x-status-label>
                                    @endif
                                </p>
                            </div>

                            <div class="mt-4 grid grid-cols-[minmax(0,1fr)_auto] gap-2 sm:mt-0 sm:w-56 sm:shrink-0 sm:grid-cols-1">
                                @if ($row['wa_link'])
                                    <x-button :href="$row['wa_link']" target="_blank" rel="noopener noreferrer" class="col-span-2 sm:col-span-1">
                                        <x-icon name="send" class="size-4 shrink-0" />
                                        Kirim WhatsApp<span class="sr-only"> ke {{ $row['customer'] }}, membuka WhatsApp di tab baru</span>
                                    </x-button>

                                    <form method="POST" action="{{ $row['sent_url'] }}">
                                        @csrf
                                        <x-button type="submit" variant="secondary" class="w-full" loadingText="Menyimpan...">
                                            Tandai terkirim<span class="sr-only"> {{ $row['plate'] }}</span>
                                        </x-button>
                                    </form>
                                @else
                                    <p class="col-span-2 flex items-start gap-1.5 text-sm text-ink-2 sm:col-span-1">
                                        <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                        <span>Nomor WhatsApp pelanggan tidak valid, jadi pengingat ini tidak bisa dikirim. Lewati untuk menghapusnya dari daftar.</span>
                                    </p>
                                @endif

                                <form method="POST" action="{{ $row['skip_url'] }}" @class(['col-span-2 sm:col-span-1' => ! $row['wa_link']])>
                                    @csrf
                                    <x-button type="submit" variant="ghost" class="w-full" loadingText="Memproses...">
                                        Lewati<span class="sr-only"> pengingat {{ $row['plate'] }}</span>
                                    </x-button>
                                </form>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-layouts.staff>
