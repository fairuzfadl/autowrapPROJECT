{{--
  Modal dialog on the native <dialog> element (focus containment, inert background, Esc closes).
  Alpine opens and closes it; focus returns to whatever opened it.
  Props:
    name   string  required; unique id, also the event payload
    title  string  required; heading and accessible name
    titleBind  string|null  Alpine expression that replaces the title text at runtime (e.g. "'Batalkan ' + ctx.plate").
                            The static title stays as the server-rendered fallback.
    sheet  bool    internal, used by <x-bottom-sheet>: bottom sheet on phones, side panel from 1024px
  Slots:
    default  body
    actions  footer buttons. Use x-on:click="close()" on a cancel button to close from inside.
  Open from anywhere (both layouts put x-data on <body>, so x-on works on any element; the trigger gets
  focus back on close):
    <x-button x-on:click="$dispatch('open-dialog', 'batal-pesanan')">Batalkan</x-button>
  Close from outside: $dispatch('close-dialog', 'batal-pesanan').
  Use only for mandatory reasons and destructive confirmation (04-UIUX-FLOW 2.6).
--}}
@props(['name', 'title', 'sheet' => false, 'titleBind' => null])

@php
    $titleId = 'dialog-'.$name.'-title';
    $shape = $sheet
        ? 'sheet rounded-t-card lg:rounded-none animate-sheet-up lg:animate-sheet-left'
        : 'm-auto max-h-[90dvh] w-[min(92vw,32rem)] rounded-card';
@endphp

<div
    x-data="{
        trigger: null,
        show(event) {
            this.trigger = event.target instanceof HTMLElement ? event.target : document.activeElement;
            if (! this.$refs.dialog.open) this.$refs.dialog.showModal();
        },
        close() {
            if (this.$refs.dialog.open) this.$refs.dialog.close();
        },
    }"
    x-on:open-dialog.window="if ($event.detail === @js($name)) show($event)"
    x-on:close-dialog.window="if ($event.detail === @js($name)) close()"
>
    <dialog
        x-ref="dialog"
        aria-labelledby="{{ $titleId }}"
        x-on:close="trigger && trigger.isConnected && trigger.focus()"
        x-on:click="if ($event.target === $el) close()"
        {{ $attributes->merge(['class' => 'overflow-y-auto border border-line bg-surface-raised p-0 text-ink shadow-float '.$shape]) }}
    >
        <div class="flex items-start justify-between gap-4 border-b border-line px-4 py-3 sm:px-5">
            <h2 id="{{ $titleId }}" class="text-lg font-bold" @if ($titleBind) x-text="{{ $titleBind }}" @endif>{{ $title }}</h2>
            <button type="button" class="touch -mr-2 inline-flex items-center justify-center rounded-control text-ink-2 transition-colors duration-fast hover:bg-surface-sunken hover:text-ink" x-on:click="close()" aria-label="Tutup">
                <x-icon name="x" />
            </button>
        </div>
        <div class="px-4 py-4 sm:px-5">
            {{ $slot }}
        </div>
        @isset($actions)
            <div class="flex flex-col-reverse gap-2 border-t border-line px-4 py-3 sm:flex-row sm:justify-end sm:px-5">
                {{ $actions }}
            </div>
        @endisset
    </dialog>
</div>
