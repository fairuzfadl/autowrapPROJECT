{{--
  Rupiah amount: Rp350.000 (dot thousands separator, no decimals). Tabular figures.
  Props:
    amount  int|float|numeric-string|null   null renders an en dash
--}}
@props(['amount' => null])

@php
    $formatted = '–';
    if ($amount !== null && $amount !== '' && is_numeric($amount)) {
        $rounded = (int) round((float) $amount);
        $formatted = ($rounded < 0 ? '-' : '').'Rp'.number_format(abs($rounded), 0, ',', '.');
    }
@endphp
<span {{ $attributes->merge(['class' => 'tnum whitespace-nowrap']) }}>{{ $formatted }}</span>