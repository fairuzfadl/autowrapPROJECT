{{--
  Tombol aktif atau nonaktif satu layanan (formulir PATCH). Kolom is_active membawa status yang dituju.
  Variabel: $row (ServicePresenter::row).
--}}
<form method="POST" action="{{ route('pemilik.layanan.aktif', $row['id']) }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="is_active" value="{{ $row['active'] ? '0' : '1' }}">
    <x-button type="submit" variant="ghost" loadingText="Menyimpan...">
        {{ $row['active'] ? 'Nonaktifkan' : 'Aktifkan' }}<span class="sr-only"> {{ $row['name'] }}</span>
    </x-button>
</form>
