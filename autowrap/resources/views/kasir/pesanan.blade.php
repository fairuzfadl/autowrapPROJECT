{{--
  S11 Detail pesanan (Kasir): ringkasan, tindakan, foto, dan riwayat tahap. Semua tindakan adalah dialog; setiap dialog
  dirender server dengan action-nya sendiri dan tampil sebagai bagian halaman tanpa JS (data-nojs-show).
  Tombol yang tidak berlaku tetap tampil nonaktif dengan alasan tertulis (04-UIUX-FLOW 5).
--}}
@use('App\Http\Presenters\LocalTime')
@use('App\Http\Presenters\StageActions')

@php
    $stage = $booking->stage;
    $plate = $booking->vehicle->plate_number;
    $reopen = $openDialog ?? (old('_dialog') ?: session('open_dialog'));
    $dialogOpens = in_array($reopen, ['tugaskan', 'ubah-jam', 'pindah-area', 'mundur', 'batalkan'], true);
    $taken = session('slot_taken');
    $advanceLabel = StageActions::advanceLabel($stage);
    $warnPhoto = StageActions::warnsAboutAfterPhoto($stage, auth()->user()->role, $hasAfterPhoto);
    $actions = [
        ['key' => 'tugaskan', 'label' => 'Tugaskan teknisi', 'reason' => StageActions::blockedReason('assign', $stage)],
        ['key' => 'ubah-jam', 'label' => 'Ubah jam', 'reason' => StageActions::blockedReason('reschedule', $stage)],
        ['key' => 'pindah-area', 'label' => 'Pindah area', 'reason' => StageActions::blockedReason('area', $stage)],
        ['key' => 'mundur', 'label' => 'Mundur tahap', 'reason' => StageActions::blockedReason('rollback', $stage)],
    ];
@endphp

