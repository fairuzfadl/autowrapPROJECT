{{--
  Linimasa vertikal tahap pengerjaan untuk pelanggan (S4). Tahap berjalan ditebalkan dan bertuliskan keterangan
  ("Sedang berlangsung"); tahap lewat menampilkan jamnya. Status tidak pernah warna saja: ikon + teks.
  Props:
    steps  list<array{key, label, state: done|current|upcoming, time: ?string, note: ?string}>  dari StatusTimeline
--}}
@props(['steps'])

<ol {{ $attributes->merge(['class' => 'm-0 list-none p-0']) }} aria-label="Tahap pengerjaan">
    @foreach ($steps as $step)
        @php($state = $step['state'])
        <li @class(['relative pl-10', 'pb-6' => ! $loop->last]) @if ($state === 'current') aria-current="step" @endif>
            @unless ($loop->last)
                <span aria-hidden="true" @class([
                    'absolute bottom-0 left-3 top-7 w-0.5 -translate-x-1/2',
                    'bg-action' => $state === 'done',
                    'bg-line' => $state !== 'done',
                ])></span>
            @endunless

            <span aria-hidden="true" @class([
                'absolute left-0 top-0.5 inline-flex size-6 items-center justify-center rounded-pill border-2',
                'border-action bg-action text-action-on' => $state === 'done',
                'border-action bg-surface-raised' => $state === 'current',
                'border-control bg-surface-raised' => $state === 'upcoming',
            ])>
                @if ($state === 'done')
                    <x-icon name="check" class="size-4 shrink-0" />
                @elseif ($state === 'current')
                    <span class="size-2.5 rounded-pill bg-action"></span>
                @endif
            </span>

            <p @class([
                'text-lg leading-7',
                'font-bold text-ink' => $state === 'current',
                'font-semibold text-ink' => $state === 'done',
                'text-ink-2' => $state === 'upcoming',
            ])>
                {{ $step['label'] }}
                @if ($state === 'done')<span class="sr-only"> (sudah lewat)</span>@endif
                @if ($state === 'upcoming')<span class="sr-only"> (belum dimulai)</span>@endif
            </p>

            @if ($step['note'])
                <p class="font-semibold text-action">{{ $step['note'] }}</p>
            @endif
            @if ($step['time'])
                <p class="tnum text-sm text-ink-2">Pukul {{ $step['time'] }}</p>
            @endif
        </li>
    @endforeach
</ol>
