{{--
  S19 Pengaturan (SRS 2.6, FR-02.3, FR-23.4; belum ada mockup SDD, mengikuti gaya S8): satu halaman, empat bagian dengan formulir
  masing-masing: Profil usaha, Jam buka dan hari tutup, Tanggal libur, Area kerja. Panjang slot tetap 30 menit dan hanya ditampilkan.
  Semua pesan (sukses, galat isian, penolakan aturan pesanan mendatang) tampil di atas halaman, karena pengalihan tidak memakai
  #bagian; fokus pindah ke isian pertama yang salah. Tombol simpan semuanya sekunder: empat formulir yang berdiri sendiri, tanpa satu aksi utama.
  Satu halaman memuat banyak formulir bernama sama (nama area): kolom tersembunyi `_area` dan `_form` menandai yang dikirim,
  dan hanya formulir itu yang memulihkan isian dan galatnya.
  Variabel: $settings (BusinessSettingsService::current), $timeOptions, $weekdays, $holidays, $areas, $today (Y-m-d), $userName.
--}}
@php
    // Kotak yang tidak dicentang tidak terkirim: setelah formulir jam gagal, daftar yang hilang berarti "tidak ada hari tutup".
    $closed = old('closed_weekdays');
    $closed = array_map('strval', is_array($closed) ? $closed : (old('_form') === 'jam' ? [] : $settings['closed_weekdays']));
    $renameTarget = (int) old('_area');
    $newAreaTarget = old('_form') === 'area-baru';
    $sections = ['profil' => 'Profil usaha', 'jam' => 'Jam buka dan hari tutup', 'libur' => 'Tanggal libur', 'area' => 'Area kerja'];
@endphp

