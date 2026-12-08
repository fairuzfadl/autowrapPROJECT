{{--
  S14 Garansi dan keluhan (FR-15, UC-11, 04-UIUX-FLOW F7). Garansi terbaru dulu, dengan pencarian (plat, nama, WhatsApp) dan
  filter Aktif/Kedaluwarsa. Setiap garansi membuka daftar keluhannya: catat keluhan baru, lalu ubah status (Baru, Diproses,
  Selesai) dan catatan penanganan. Semuanya formulir biasa dan <details> bawaan, jadi jalan tanpa JS.
  Satu halaman memuat banyak formulir bernama sama: kolom tersembunyi `_form` menandai yang dikirim, `_garansi` membuka barisnya,
  `q` dan `saring` menjaga pencarian dan filter (lihat WarrantyListState). Hanya formulir yang dikirim memulihkan isian dan galatnya.
  Variabel: $rows (WarrantyPresenter::row), $term, $status (aktif|kedaluwarsa|null), $limit, $limited, $openId, $userName.
--}}
@use('App\Enums\ClaimStatus')
@php
    $filters = ['' => 'Semua', 'aktif' => 'Aktif', 'kedaluwarsa' => 'Kedaluwarsa'];
    $claimOptions = collect(ClaimStatus::cases())->mapWithKeys(fn (ClaimStatus $case): array => [$case->value => $case->label()])->all();
    $claimTone = [
        'baru' => ['warning', 'alert-triangle'],
        'diproses' => ['info', 'wrench'],
        'selesai' => ['success', 'check-circle'],
    ];
    $searching = $term !== '' || $status !== null;
    $joiner = $term !== '' ? ', ' : ' ';
    $summary = count($rows).' garansi'
        .($term !== '' ? ' untuk “'.$term.'”' : '')
        .match ($status) {
            'aktif' => $joiner.'yang masih aktif',
            'kedaluwarsa' => $joiner.'yang sudah kedaluwarsa',
            default => '',
        }.'.';
    $rowTargeted = $openId > 0 && collect($rows)->contains(fn (array $row): bool => $row['id'] === $openId);
@endphp

