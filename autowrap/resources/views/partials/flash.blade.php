{{--
  Pesan hasil aksi (flash session) dan galat isian yang tidak punya tempat sendiri.
  Kunci: ok (sukses), error (aturan bisnis menolak), confirm_after_photo (peringatan foto sesudah, UC-13).
  Variabel opsional:
    $showErrors  bool  tampilkan ringkasan galat validasi (default true); matikan bila dialog yang dibuka kembali
                       sudah menampilkan galat di isiannya sendiri.
--}}
@php
    $showErrors = $showErrors ?? true;
    $confirm = session('confirm_after_photo');
@endphp

@if (session('ok') || session('error') || ($showErrors && $errors->any()) || $confirm)
    <div class="space-y-3" data-flash>
        @if (session('ok'))
            <x-alert variant="success">{{ session('ok') }}</x-alert>
        @endif

        @if (session('error'))
            <x-alert variant="danger">{{ session('error') }}</x-alert>
        @endif

        @if ($showErrors && $errors->any())
            <x-alert variant="danger" title="Perubahan belum tersimpan">
                <ul class="list-inside list-disc">
                    @foreach (array_unique($errors->all()) as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </x-alert>
        @endif

        @if ($confirm)
            <x-alert variant="warning" :title="$confirm['question']">
                <p>{{ $confirm['plate'] }}</p>
                <form method="POST" action="{{ $confirm['url'] }}" class="mt-3 flex flex-wrap gap-2">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="action" value="advance">
                    <input type="hidden" name="expected_from" value="{{ $confirm['expected_from'] }}">
                    <input type="hidden" name="confirm_no_after_photo" value="1">
                    <input type="hidden" name="from" value="{{ $confirm['from'] }}">
                    <x-button type="submit" loadingText="Memproses...">Tetap {{ \Illuminate\Support\Str::lcfirst($confirm['label']) }}</x-button>
                </form>
            </x-alert>
        @endif
    </div>
@endif