<x-layouts.staff title="Pengaturan" role="pemilik" active="pengaturan">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-bold sm:text-3xl">Pengaturan</h1>

        <nav aria-label="Bagian pengaturan" class="mt-3">
            <ul class="flex flex-wrap gap-x-1 gap-y-0">
                @foreach ($sections as $anchor => $label)
                    <li><a href="#{{ $anchor }}" class="touch inline-flex items-center rounded-control px-3 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="mt-3 space-y-3">
            @include('partials.flash')
        </div>

        {{-- Profil usaha --}}
        <section id="profil" aria-labelledby="judul-profil" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-profil" class="text-lg font-bold">Profil usaha</h2>
            <p class="mt-0.5 text-sm text-ink-2">Tampil di beranda dan halaman status untuk pelanggan.</p>
            <form method="POST" action="{{ route('pemilik.pengaturan.profil') }}" novalidate class="mt-3">
                @csrf
                @method('PATCH')
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-input name="business_name" label="Nama usaha" :value="$settings['business_name']" required maxlength="100" autocomplete="off" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-textarea name="address" label="Alamat" :value="$settings['address']" rows="2" optional maxlength="255" />
                    </div>
                    <x-input name="whatsapp" type="tel" label="Nomor WhatsApp" :value="$settings['whatsapp']" required inputmode="tel" autocomplete="off"
                        help="Untuk dihubungi pelanggan, mis. 0812-3456-7890." />
                    <x-input name="map_url" type="url" label="Tautan peta" :value="$settings['map_url']" optional maxlength="500" autocomplete="off" inputmode="url" autocapitalize="none"
                        help="Alamat web yang diawali https://." />
                </div>
                <div class="mt-4">
                    <x-button type="submit" variant="secondary" loadingText="Menyimpan...">Simpan profil</x-button>
                </div>
            </form>
        </section>

        {{-- Jam buka dan hari tutup --}}
        <section id="jam" aria-labelledby="judul-jam" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-jam" class="text-lg font-bold">Jam buka dan hari tutup</h2>
            <p class="mt-0.5 max-w-prose text-sm text-ink-2">Menentukan jam yang bisa dipesan pelanggan. Perubahan ditolak bila ada pesanan mendatang yang jadi di luar jam atau jatuh pada hari yang ditutup.</p>
            <form method="POST" action="{{ route('pemilik.pengaturan.jam') }}" novalidate class="mt-3">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_form" value="jam">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-select name="open_time" label="Jam buka" :options="$timeOptions" :selected="$settings['open_time']" required />
                    <x-select name="close_time" label="Jam tutup" :options="$timeOptions" :selected="$settings['close_time']" required />
                    <x-input name="max_advance_days" label="Pemesanan paling jauh (hari)" :value="$settings['max_advance_days']" required inputmode="numeric" autocomplete="off"
                        help="Dari 1 sampai 30 hari ke depan." />
                    <div>
                        <p class="mb-1.5 font-semibold text-ink">Panjang slot</p>
                        <p class="touch flex items-center text-base text-ink">{{ $settings['slot_minutes'] }} menit</p>
                        <p class="text-sm text-ink-2">Tetap. Jadwal yang sudah tersimpan bergantung padanya.</p>
                    </div>
                </div>

                <fieldset class="mt-4" aria-describedby="{{ $errors->has('closed_weekdays') ? 'hari-tutup-help hari-tutup-error' : 'hari-tutup-help' }}">
                    <legend class="mb-1 font-semibold text-ink">Hari tutup mingguan</legend>
                    <p id="hari-tutup-help" class="mb-1 text-sm text-ink-2">Centang hari bengkel libur setiap pekan. Minimal satu hari harus buka.</p>
                    <div class="grid grid-cols-2 gap-x-4 sm:grid-cols-4">
                        @foreach ($weekdays as $number => $name)
                            <label for="tutup-{{ $number }}" class="flex min-h-touch cursor-pointer items-center gap-3 py-1.5">
                                <input type="checkbox" id="tutup-{{ $number }}" name="closed_weekdays[]" value="{{ $number }}"
                                    @checked(in_array((string) $number, $closed, true))
                                    @if ($errors->has('closed_weekdays') && $loop->first) aria-invalid="true" @endif
                                    class="size-6 shrink-0 cursor-pointer accent-primary-700">
                                <span class="text-base text-ink">{{ $name }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if ($errors->has('closed_weekdays'))
                        <p id="hari-tutup-error" class="mt-1 flex items-start gap-1.5 text-sm font-semibold text-danger">
                            <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                            <span>{{ $errors->first('closed_weekdays') }}</span>
                        </p>
                    @endif
                </fieldset>

                <div class="mt-4">
                    <x-button type="submit" variant="secondary" loadingText="Menyimpan...">Simpan jam</x-button>
                </div>
            </form>
        </section>

        {{-- Tanggal libur --}}
        <section id="libur" aria-labelledby="judul-libur" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-libur" class="text-lg font-bold">Tanggal libur</h2>
            <p class="mt-0.5 max-w-prose text-sm text-ink-2">Pemesanan pada tanggal libur ditutup. Hanya tanggal yang akan datang ditampilkan.</p>

            <form method="POST" action="{{ route('pemilik.libur.store') }}" novalidate class="mt-3">
                @csrf
                <div class="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)_auto] sm:items-start">
                    <x-input name="date" id="libur-tanggal" type="date" label="Tanggal libur" required min="{{ $today }}" />
                    <x-input name="note" id="libur-keterangan" label="Keterangan" optional maxlength="255" autocomplete="off" placeholder="Mis. Idulfitri" />
                    <div class="sm:mt-8">
                        <x-button type="submit" variant="secondary" loadingText="Menyimpan..." class="w-full sm:w-auto">Tambah libur</x-button>
                    </div>
                </div>
            </form>

            @if ($holidays === [])
                <p class="mt-4 text-base text-ink-2">Belum ada tanggal libur yang akan datang.</p>
            @else
                <ul class="mt-4 divide-y divide-line rounded-control border border-line" aria-label="Tanggal libur yang akan datang">
                    @foreach ($holidays as $holiday)
                        <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-3 py-2">
                            <p class="min-w-0">
                                <span class="font-semibold text-ink">{{ $holiday['label'] }}</span>
                                @if ($holiday['note'])<span class="text-ink-2"> · {{ $holiday['note'] }}</span>@endif
                            </p>
                            <form method="POST" action="{{ route('pemilik.libur.destroy', $holiday['id']) }}">
                                @csrf
                                @method('DELETE')
                                <x-button type="submit" variant="secondary" loadingText="Menghapus...">Hapus<span class="sr-only"> libur {{ $holiday['label'] }}</span></x-button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Area kerja --}}
        <section id="area" aria-labelledby="judul-area" class="mt-6 scroll-mt-4 rounded-card border border-line bg-surface-raised p-4 sm:p-5">
            <h2 id="judul-area" class="text-lg font-bold">Area kerja</h2>
            <p class="mt-0.5 max-w-prose text-sm text-ink-2">Tempat mobil dikerjakan. Pesanan baru ditempatkan di area aktif yang kosong. Nama paling banyak 20 karakter. Area dinonaktifkan, tidak dihapus, supaya pesanan lama tetap menunjuk ke areanya.</p>

            <ul class="mt-3 space-y-3">
                @foreach ($areas as $area)
                    @php $target = $renameTarget === $area['id']; @endphp
                    <li>
                        <div role="group" aria-label="Area {{ $area['name'] }}" class="rounded-control border border-line p-3">
                        <div class="flex flex-wrap items-start gap-x-3 gap-y-2">
                            <form method="POST" action="{{ route('pemilik.area.update', $area['id']) }}" novalidate class="flex min-w-0 flex-1 flex-wrap items-start gap-2">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="_area" value="{{ $area['id'] }}">
                                <div class="min-w-[10rem] flex-1">
                                    <x-input name="name" :id="'area-nama-'.$area['id']" label="Nama area" :value="$target ? old('name') : $area['name']" :restore="false"
                                        :error="$target ? $errors->first('name') : null" maxlength="20" autocomplete="off" class="font-mono" />
                                </div>
                                <x-button type="submit" variant="secondary" loadingText="Menyimpan..." class="mt-8">Simpan nama<span class="sr-only"> {{ $area['name'] }}</span></x-button>
                            </form>
                            <div class="mt-8 flex items-center gap-3">
                                @if ($area['active'])
                                    <x-status-label tone="success" icon="check-circle">Aktif</x-status-label>
                                @else
                                    <x-status-label tone="neutral" icon="x-circle">Nonaktif</x-status-label>
                                @endif
                            </div>
                        </div>

                        <div class="mt-2">
                            @if ($area['active'] && $area['block'])
                                <p id="alasan-area-{{ $area['id'] }}" class="max-w-prose text-sm text-ink-2">{{ $area['block'] }}</p>
                                <x-button variant="secondary" disabled aria-describedby="alasan-area-{{ $area['id'] }}" class="mt-2">Nonaktifkan<span class="sr-only"> area {{ $area['name'] }}</span></x-button>
                            @else
                                <form method="POST" action="{{ route('pemilik.area.aktif', $area['id']) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $area['active'] ? '0' : '1' }}">
                                    <x-button type="submit" variant="secondary" loadingText="Menyimpan...">{{ $area['active'] ? 'Nonaktifkan' : 'Aktifkan' }}<span class="sr-only"> area {{ $area['name'] }}</span></x-button>
                                </form>
                            @endif
                        </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <form method="POST" action="{{ route('pemilik.area.store') }}" novalidate class="mt-4 flex flex-wrap items-start gap-2">
                @csrf
                <input type="hidden" name="_form" value="area-baru">
                <div class="min-w-[10rem] max-w-xs flex-1">
                    <x-input name="name" id="area-baru-nama" label="Area baru" :value="$newAreaTarget ? old('name') : null" :restore="false"
                        :error="$newAreaTarget ? $errors->first('name') : null" maxlength="20" autocomplete="off" placeholder="Mis. A3" />
                </div>
                <x-button type="submit" variant="secondary" loadingText="Menyimpan..." class="mt-8">Tambah area</x-button>
            </form>
        </section>
    </div>
</x-layouts.staff>