<x-layouts.staff :title="'Pesanan '.$plate" role="kasir" active="antrean">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl"
        x-data="bookingDetail(@js([
            'openDialog' => $dialogOpens ? $reopen : null,
            'railUrl' => route('kasir.jam-kosong'),
            'bookingId' => $booking->id,
        ]))">

        <a href="{{ route('kasir.antrean') }}" class="touch -ml-2 inline-flex items-center gap-2 rounded-control px-2 font-semibold text-action hover:text-action-hover">
            <x-icon name="arrow-left" />
            Kembali ke antrean
        </a>

        <header class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-2xl font-bold">
                    <x-plate :number="$plate" size="lg" />
                    <span>{{ $booking->service->name }}</span>
                </h1>
                <p class="tnum mt-1 text-base text-ink-2">{{ $dayLabel }} · {{ $timeRange }} · Area {{ $booking->workArea->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-stage-badge :stage="$stage->value" />
                @if ($late)
                    <x-late-badge />
                @endif
            </div>
        </header>

        <div class="mt-4 space-y-3">
            @include('partials.flash', ['showErrors' => ! $dialogOpens])
        </div>

        <section aria-labelledby="aksi" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="aksi" class="text-lg font-bold">Tindakan</h2>

            <div class="mt-3">
                @if ($advanceLabel)
                    <form method="POST" action="{{ route('bookings.stage', $booking) }}"
                        @if ($warnPhoto) data-warn-after-photo="{{ $ctx['afterPhotoQuestion'] }}" data-warn-confirm-label="{{ \Illuminate\Support\Str::lcfirst($advanceLabel) }}" @endif>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="action" value="advance">
                        <input type="hidden" name="expected_from" value="{{ $stage->value }}">
                        <input type="hidden" name="from" value="detail">
                        <x-button type="submit" size="lg" loadingText="Memproses...">{{ $advanceLabel }}</x-button>
                    </form>
                @else
                    <p class="text-base text-ink-2">
                        {{ $stage->value === 'diambil' ? 'Pesanan sudah diambil. Tidak ada tahap berikutnya.' : 'Pesanan ini dibatalkan.' }}
                    </p>
                @endif
            </div>

            <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($actions as $action)
                    <li>
                        @if ($action['reason'] === null)
                            <x-button variant="secondary" class="w-full" data-js-only x-on:click="$dispatch('open-dialog', '{{ $action['key'] }}')">{{ $action['label'] }}</x-button>
                        @else
                            <x-button variant="secondary" class="w-full" disabled>{{ $action['label'] }}</x-button>
                            <p class="mt-1 text-sm text-ink-2">{{ $action['reason'] }}</p>
                        @endif
                    </li>
                @endforeach
                <li>
                    @if (StageActions::blockedReason('cancel', $stage) === null)
                        <x-button variant="danger-outline" class="w-full" data-js-only x-on:click="$dispatch('open-dialog', 'batalkan')">Batalkan pesanan</x-button>
                    @else
                        <x-button variant="danger-outline" class="w-full" disabled>Batalkan pesanan</x-button>
                        <p class="mt-1 text-sm text-ink-2">{{ StageActions::blockedReason('cancel', $stage) }}</p>
                    @endif
                </li>
            </ul>
        </section>

        {{-- Nota (S12, FR-12): "Buat nota" membuat nota lalu membuka S12; bila nota sudah ada tombolnya menjadi "Lihat nota". --}}
        <section aria-labelledby="judul-nota" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-nota" class="text-lg font-bold">Nota dan pembayaran</h2>
            @if ($invoice)
                <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <p class="font-mono text-base font-medium">{{ $invoice->invoice_number }}</p>
                    <x-invoice-status :status="$balance->status" />
                    <p class="text-base text-ink-2">Sisa tagihan <x-money :amount="$balance->remaining" class="font-semibold text-ink" /></p>
                </div>
                <div class="mt-3">
                    <x-button :href="route('kasir.nota.show', $booking)" variant="secondary">Lihat nota<span class="sr-only"> {{ $invoice->invoice_number }}</span></x-button>
                </div>
            @elseif ($stage->value === 'batal')
                <p class="mt-2 text-base text-ink-2">Pesanan ini dibatalkan, jadi nota tidak dapat dibuat.</p>
                <div class="mt-3"><x-button variant="secondary" disabled>Buat nota</x-button></div>
            @else
                <p class="mt-2 text-base text-ink-2">
                    Belum ada nota. Total tagihan <x-money :amount="$booking->price" class="font-semibold text-ink" />, mengikuti harga saat pesanan dibuat.
                </p>
                <form method="POST" action="{{ route('bookings.invoice.store', $booking) }}" class="mt-3">
                    @csrf
                    <x-button type="submit" variant="secondary" loadingText="Membuat nota...">Buat nota</x-button>
                </form>
            @endif
        </section>

        <section aria-labelledby="ringkasan" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="ringkasan" class="text-lg font-bold">Ringkasan pesanan</h2>
            <div class="mt-3"><x-booking-code :code="$booking->booking_code" /></div>
            <dl class="mt-4 grid gap-x-6 gap-y-3 text-base sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-ink-2">Pelanggan</dt>
                    <dd class="font-semibold"><a href="{{ route('pelanggan.show', $booking->customer) }}" class="underline underline-offset-2 hover:text-action">{{ $booking->customer->name }}</a></dd>
                </div>
                <div><dt class="text-sm text-ink-2">WhatsApp</dt><dd class="tnum font-semibold">{{ $booking->customer->whatsapp }}</dd></div>
                <div><dt class="text-sm text-ink-2">Layanan</dt><dd class="font-semibold">{{ $booking->service->name }}</dd></div>
                <div><dt class="text-sm text-ink-2">Ukuran mobil</dt><dd class="font-semibold">{{ $booking->car_size->label() }}</dd></div>
                <div><dt class="text-sm text-ink-2">Harga</dt><dd class="font-semibold"><x-money :amount="$booking->price" /></dd></div>
                <div><dt class="text-sm text-ink-2">Sumber</dt><dd class="font-semibold">{{ $booking->source->label() }}</dd></div>
                <div><dt class="text-sm text-ink-2">Area kerja</dt><dd class="font-mono font-medium">{{ $booking->workArea->name }}</dd></div>
                <div><dt class="text-sm text-ink-2">Teknisi</dt><dd class="font-semibold">{{ $booking->technician?->name ?? 'Belum ditugaskan' }}</dd></div>
                @if ($booking->cancel_reason)
                    <div class="sm:col-span-2"><dt class="text-sm text-ink-2">Alasan batal</dt><dd class="font-semibold">{{ $booking->cancel_reason }}</dd></div>
                @endif
            </dl>
        </section>

        <section id="foto" aria-labelledby="judul-foto" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-foto" class="text-lg font-bold">Foto pengerjaan</h2>
            <div class="mt-3 grid gap-6 sm:grid-cols-2">
                @foreach (['sebelum' => 'Sebelum', 'sesudah' => 'Sesudah'] as $type => $typeLabel)
                    <div>
                        <h3 class="font-semibold">{{ $typeLabel }}</h3>
                        @if ($photosByType[$type]->isEmpty())
                            <p class="mt-2 text-sm text-ink-2">Belum ada foto {{ $type }}.</p>
                        @else
                            <ul class="mt-2 grid grid-cols-2 gap-2">
                                @foreach ($photosByType[$type] as $photo)
                                    <li>
                                        <a href="{{ route('photos.show', $photo) }}" target="_blank" rel="noopener" class="block">
                                            <img src="{{ route('photos.show', $photo) }}" loading="lazy" width="320" height="240"
                                                alt="Foto {{ $type }} pengerjaan {{ $plate }}, diunggah {{ LocalTime::clock($photo->created_at) }}"
                                                class="aspect-[4/3] w-full rounded-control border border-line object-cover">
                                        </a>
                                        <details class="mt-1">
                                            <summary class="touch inline-flex cursor-pointer items-center text-sm font-semibold text-danger">Hapus foto</summary>
                                            <form method="POST" action="{{ route('photos.destroy', $photo) }}" class="mt-1 space-y-2">
                                                @csrf
                                                @method('DELETE')
                                                <p class="text-sm text-ink">Hapus foto ini? Foto yang dihapus tidak dapat dikembalikan.</p>
                                                <x-button type="submit" variant="danger-outline" loadingText="Menghapus...">Ya, hapus foto</x-button>
                                            </form>
                                        </details>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($stage->value !== 'batal')
                            <form method="POST" action="{{ route('bookings.photos.store', $booking) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                                @csrf
                                <input type="hidden" name="type" value="{{ $type }}">
                                <label for="foto-{{ $type }}" class="block text-sm font-semibold text-ink">Unggah foto {{ $type }}</label>
                                <input id="foto-{{ $type }}" type="file" name="photo" accept="image/*" required
                                    class="block w-full text-base text-ink file:mr-3 file:min-h-11 file:rounded-control file:border file:border-action file:bg-surface-raised file:px-3 file:font-semibold file:text-action">
                                <x-button type="submit" variant="secondary" loadingText="Mengunggah...">Unggah</x-button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="mt-3 text-sm text-ink-2">JPEG, PNG, atau WebP, maksimal 10 MB. Foto dikompres di server.</p>
        </section>

        <section aria-labelledby="riwayat" class="mt-6 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="riwayat" class="text-lg font-bold">Riwayat tahap</h2>
            <div class="mt-3 overflow-x-auto" role="region" aria-label="Riwayat tahap, geser untuk melihat semua kolom" tabindex="0">
                <table class="w-full min-w-[32rem] border-collapse text-table">
                    <caption class="sr-only">Riwayat perubahan tahap pesanan, dari yang paling awal</caption>
                    <thead class="border-b border-control text-left text-ink-2">
                        <tr>
                            <th scope="col" class="py-2 pr-3 font-semibold">Waktu</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Dari ke</th>
                            <th scope="col" class="py-2 pr-3 font-semibold">Oleh</th>
                            <th scope="col" class="py-2 font-semibold">Alasan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($history as $log)
                            <tr class="align-top">
                                <td class="tnum whitespace-nowrap py-2 pr-3">{{ LocalTime::dayShort($log->changed_at) }} {{ LocalTime::clock($log->changed_at) }}</td>
                                <td class="py-2 pr-3">{{ $log->from_stage?->label() ?? 'Baru' }} <span aria-hidden="true">→</span><span class="sr-only">ke</span> {{ $log->to_stage->label() }}</td>
                                <td class="py-2 pr-3">{{ $log->changedBy?->name ?? 'Pelanggan (online)' }}</td>
                                <td class="py-2">{{ $log->reason ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-3 text-ink-2">Belum ada riwayat tahap.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @include('kasir.partials.dialog-assign', ['technicians' => $technicians, 'from' => 'detail', 'booking' => $booking])
        @include('kasir.partials.dialog-reason', ['mode' => 'rollback', 'from' => 'detail', 'booking' => $booking, 'ctx' => $ctx])
        @include('kasir.partials.dialog-reason', ['mode' => 'cancel', 'from' => 'detail', 'booking' => $booking, 'ctx' => $ctx])
        @include('partials.photo-warning-dialog')

        {{-- Ubah jam (FR-04.2): tanggal + rel slot. Slot milik pesanan ini sendiri tidak dihitung Penuh. --}}
        <x-dialog name="ubah-jam" :title="'Ubah jam '.$plate" data-nojs-show>
            @if (! $ctx['canReschedule'])
                <x-alert variant="info">{{ StageActions::blockedReason('reschedule', $stage) }}</x-alert>
            @else
                @if (is_array($taken) && ($taken['context'] ?? null) === 'reschedule')
                    <x-alert variant="warning" title="Jam tersebut penuh" class="mb-4">
                        <p>{{ $taken['message'] }}</p>
                    </x-alert>
                @endif

                <form method="GET" action="{{ route('kasir.pesanan.show', $booking) }}" class="mb-4 flex items-end gap-2">
                    <input type="hidden" name="buka" value="ubah-jam">
                    <div class="min-w-0 flex-1">
                        <x-input type="date" name="tanggal" label="Tanggal" :value="$railDate" :min="$minDate" :max="$maxDate" x-on:change="onDateChanged($event)" />
                    </div>
                    <x-button type="submit" variant="secondary" data-nojs-only>Lihat jam kosong</x-button>
                </form>

                <form method="POST" action="{{ route('bookings.schedule', $booking) }}" novalidate>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="_dialog" value="ubah-jam">
                    <input type="hidden" name="date" value="{{ $railDate }}" data-rail-date>
                    @error('date')
                        <x-alert variant="danger" class="mb-3">{{ $message }}</x-alert>
                    @enderror
                    <div data-rail-box aria-live="polite">
                        <x-slot-rail :slots="$railSlots" :selected="old('time')" />
                    </div>

                    @if (is_array($taken) && ($taken['context'] ?? null) === 'reschedule' && ! empty($taken['times']))
                        <div class="mt-4">
                            <p class="mb-2 font-semibold text-ink">Jam kosong terdekat</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach (array_slice($taken['times'], 0, 3) as $suggestion)
                                    <button type="submit" name="time" value="{{ $suggestion }}"
                                        class="touch inline-flex items-center rounded-control border border-action bg-surface-raised px-4 py-2 font-mono text-base font-semibold text-action transition-colors duration-fast hover:bg-primary-50">
                                        {{ str_replace(':', '.', $suggestion) }}<span class="sr-only"> pakai jam ini</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <x-button variant="secondary" x-on:click="close()">Kembali</x-button>
                        <x-button type="submit" loadingText="Menyimpan...">Simpan jam baru</x-button>
                    </div>
                </form>
            @endif
        </x-dialog>

        {{-- Pindah area (FR-04.3): hanya area yang kosong pada seluruh jam pesanan ini. --}}
        <x-dialog name="pindah-area" :title="'Pindah area '.$plate" data-nojs-show>
            @if (! $ctx['canMoveArea'])
                <x-alert variant="info">{{ StageActions::blockedReason('area', $stage) }}</x-alert>
            @else
                <p class="tnum text-base text-ink">Area saat ini <strong class="font-mono">{{ $booking->workArea->name }}</strong>, jam {{ $timeRange }}.</p>

                @if (is_array($taken) && ($taken['context'] ?? null) === null && ! empty($taken['message']))
                    <x-alert variant="danger" class="mt-3">{{ $taken['message'] }}</x-alert>
                @endif
                @error('work_area_id')
                    <x-alert variant="danger" class="mt-3">{{ $message }}</x-alert>
                @enderror

                @if ($freeAreas->isEmpty())
                    <x-alert variant="warning" class="mt-3">Tidak ada area lain yang kosong pada jam ini. Ubah jam pesanan atau tunggu area lain selesai.</x-alert>
                    <div class="mt-4 flex justify-end">
                        <x-button variant="secondary" x-on:click="close()">Kembali</x-button>
                    </div>
                @else
                    <form method="POST" action="{{ route('bookings.area', $booking) }}" class="mt-3" novalidate>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="_dialog" value="pindah-area">
                        <fieldset>
                            <legend class="mb-2 font-semibold text-ink">Pilih area yang kosong</legend>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                @foreach ($freeAreas as $area)
                                    <label class="touch flex cursor-pointer items-center gap-3 rounded-control border border-control bg-surface-raised px-3 py-2 text-base text-ink has-[:checked]:border-action has-[:checked]:bg-primary-50 has-[:checked]:font-semibold">
                                        <input type="radio" name="work_area_id" value="{{ $area->id }}" class="size-5 shrink-0 accent-action" @checked((int) old('work_area_id') === $area->id) required>
                                        <span class="font-mono">{{ $area->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <x-button variant="secondary" x-on:click="close()">Kembali</x-button>
                            <x-button type="submit" loadingText="Menyimpan...">Pindahkan</x-button>
                        </div>
                    </form>
                @endif
            @endif
        </x-dialog>
    </div>
</x-layouts.staff>
