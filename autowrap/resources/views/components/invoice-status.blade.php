{{--
  Payment status of an invoice: Lunas, Dibayar sebagian, Belum dibayar (S12, S13, S20). Wraps <x-status-label>.
  Props:
    status  App\Enums\InvoiceStatus   from InvoiceBalance::$status
--}}
@props(['status'])

@php
    $map = [
        'lunas' => ['success', 'check-circle'],
        'sebagian' => ['warning', 'clock'],
        'belum_bayar' => ['neutral', 'info'],
    ];
    [$tone, $icon] = $map[$status->value] ?? $map['belum_bayar'];
@endphp

<x-status-label :tone="$tone" :icon="$icon" {{ $attributes }}>{{ $status->label() }}</x-status-label>
