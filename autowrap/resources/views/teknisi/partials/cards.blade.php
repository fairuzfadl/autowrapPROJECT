{{--
  Isi daftar S7 Tugas saya: satu kartu kerja per mobil, QC/Selesai/Diambil di bawah. Bagian inilah yang diganti polling
  30 detik (TechnicianTaskController::data). Tombol utama 56 px; teknisi tidak punya tombol Selesai, Diambil, atau mundur (FR-07.1).
  Variabel: $tasks (list), $flashTask (id kartu yang baru berubah, atau null).
--}}
<p class="mt-1 text-base text-ink-2">Anda memiliki <span class="tnum font-semibold text-ink">{{ count($tasks) }} tugas hari ini</span>.</p>

@if (count($tasks) === 0)
    <x-empty-state class="mt-4" icon="clipboard" title="Belum ada tugas." text="Kasir akan menugaskan mobil kepada Anda." />
@else
    <ul class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($tasks as $task)
            @php
                $isFlash = $flashTask !== null && (int) $flashTask === $task['id'];
                $photoTypes = [
                    'sebelum' => ['Foto sebelum', $task['before_count']],
                    'sesudah' => ['Foto sesudah', $task['after_count']],
                ];
            @endphp
            <li>
                <x-card as="article" id="tugas-{{ $task['id'] }}" data-task data-stage="{{ $task['stage'] }}" class="flex h-full flex-col {{ $isFlash ? 'animate-stage-flash' : '' }}">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="min-w-0"><x-plate :number="$task['plate']" size="lg" /></h2>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <x-stage-badge :stage="$task['stage']" />
                            @if ($task['late'])
                                <x-late-badge />
                            @endif
                        </div>
                    </div>

                    <p class="mt-3 text-lg font-semibold text-ink">{{ $task['service'] }} <span class="font-normal text-ink-2">· {{ $task['size'] }}</span></p>
                    <p class="tnum mt-1 text-base text-ink-2">Area <span class="font-mono font-medium text-ink">{{ $task['area'] }}</span> · {{ $task['range'] }}</p>

                    <div class="mt-4 grid grid-cols-2 gap-3">
                        @foreach ($photoTypes as $type => [$label, $count])
                            <form method="POST" action="{{ route('bookings.photos.store', $task['id']) }}" enctype="multipart/form-data" data-photo-form data-photo-label="{{ $label }}">
                                @csrf
                                <input type="hidden" name="type" value="{{ $type }}">
                                <label @class([
                                    'touch-lg flex w-full cursor-pointer items-center justify-center gap-1.5 whitespace-nowrap rounded-control border px-1.5 text-sm font-semibold transition-colors duration-fast focus-within:outline focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-focus',
                                    'border-success bg-success-bg text-success' => $count > 0,
                                    'border-action bg-surface-raised text-action hover:bg-primary-50' => $count === 0,
                                ])>
                                    <x-icon :name="$count > 0 ? 'check' : 'camera'" class="size-5 shrink-0" />
                                    <span data-photo-text>{{ $label }}@if ($count > 0) ({{ $count }})@endif</span>
                                    <input type="file" name="photo" accept="image/*" capture="environment" class="sr-only" data-photo-input>
                                </label>
                                <button type="submit" data-nojs-only class="touch mt-2 inline-flex w-full items-center justify-center rounded-control border border-action bg-surface-raised px-4 font-semibold text-action">Unggah {{ $type }}</button>
                                <div data-photo-progress class="mt-2 hidden">
                                    <div class="h-2 overflow-hidden rounded-pill bg-surface-sunken" role="progressbar" aria-label="Kemajuan unggah {{ strtolower($label) }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                                        <div class="h-2 rounded-pill bg-action" data-photo-bar style="width: 0%"></div>
                                    </div>
                                    <p class="mt-1 text-sm text-ink-2" data-photo-status role="status"></p>
                                </div>
                                <div data-photo-error class="mt-2 hidden">
                                    <p class="flex items-start gap-1.5 text-sm font-semibold text-danger" role="alert">
                                        <x-icon name="alert-triangle" class="mt-0.5 size-4 shrink-0" />
                                        <span id="foto-{{ $task['id'] }}-{{ $type }}-galat" data-photo-error-text></span>
                                    </p>
                                    <button type="button" data-photo-retry aria-describedby="foto-{{ $task['id'] }}-{{ $type }}-galat" class="touch mt-1 inline-flex items-center gap-2 rounded-control border border-action bg-surface-raised px-3 text-sm font-semibold text-action hover:bg-primary-50">
                                        <x-icon name="refresh" class="size-4 shrink-0" />
                                        Coba lagi
                                    </button>
                                </div>
                            </form>
                        @endforeach
                    </div>

                    <div class="mt-auto pt-4">
                        @if ($task['advance_label'])
                            <form method="POST" action="{{ route('bookings.stage', $task['id']) }}"
                                @if ($task['warn_after_photo']) data-warn-after-photo="{{ $task['after_photo_question'] }}" data-warn-confirm-label="{{ \Illuminate\Support\Str::lcfirst($task['advance_label']) }}" @endif>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="action" value="advance">
                                <input type="hidden" name="expected_from" value="{{ $task['stage'] }}">
                                <x-button type="submit" size="lg" loadingText="Memproses..." data-focus-key="adv-{{ $task['id'] }}">{{ $task['advance_label'] }}</x-button>
                            </form>
                        @else
                            <p class="rounded-control bg-surface-sunken px-3 py-3 text-base font-semibold text-ink-2">
                                @switch($task['stage'])
                                    @case('qc')
                                        Menunggu pemeriksaan kasir.
                                        @break
                                    @case('selesai')
                                        Selesai. Mobil siap diambil pelanggan.
                                        @break
                                    @default
                                        Mobil sudah diambil pelanggan.
                                @endswitch
                            </p>
                        @endif
                    </div>
                </x-card>
            </li>
        @endforeach
    </ul>
@endif
