{{--
  Booking code in mono on the accent (lakban) background, with a copy button.
  Props:
    code  string  required, e.g. "BK-261207-7K3P"
    copy  bool    default true. false shows the code alone (pages that only identify the booking, such as S12 and S20).
  The accent color is reserved for this and the selected slot (04-UIUX-FLOW 2.4).
  Clipboard needs a secure context (https or localhost); if copying fails the text is selected so the
  user can copy by hand.
--}}
@props(['code', 'copy' => true])

<div {{ $attributes->merge(['class' => 'inline-flex flex-col items-start gap-2']) }}
    x-data="{
        copied: false,
        failed: false,
        timer: null,
        async copy() {
            clearTimeout(this.timer);
            try {
                await navigator.clipboard.writeText(@js($code));
                this.copied = true;
                this.failed = false;
            } catch (e) {
                this.copied = false;
                this.failed = true;
                const range = document.createRange();
                range.selectNodeContents(this.$refs.code);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
            this.timer = setTimeout(() => { this.copied = false; this.failed = false; }, 3000);
        },
    }">
    <p class="rounded-control bg-accent px-3 py-1.5 font-mono text-2xl font-medium tracking-wide text-accent-on" x-ref="code">{{ $code }}</p>
    @if ($copy)
        <button type="button" data-js-only class="touch inline-flex items-center gap-2 rounded-control border border-action bg-surface-raised px-4 py-2 font-semibold text-action transition-colors duration-fast hover:bg-primary-50 hover:text-action-hover" x-on:click="copy()">
            <span x-show="! copied" class="inline-flex items-center gap-2"><x-icon name="copy" />Salin kode</span>
            <span x-show="copied" x-cloak class="inline-flex items-center gap-2"><x-icon name="check" />Tersalin</span>
        </button>
        <p role="status" data-js-only class="text-sm text-ink-2">
            <span x-show="copied" x-cloak>Kode booking tersalin.</span>
            <span x-show="failed" x-cloak>Tidak bisa menyalin otomatis. Kode sudah dipilih, salin secara manual.</span>
        </p>
    @endif
</div>
