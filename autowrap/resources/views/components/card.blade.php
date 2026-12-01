{{--
  Raised container for objects that really are cards (kartu kerja teknisi, kartu layanan beranda).
  Queue lists use tables, not stacked cards. No shadow by design.
  Props:
    as      string   element name, default div (use article, section, li ...)
    padded  bool     default true (p-4, p-5 from sm)
--}}
@props(['as' => 'div', 'padded' => true])

<{{ $as }} {{ $attributes->class(['rounded-card border border-line bg-surface-raised', 'p-4 sm:p-5' => $padded]) }}>
    {{ $slot }}
</{{ $as }}>
