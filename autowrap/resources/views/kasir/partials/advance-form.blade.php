{{--
  Tombol utama satu baris papan: menulis akibatnya ("Tandai QC"), bukan sekadar "Maju". Formulir PATCH biasa,
  jadi tetap berfungsi tanpa JS. data-warn-after-photo menyalakan dialog konfirmasi di photo-guard.js; tanpa JS,
  server menahan lebih dulu dengan peringatan yang sama.
  Variabel: $row (QueueRowPresenter), $key (t = tabel, l = daftar; menjaga data-focus-key tetap unik).
--}}
<form method="POST" action="{{ $row['ctx']['urls']['stage'] }}" @class(['min-w-0', 'flex-1' => $key === 'l'])
    @if ($row['warn_after_photo']) data-warn-after-photo="{{ $row['ctx']['afterPhotoQuestion'] }}" data-warn-confirm-label="{{ \Illuminate\Support\Str::lcfirst($row['advance_label']) }}" @endif>
    @csrf
    @method('PATCH')
    <input type="hidden" name="action" value="advance">
    <input type="hidden" name="expected_from" value="{{ $row['stage'] }}">
    <x-button type="submit" loadingText="Memproses..." data-focus-key="adv-{{ $row['id'] }}-{{ $key }}" @class(['w-full' => $key === 'l'])>
        {{ $row['advance_label'] }}<span class="sr-only"> {{ $row['plate'] }}</span>
    </x-button>
</form>
