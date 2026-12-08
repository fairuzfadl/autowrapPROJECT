{{--
  Satu baris takaran bahan di formulir layanan (S17). Dipakai untuk baris yang ada dan untuk <template> baris baru
  (indeks "__INDEX__", nomor "__NUMBER__" diganti resources/js/service-form.js). Nama kolom berkurung, jadi nilai dan galatnya
  dikirim eksplisit (restore=false): old() dan tas galat tidak mengenali "materials[2][qty]" tetapi "materials.2.qty".
  Variabel: $i (indeks kirim), $number (nomor tampil), $materialId, $qty, $materialOptions (id => "Nama (satuan)").
--}}
@php
    $bag = $errors ?? new \Illuminate\Support\ViewErrorBag;
@endphp

<div data-material-row role="group" aria-label="Takaran bahan {{ $number }}"
    class="grid gap-3 rounded-control border border-line bg-surface-sunken p-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-start">
    <x-select :name="'materials['.$i.'][material_id]'" :id="'takaran-'.$i.'-bahan'" label="Bahan" :options="$materialOptions"
        :selected="$materialId" placeholder="Pilih bahan" :error="$bag->first('materials.'.$i.'.material_id') ?: null" :restore="false" />
    <x-input :name="'materials['.$i.'][qty]'" :id="'takaran-'.$i.'-qty'" label="Takaran per pesanan" :value="$qty"
        inputmode="decimal" autocomplete="off" :error="$bag->first('materials.'.$i.'.qty') ?: null" :restore="false" />
    <div data-js-only class="sm:mt-8">
        <x-button variant="ghost" x-on:click="remove($event)">Hapus<span class="sr-only"> takaran bahan {{ $number }}</span></x-button>
    </div>
</div>
