{{-- Kitchen sink for T-008/T-009. Not routed here; wire /dev/komponen in the local environment only. --}}
<x-layouts.staff title="Komponen" role="kasir" active="antrean" :badge="3">
    <x-slot:user>Contoh Kasir</x-slot:user>

    <div class="mx-auto max-w-3xl space-y-10">
        <header>
            <h1 class="text-3xl font-bold">Komponen 317 Autowrap</h1>
            <p class="mt-1 text-ink-2">Halaman uji untuk token dan komponen Blade. Layout lain: <code class="font-mono">dev.staff</code> (per peran) dan <code class="font-mono">dev.public</code>.</p>
        </header>

        <section aria-labelledby="h-tipe" class="space-y-3">
            <h2 id="h-tipe" class="text-xl font-bold">Huruf dan token</h2>
            <p class="text-base">Isi 16 px, Plus Jakarta Sans. Harga <x-money :amount="350000" />, <x-money :amount="1250000.4" />, <x-money :amount="0" />, <x-money :amount="-15000" />, <x-money :amount="null" />.</p>
            <p class="font-mono text-base font-medium">Mono: D 1234 ABC BK-261207-7K3P 0O 1lI</p>
            <p class="text-table">Teks tabel 14 px, angka rata: <span class="tnum">1.111 / 8.888</span></p>
            <div class="flex flex-wrap gap-2 text-sm">
                <span class="touch inline-flex items-center rounded-control border border-line bg-surface-raised px-3">touch 44</span>
                <span class="touch-lg inline-flex items-center rounded-control border border-line bg-surface-raised px-3">touch-lg 56</span>
                <span class="inline-flex items-center rounded-control border border-line bg-surface-raised px-3 py-2">radius kontrol 6</span>
                <span class="inline-flex items-center rounded-card border border-line bg-surface-raised px-3 py-2">radius kartu 8</span>
            </div>
        </section>

        <section aria-labelledby="h-tombol" class="space-y-3">
            <h2 id="h-tombol" class="text-xl font-bold">Tombol</h2>
            <div class="flex flex-wrap gap-3">
                <x-button>Booking sekarang</x-button>
                <x-button variant="secondary">Lihat status</x-button>
                <x-button variant="danger-outline">Batalkan pesanan</x-button>
                <x-button variant="ghost">Lewati</x-button>
                <x-button href="/">Tautan sebagai tombol</x-button>
                <x-button :disabled="true">Pesan</x-button>
                <x-button :loading="true" loading-text="Menyimpan...">Pesan</x-button>
            </div>
            <p class="text-sm text-ink-2">Tombol Pesan nonaktif: centang persetujuan terlebih dahulu.</p>
            <form class="max-w-sm" onsubmit="event.preventDefault()">
                <x-button type="submit" loading-text="Menyimpan...">Simpan (submit sekali)</x-button>
            </form>
            <div class="max-w-sm space-y-2">
                <x-button size="lg">Tandai QC (56 px)</x-button>
                <x-button size="lg" variant="secondary">Foto sesudah</x-button>
            </div>
        </section>

        <section aria-labelledby="h-form" class="space-y-4">
            <h2 id="h-form" class="text-xl font-bold">Formulir</h2>
            <form class="max-w-md space-y-4" novalidate onsubmit="event.preventDefault()">
                <x-input name="nama" label="Nama" autocomplete="name" />
                <x-input name="wa" label="Nomor WhatsApp" type="tel" inputmode="tel" autocomplete="tel" help="Diawali 08 atau 62, contoh 081234567890." />
                <x-input name="plat" label="Plat nomor" autocapitalize="characters" placeholder="D 1234 ABC" error="Isi plat nomor, contoh D 1234 ABC." />
                <x-input name="catatan" label="Catatan" :optional="true" value="Nilai bawaan" />
                <x-input name="sandi" label="Kata sandi" type="password" autocomplete="current-password" />
                <x-input name="plat_lg" label="Plat (teknisi, 56 px)" size="lg" />
                <x-select name="ukuran" label="Ukuran mobil" placeholder="Pilih ukuran" :options="['kecil' => 'Kecil', 'sedang' => 'Sedang', 'besar' => 'Besar (SUV)']" selected="sedang" />
                <x-select name="layanan" label="Layanan" placeholder="Pilih layanan" error="Pilih layanan terlebih dahulu.">
                    <option value="coating">Coating</option>
                </x-select>
                <fieldset>
                    <legend class="sr-only">Persetujuan</legend>
                    <x-checkbox name="setuju" :required="true">Saya setuju 317 Autowrap memakai nama, nomor WhatsApp, dan plat nomor saya untuk melayani pesanan ini.</x-checkbox>
                    <x-checkbox name="pengingat" label="Kirimi saya pengingat perawatan lewat WhatsApp." :optional="true" />
                    <x-checkbox name="setuju2" label="Contoh galat" error="Centang untuk melanjutkan." />
                </fieldset>
            </form>
        </section>

        <section aria-labelledby="h-status" class="space-y-3">
            <h2 id="h-status" class="text-xl font-bold">Tahap dan penanda</h2>
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'batal'] as $stage)
                    <x-stage-badge :stage="$stage" />
                @endforeach
                <x-late-badge />
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-plate number="D 1234 ABC" size="sm" />
                <x-plate number="D 1234 ABC" />
                <x-plate number="B 9 XYZ" size="lg" />
            </div>
            <x-booking-code code="BK-261207-7K3P" />
        </section>

        <section aria-labelledby="h-alert" class="space-y-3">
            <h2 id="h-alert" class="text-xl font-bold">Pesan</h2>
            <x-alert variant="info" title="Perubahan hanya berlaku untuk pesanan baru.">Pesanan yang sudah ada tidak berubah.</x-alert>
            <x-alert variant="success" title="Pesanan tersimpan" />
            <x-alert variant="warning" title="Koneksi terputus.">Data mungkin tidak terbaru.</x-alert>
            <x-alert variant="danger" title="Pesanan belum terkirim.">Periksa koneksi, lalu tekan Pesan lagi.</x-alert>
        </section>

        <section aria-labelledby="h-kartu" class="space-y-3">
            <h2 id="h-kartu" class="text-xl font-bold">Kartu, kosong, kerangka</h2>
            <x-card>
                <div class="flex items-center justify-between gap-3">
                    <x-plate number="D 1234 ABC" size="lg" />
                    <x-stage-badge stage="dikerjakan" />
                </div>
                <p class="mt-2 text-base">Coating, Sedang. 10.00-12.00. <x-money :amount="350000" /></p>
            </x-card>
            <x-empty-state icon="clipboard" title="Belum ada pesanan hari ini." text="Pesanan online dan walk-in akan muncul di sini.">
                <x-button variant="secondary">Walk-in</x-button>
            </x-empty-state>
            <x-skeleton :rows="3" row-class="h-14" />
        </section>

        <section aria-labelledby="h-dialog" class="space-y-3">
            <h2 id="h-dialog" class="text-xl font-bold">Dialog dan bottom sheet</h2>
            <div class="flex flex-wrap gap-3">
                <x-button variant="danger-outline" x-on:click="$dispatch('open-dialog', 'batal-pesanan')">Batalkan pesanan</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('open-dialog', 'walk-in')">+ Walk-in</x-button>
            </div>

            <x-dialog name="batal-pesanan" title="Batalkan D 1234 ABC?">
                <p class="mb-3 text-base">Stok bahan untuk pesanan ini akan dikembalikan. Tulis alasan agar tercatat di riwayat.</p>
                <x-input name="alasan" label="Alasan" />
                <x-slot:actions>
                    <x-button variant="secondary" x-on:click="close()">Kembali</x-button>
                    <x-button variant="danger-outline" x-on:click="close()">Batalkan pesanan</x-button>
                </x-slot:actions>
            </x-dialog>

            <x-bottom-sheet name="walk-in" title="Walk-in">
                <div class="space-y-4">
                    <x-input name="plat_walkin" label="Plat nomor" autocapitalize="characters" />
                    <x-input name="wa_walkin" label="Nomor WhatsApp" type="tel" inputmode="tel" />
                </div>
                <x-slot:actions>
                    <x-button variant="secondary" x-on:click="close()">Tutup</x-button>
                    <x-button type="button" x-on:click="close()">Simpan</x-button>
                </x-slot:actions>
            </x-bottom-sheet>
        </section>
    </div>
</x-layouts.staff>
