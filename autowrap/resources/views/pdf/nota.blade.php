{{--
  Nota PDF (T-302, FR-12.1): A5 potret, dirender DomPDF lewat InvoiceService::renderPdf().
  DomPDF hanya paham CSS 2.1, jadi tata letak memakai tabel (tanpa flex/grid) dan satu keluarga huruf
  bawaan yang lengkap (DejaVu Sans). Palet mengikuti DESIGN.md bagian 5; status selalu ditulis dengan kata,
  tidak hanya warna, supaya tetap terbaca bila dicetak hitam putih.

  Data (InvoiceService::receiptData): invoice, booking, customer, vehicle, service, warranty, payments,
  balance (App\Support\InvoiceBalance), business [name, address, whatsapp].
--}}
@php
    $tz = \App\Support\TimeHelper::TIMEZONE;
    $local = fn ($time) => $time === null
        ? null
        : \Carbon\CarbonImmutable::instance($time)->setTimezone($tz)->locale('id');

    $issuedAt = $local($invoice->issued_at);
    $startAt = $local($booking->start_at);

    $whatsapp = $business['whatsapp'];
    $whatsappText = $whatsapp !== '' && ctype_digit($whatsapp) ? '+'.$whatsapp : $whatsapp;

    $statusLabel = mb_strtoupper($balance->status->label());
    $statusClass = match ($balance->status) {
        \App\Enums\InvoiceStatus::Lunas => 'badge-lunas',
        \App\Enums\InvoiceStatus::Sebagian => 'badge-sebagian',
        default => 'badge-belum',
    };

    $isCancelled = $booking->stage === \App\Enums\Stage::Batal;

    $paidLabel = 'Sudah dibayar';
    if ($balance->downPayment > 0) {
        $paidLabel .= ' (termasuk DP '.\App\Support\Rupiah::format($balance->downPayment).')';
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Nota {{ $invoice->invoice_number }}</title>
    <style>
        @page { margin: 10mm 12mm 11mm 12mm; }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 8.5pt;
            line-height: 1.45;
            color: #14191a;
            margin: 0;
        }

        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 0; }

        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .muted { color: #4f5556; }
        .right { text-align: right; }
        .bold { font-weight: bold; }

        .head { border-bottom: 2px solid #295e66; padding-bottom: 8px; }
        .head td { padding-bottom: 8px; }
        .brand { font-size: 15pt; font-weight: bold; color: #295e66; line-height: 1.2; }
        .doc-title { font-size: 8pt; letter-spacing: 2px; color: #4f5556; }
        .doc-number { font-size: 11pt; font-weight: bold; }

        .section-title {
            font-size: 7.5pt;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #4f5556;
            margin: 11px 0 3px 0;
        }

        .info td { padding: 2px 0; }
        .info .label { width: 28%; color: #4f5556; }
        .code { background-color: #e0b975; color: #3f2b00; padding: 1px 5px; font-weight: bold; }

        .lines th {
            text-align: left;
            font-size: 7.5pt;
            color: #4f5556;
            font-weight: bold;
            border-bottom: 1px solid #14191a;
            padding: 3px 4px 3px 0;
        }
        .lines td { padding: 3px 4px 3px 0; border-bottom: 1px solid #e0e8e9; }
        .lines .num { text-align: right; padding-right: 0; white-space: nowrap; width: 28%; }
        .lines .mid { width: 30%; }

        .totals { margin-top: 8px; }
        .totals td { padding: 2px 0; }
        .totals .grand td { border-top: 1px solid #14191a; padding-top: 5px; font-size: 10pt; font-weight: bold; }

        .badge { border: 1px solid #4f5556; padding: 3px 8px; font-size: 8pt; font-weight: bold; letter-spacing: 1px; text-align: center; }
        .badge-lunas { color: #15803d; background-color: #f0fdf4; border-color: #15803d; }
        .badge-sebagian { color: #92400e; background-color: #fef3c7; border-color: #92400e; }
        .badge-belum { color: #4f5556; background-color: #eef5f6; border-color: #4f5556; }

        .note { margin-top: 10px; padding: 5px 8px; border: 1px solid #e0e8e9; background-color: #f4fcfd; }
        .note-warning { border-color: #92400e; background-color: #fef3c7; color: #92400e; }

        .foot { margin-top: 12px; font-size: 7.5pt; color: #4f5556; border-top: 1px solid #e0e8e9; padding-top: 5px; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <div class="brand">{{ $business['name'] }}</div>
                @if ($business['address'] !== '')
                    <div class="muted">{{ $business['address'] }}</div>
                @endif
                @if ($whatsappText !== '')
                    <div class="muted">WhatsApp {{ $whatsappText }}</div>
                @endif
            </td>
            <td class="right" style="width: 40%;">
                <div class="doc-title">NOTA</div>
                <div class="doc-number mono">{{ $invoice->invoice_number }}</div>
                @if ($issuedAt !== null)
                    <div class="muted">Terbit {{ $issuedAt->isoFormat('D MMMM YYYY') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="section-title">Pesanan</div>
    <table class="info">
        <tr>
            <td class="label">Kode booking</td>
            <td><span class="mono code">{{ $booking->booking_code }}</span></td>
        </tr>
        <tr>
            <td class="label">Pelanggan</td>
            <td>{{ $customer->name }}</td>
        </tr>
        <tr>
            <td class="label">Kendaraan</td>
            <td>
                <span class="mono bold">{{ $vehicle->plate_number }}</span>
                @if (filled($vehicle->car_model))
                    <span class="muted">&middot; {{ $vehicle->car_model }}</span>
                @endif
            </td>
        </tr>
        @if ($startAt !== null)
            <tr>
                <td class="label">Jadwal</td>
                <td>{{ $startAt->isoFormat('ddd, D MMM YYYY') }}, pukul {{ $startAt->format('H.i') }}</td>
            </tr>
        @endif
    </table>

    <div class="section-title">Rincian</div>
    <table class="lines">
        <thead>
            <tr>
                <th>Layanan</th>
                <th class="mid">Ukuran mobil</th>
                <th class="num">Harga</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $service->name }}</td>
                <td class="mid">{{ $booking->car_size->label() }}</td>
                <td class="num">{{ \App\Support\Rupiah::format($balance->total) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="muted">Total tagihan</td>
            <td class="right">{{ \App\Support\Rupiah::format($balance->total) }}</td>
        </tr>
        <tr>
            <td class="muted">{{ $paidLabel }}</td>
            <td class="right">{{ \App\Support\Rupiah::format($balance->paid) }}</td>
        </tr>
        <tr class="grand">
            <td>Sisa tagihan</td>
            <td class="right">{{ \App\Support\Rupiah::format($balance->remaining) }}</td>
        </tr>
    </table>

    <table style="margin-top: 8px;">
        <tr>
            <td style="width: 55%;"></td>
            <td class="badge {{ $statusClass }}">{{ $statusLabel }}</td>
        </tr>
    </table>

    <div class="section-title">Riwayat pembayaran</div>
    @if ($payments->isEmpty())
        <div class="muted">Belum ada pembayaran tercatat.</div>
    @else
        <table class="lines">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th class="mid">Metode</th>
                    <th class="num">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payments as $payment)
                    @php($paidAt = $local($payment->paid_at))
                    <tr>
                        <td>{{ $paidAt?->isoFormat('D MMM YYYY') }}, {{ $paidAt?->format('H.i') }}</td>
                        <td class="mid">{{ $payment->method->label() }}</td>
                        <td class="num">{{ \App\Support\Rupiah::format(\App\Support\Rupiah::fromDecimal($payment->amount)) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($isCancelled)
        <div class="note note-warning">Pesanan ini sudah dibatalkan.</div>
    @elseif ($warranty !== null)
        <div class="note">
            Garansi pengerjaan {{ $service->name }} berlaku {{ $local($warranty->start_date)->isoFormat('D MMM YYYY') }}
            sampai {{ $local($warranty->end_date)->isoFormat('D MMM YYYY') }}.
            Bawa nota ini bila ingin mengajukan klaim garansi.
        </div>
    @elseif ($service->warranty_days > 0)
        <div class="note">
            Layanan ini bergaransi {{ $service->warranty_days }} hari, dihitung sejak pekerjaan selesai.
        </div>
    @endif

    <div class="foot">
        Terima kasih telah mempercayakan mobil Anda kepada {{ $business['name'] }}. Simpan nota ini sebagai bukti pembayaran.
    </div>
</body>
</html>