<x-layouts.staff title="Garansi dan keluhan" role="kasir" active="garansi">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold">Garansi dan keluhan</h1>

        @unless ($rowTargeted)
            <div class="mt-4 space-y-3">
                @include('partials.flash', ['showErrors' => false])
            </div>
        @endunless

        <form method="GET" action="{{ route('garansi.index') }}" role="search" class="mt-4">
            <div class="flex items-end gap-2">
                <div class="min-w-0 flex-1">
                    <x-input type="search" name="q" label="Cari garansi" :value="$term" autocomplete="off" enterkeyhint="search"
                        help="Plat nomor, nama, atau nomor WhatsApp pelanggan." />
                </div>
                <x-button type="submit">
                    <x-icon name="search" />
                    Cari
                </x-button>
            </div>

            @if ($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif

            <div role="group" aria-label="Saring menurut masa berlaku" class="mt-3 flex flex-wrap gap-2">
                @foreach ($filters as $value => $label)
                    <button type="submit" name="status" value="{{ $value }}" aria-pressed="{{ ($status ?? '') === $value ? 'true' : 'false' }}"
                        class="touch inline-flex items-center rounded-control border border-control bg-surface-raised px-3 py-2 text-base font-semibold text-ink transition-colors duration-fast hover:bg-surface-sunken aria-pressed:border-action aria-pressed:bg-primary-50 aria-pressed:text-action-hover">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </form>

        @if ($searching)
            <p class="mt-3 text-sm text-ink-2" role="status">
                {{ $summary }}
                <a href="{{ route('garansi.index') }}" class="font-semibold text-action underline underline-offset-2 hover:text-action-hover">Hapus pencarian</a>
            </p>
        @else
            <p class="mt-3 text-sm text-ink-2">Garansi terbaru dulu.</p>
        @endif

        @if (count($rows) === 0)
            @if ($searching)
                <x-empty-state class="mt-3" icon="search" title="Tidak ada garansi yang cocok"
                    text="Coba plat, nama, atau nomor WhatsApp yang lain, atau pilih filter Semua.">
                    <x-button :href="route('garansi.index')" variant="secondary">Tampilkan semua garansi</x-button>
                </x-empty-state>
            @else
                <x-empty-state class="mt-3" icon="shield" title="Belum ada garansi"
                    text="Garansi dibuat otomatis saat pesanan dengan layanan bergaransi diselesaikan." />
            @endif
        @else
            <ul class="mt-3 space-y-3">
                @foreach ($rows as $row)
                    @php
                        $isOpen = $row['id'] === $openId;
                        $formKey = 'klaim-baru-'.$row['id'];
                        $newClaimTarget = $isOpen && old('_form') === $formKey;
                        $claimCount = count($row['claims']);
                    @endphp
                    <li id="garansi-{{ $row['id'] }}" class="scroll-mt-12 rounded-card border border-line bg-surface-raised lg:scroll-mt-0">
                        <div class="p-4">
                            <h2 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-lg font-bold">
                                <x-plate :number="$row['plate']" />
                                <span>{{ $row['service'] }}</span>
                            </h2>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                @if ($row['expired'])
                                    <x-status-label tone="neutral" icon="clock">Kedaluwarsa</x-status-label>
                                @else
                                    <x-status-label tone="success" icon="shield">Aktif</x-status-label>
                                @endif
                                @if ($row['open_claims'] > 0)
                                    <x-status-label tone="warning" icon="alert-triangle">{{ $row['open_claims'] }} keluhan belum selesai</x-status-label>
                                @endif
                            </div>
                            <p class="mt-2 text-base text-ink-2">
                                {{ $row['customer'] }} · berlaku {{ $row['from'] }} s.d. <span class="font-semibold text-ink">{{ $row['until'] }}</span>
                            </p>
                            <a href="{{ $row['booking_url'] }}" class="touch -mb-2 mt-1 inline-flex items-center font-semibold text-action underline underline-offset-2 hover:text-action-hover">Lihat pesanan<span class="sr-only"> {{ $row['plate'] }}</span></a>
                        </div>

                        <details class="group border-t border-line" @if ($isOpen) open @endif>
                            <summary class="touch flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-2 font-semibold text-action hover:text-action-hover [&::-webkit-details-marker]:hidden">
                                <span>{{ $claimCount === 0 ? 'Catat keluhan' : 'Keluhan ('.$claimCount.')' }}<span class="sr-only"> {{ $row['plate'] }}</span></span>
                                <x-icon name="chevron-down" class="size-5 shrink-0 transition-transform duration-fast group-open:rotate-180" />
                            </summary>

                            <div class="space-y-4 px-4 pb-4 pt-2">
                                @if ($isOpen && (session('ok') || session('error')))
                                    <div class="space-y-3">
                                        @if (session('ok'))
                                            <x-alert variant="success">{{ session('ok') }}</x-alert>
                                        @endif
                                        @if (session('error'))
                                            <x-alert variant="danger">{{ session('error') }}</x-alert>
                                        @endif
                                    </div>
                                @endif

                                @if ($row['expired'])
                                    <x-alert variant="info">Garansi ini sudah kedaluwarsa. Keluhan tetap bisa dicatat, dan Kasir yang memutuskan penanganannya.</x-alert>
                                @endif

                                @if ($claimCount > 0)
                                    <ul class="space-y-3" aria-label="Keluhan {{ $row['plate'] }}">
                                        @foreach ($row['claims'] as $claim)
                                            @php
                                                $updateKey = 'klaim-ubah-'.$claim['id'];
                                                $updateTarget = $isOpen && old('_form') === $updateKey;
                                                [$tone, $icon] = $claimTone[$claim['status']->value];
                                            @endphp
                                            <li class="rounded-control border border-line p-3">
                                                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                                    <x-status-label :tone="$tone" :icon="$icon">{{ $claim['status']->label() }}</x-status-label>
                                                    <p class="text-sm text-ink-2">Dicatat {{ $claim['created'] }}</p>
                                                </div>
                                                <p class="mt-2 whitespace-pre-line break-words text-base text-ink">{{ $claim['complaint'] }}</p>

                                                <form method="POST" action="{{ $claim['update_url'] }}" class="mt-3 space-y-3" novalidate>
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="q" value="{{ $term }}">
                                                    <input type="hidden" name="saring" value="{{ $status }}">
                                                    <input type="hidden" name="_garansi" value="{{ $row['id'] }}">
                                                    <input type="hidden" name="_form" value="{{ $updateKey }}">

                                                    <div class="grid gap-3 sm:grid-cols-[12rem_minmax(0,1fr)]">
                                                        <x-select name="status" label="Status penanganan" :id="'status-keluhan-'.$claim['id']"
                                                            :options="$claimOptions" :selected="$claim['status']->value" :restore="$updateTarget" required />
                                                        <x-textarea name="handling_note" label="Catatan penanganan" optional rows="2" maxlength="2000"
                                                            :id="'catatan-keluhan-'.$claim['id']" :value="$claim['note']" :restore="$updateTarget"
                                                            placeholder="Contoh: dijadwalkan perbaikan hari Sabtu" />
                                                    </div>
                                                    <div class="flex justify-end">
                                                        <x-button type="submit" variant="secondary" loadingText="Menyimpan...">
                                                            Simpan perubahan<span class="sr-only"> keluhan {{ $claim['created'] }}</span>
                                                        </x-button>
                                                    </div>
                                                </form>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                <form method="POST" action="{{ $row['store_url'] }}" class="space-y-3" novalidate>
                                    @csrf
                                    <input type="hidden" name="q" value="{{ $term }}">
                                    <input type="hidden" name="saring" value="{{ $status }}">
                                    <input type="hidden" name="_garansi" value="{{ $row['id'] }}">
                                    <input type="hidden" name="_form" value="{{ $formKey }}">

                                    <x-textarea name="complaint" :label="$claimCount === 0 ? 'Keluhan pelanggan' : 'Keluhan baru'" required rows="3" maxlength="2000"
                                        :id="'keluhan-baru-'.$row['id']" :restore="$newClaimTarget"
                                        help="Tulis apa yang dikeluhkan pelanggan. Status awalnya Baru." />
                                    <div class="flex justify-end">
                                        <x-button type="submit" loadingText="Menyimpan...">
                                            Simpan keluhan<span class="sr-only"> {{ $row['plate'] }}</span>
                                        </x-button>
                                    </div>
                                </form>
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>

            @if ($limited)
                <p class="mt-3 text-sm text-ink-2">Menampilkan {{ $limit }} garansi terbaru. Persempit pencarian untuk melihat yang lain.</p>
            @endif
        @endif
    </div>
</x-layouts.staff>
