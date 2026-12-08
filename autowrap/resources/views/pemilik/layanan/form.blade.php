{{--
  S17 Layanan baru dan Ubah layanan (FR-11, UC-14): satu formulir untuk nama, durasi, harga per ukuran mobil, garansi,
  pengingat perawatan, takaran bahan, dan status. Perubahan hanya berlaku untuk pesanan baru; harga dan jadwal pesanan yang ada
  sudah tersalin ke pesanannya. Takaran dipakai InventoryService untuk mengurangi stok saat pesanan Selesai.
  Tanpa JS: baris takaran yang ada ditambah satu baris kosong (baris kosong diabaikan server); dengan JS baris ditambah dan dibuang
  di tempat (resources/js/service-form.js). Kolom berkurung (prices[kecil], materials[0][qty]) membawa nilai dan galatnya sendiri.
  Variabel: $service (ServicePresenter::row, null saat baru), $values (ServicePresenter::form), $durations, $sizes, $materialOptions, $userName.
--}}
@php
    $isEdit = $service !== null;
    $title = $isEdit ? 'Ubah '.$service['name'] : 'Layanan baru';

    // Baris takaran: isian yang ditolak (old) menang atas data tersimpan; satu baris kosong di akhir untuk formulir tanpa JS.
    $submitted = old('materials');
    $lines = is_array($submitted) ? $submitted : $values['materials'];
    $lines = array_map(fn ($line): array => [
        'material_id' => is_array($line) ? (string) ($line['material_id'] ?? '') : '',
        'qty' => is_array($line) ? (string) ($line['qty'] ?? '') : '',
    ], $lines);
    $last = $lines === [] ? null : end($lines);
    $next = $lines === [] ? 0 : max(array_map('intval', array_keys($lines))) + 1;

    if ($last === null || $last['material_id'] !== '' || $last['qty'] !== '') {
        $lines[$next] = ['material_id' => '', 'qty' => ''];
        $next++;
    }
@endphp

<x-layouts.staff :title="$title" role="pemilik" active="layanan">
    <x-slot:user>{{ $userName }}</x-slot:user>

    <div class="mx-auto max-w-3xl">
        <a href="{{ route('pemilik.layanan') }}" class="touch -ml-2 inline-flex items-center gap-1.5 rounded-control px-2 font-semibold text-action hover:bg-primary-50 hover:text-action-hover">
            <x-icon name="arrow-left" class="size-4 shrink-0" />Layanan dan harga
        </a>

        <h1 class="mt-1 text-2xl font-bold sm:text-3xl">{{ $title }}</h1>

        <div class="mt-4 space-y-3">
            @include('partials.flash')
            <x-alert variant="info">Perubahan harga dan durasi hanya berlaku untuk pesanan baru. Pesanan yang sudah ada tetap memakai harga dan jadwalnya.</x-alert>
        </div>

        <form method="POST" action="{{ $isEdit ? route('pemilik.layanan.update', $service['id']) : route('pemilik.layanan.store') }}" novalidate class="mt-4 space-y-6">
            @csrf
            @if ($isEdit)
                @method('PATCH')
            @endif

            <section aria-labelledby="judul-data" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-data" class="text-lg font-bold">Data layanan</h2>
                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-input name="name" label="Nama layanan" :value="$values['name']" required maxlength="100" autocomplete="off" />
                    </div>
                    <x-select name="duration_minutes" label="Durasi pengerjaan" :options="$durations" :selected="$values['minutes']" required
                        help="Per 30 menit. Menentukan berapa slot yang terpakai di kalender." />
                    <x-input name="warranty_days" label="Lama garansi (hari)" :value="$values['warranty_days']" inputmode="numeric" autocomplete="off"
                        help="0 berarti tanpa garansi. Dihitung mulai pesanan Selesai." />
                    <x-input name="reminder_interval_days" label="Pengingat perawatan (hari)" :value="$values['reminder_interval_days']" optional inputmode="numeric" autocomplete="off"
                        help="Kasir diingatkan sekian hari setelah pesanan Selesai. Kosongkan bila tanpa pengingat." />
                </div>
            </section>

            <section aria-labelledby="judul-harga" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-harga" class="text-lg font-bold">Harga menurut ukuran mobil</h2>
                <p class="mt-0.5 text-sm text-ink-2">Rupiah bulat tanpa titik atau koma, mis. 85000.</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                    @foreach ($sizes as $size)
                        <x-input :name="'prices['.$size['key'].']'" :id="'harga-'.$size['key']" :label="'Harga '.$size['label']"
                            :value="old('prices.'.$size['key'], $values['prices'][$size['key']])" :restore="false" :error="$errors->first('prices.'.$size['key']) ?: null"
                            inputmode="numeric" autocomplete="off" required />
                    @endforeach
                </div>
            </section>

            <section aria-labelledby="judul-takaran" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5"
                x-data="materialRows({ next: {{ $next }} })">
                <h2 id="judul-takaran" class="text-lg font-bold">Takaran bahan per pesanan</h2>
                <p class="mt-0.5 text-sm text-ink-2">Stok bahan berkurang sebesar takaran ini saat pesanan Selesai. Kosongkan bila layanan tidak memakai bahan.</p>

                @if ($materialOptions === [])
                    <p class="mt-3 text-base text-ink-2">
                        Belum ada bahan.
                        <a href="{{ route('pemilik.stok') }}" class="font-semibold text-action underline underline-offset-2 hover:text-action-hover">Tambahkan bahan di Stok bahan</a>
                        lebih dulu, lalu atur takarannya di sini.
                    </p>
                @else
                    <p data-nojs-only class="mt-2 text-sm text-ink-2">Untuk membuang takaran, kosongkan bahan dan takarannya lalu simpan.</p>

                    <div x-ref="list" class="mt-3 space-y-3">
                        @foreach ($lines as $index => $line)
                            @include('pemilik.layanan.material-row', ['i' => $index, 'number' => $loop->iteration, 'materialId' => $line['material_id'], 'qty' => $line['qty'], 'materialOptions' => $materialOptions])
                        @endforeach
                    </div>

                    <template x-ref="template">
                        @include('pemilik.layanan.material-row', ['i' => '__INDEX__', 'number' => '__NUMBER__', 'materialId' => '', 'qty' => '', 'materialOptions' => $materialOptions])
                    </template>

                    <div class="mt-3" data-js-only>
                        <x-button variant="secondary" x-ref="add" x-on:click="add()">+ Tambah takaran</x-button>
                    </div>
                @endif
            </section>

            <section aria-labelledby="judul-status" class="rounded-card border border-line bg-surface-raised p-4 sm:p-5">
                <h2 id="judul-status" class="text-lg font-bold">Status</h2>
                <input type="hidden" name="is_active" value="0">
                <x-checkbox name="is_active" label="Layanan aktif" :checked="$values['is_active']"
                    help="Layanan nonaktif tidak tampil di pemesanan baru. Pesanan yang sudah ada tidak berubah." />
            </section>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-button :href="route('pemilik.layanan')" variant="ghost">Batal</x-button>
                <x-button type="submit" loadingText="Menyimpan...">{{ $isEdit ? 'Simpan perubahan' : 'Simpan layanan' }}</x-button>
            </div>
        </form>
    </div>
</x-layouts.staff>
