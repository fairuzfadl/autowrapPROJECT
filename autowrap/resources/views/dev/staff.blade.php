{{--
  Staff layout sample per role. Render with view('dev.staff', ['role' => 'kasir|teknisi|pemilik']).
  Not routed here; the orchestrator may wire /dev/komponen/staff/{role} in the local environment only.
--}}
@php
    $role = in_array($role ?? 'kasir', ['kasir', 'teknisi', 'pemilik'], true) ? ($role ?? 'kasir') : 'kasir';
    $active = ['kasir' => 'antrean', 'teknisi' => 'tugas', 'pemilik' => 'laporan'][$role];
    $names = ['kasir' => 'Contoh Kasir', 'teknisi' => 'Dedi', 'pemilik' => 'Contoh Pemilik'];
@endphp
<x-layouts.staff :title="'Contoh '.$role" :role="$role" :active="$active" :badge="$role === 'teknisi' ? null : 3">
    <x-slot:user>{{ $names[$role] }}</x-slot:user>

    <h1 class="text-2xl font-bold">Contoh tampilan {{ $role }}</h1>
    <p class="mt-1 text-ink-2">Ubah lebar jendela di bawah dan di atas 1024 px untuk melihat sidebar dan bar bawah.</p>

    @if ($role === 'teknisi')
        <div class="mt-6 max-w-md space-y-3">
            <x-card as="article">
                <div class="flex items-center justify-between gap-3">
                    <x-plate number="D 1234 ABC" size="lg" />
                    <span class="font-mono text-lg font-medium">A2</span>
                </div>
                <p class="mt-2">Coating, Sedang</p>
                <p class="tnum text-ink-2">10.00-12.00</p>
                <x-stage-badge stage="dikerjakan" class="mt-2" />
                <div class="mt-4 space-y-2">
                    <x-button size="lg" variant="secondary">Foto sesudah</x-button>
                    <x-button size="lg">Tandai QC</x-button>
                </div>
            </x-card>
        </div>
    @else
        <div class="mt-6 overflow-x-auto" tabindex="0" role="region" aria-label="Contoh tabel antrean">
            <table class="w-full min-w-[32rem] text-left text-table">
                <caption class="sr-only">Contoh antrean</caption>
                <thead>
                    <tr class="border-b border-line">
                        <th scope="col" class="py-2 pr-3 font-semibold">Jam</th>
                        <th scope="col" class="py-2 pr-3 font-semibold">Plat dan layanan</th>
                        <th scope="col" class="py-2 pr-3 font-semibold">Area</th>
                        <th scope="col" class="py-2 font-semibold">Tahap</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b border-line border-l-4 border-l-stage-terlambat">
                        <td class="tnum py-3 pl-2 pr-3 font-mono">10.00</td>
                        <td class="py-3 pr-3"><x-plate number="D 1234 ABC" /> <span class="block text-ink-2">Coating</span></td>
                        <td class="py-3 pr-3 font-mono">A2</td>
                        <td class="py-3"><div class="flex flex-wrap gap-1"><x-late-badge /><x-stage-badge stage="dikerjakan" /></div></td>
                    </tr>
                    <tr class="border-b border-line border-l-4 border-l-transparent">
                        <td class="tnum py-3 pl-2 pr-3 font-mono">11.30</td>
                        <td class="py-3 pr-3"><x-plate number="B 5678 XYZ" /> <span class="block text-ink-2">Cuci premium</span></td>
                        <td class="py-3 pr-3 font-mono">A1</td>
                        <td class="py-3"><x-stage-badge stage="menunggu" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.staff>
