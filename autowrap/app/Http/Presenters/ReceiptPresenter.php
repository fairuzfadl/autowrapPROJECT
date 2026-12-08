<?php

namespace App\Http\Presenters;

use App\Enums\InvoiceStatus;
use App\Enums\Stage;
use App\Models\Payment;
use App\Support\Rupiah;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Isi nota untuk layar, dibentuk dari InvoiceService::receiptData(): sumber angkanya sama dengan nota PDF,
 * sehingga S12 (Kasir) dan S20 (publik) tidak pernah berbeda dari berkas yang diunduh.
 *
 * Pilihan privasi S20 (tautan nota dibagikan lewat WhatsApp dan siapa pun yang memegangnya dapat membukanya):
 * halaman publik hanya memuat yang tertulis di nota PDF, yaitu nama pelanggan, plat, rincian, dan pembayaran.
 * Tanpa nomor WhatsApp pelanggan, tanpa nama staf pencatat, tanpa id internal, tanpa token pelacakan.
 * forPublic() tidak pernah membentuk kolom staf, jadi tidak ada yang perlu "disembunyikan" di tampilan.
 */
final class ReceiptPresenter
{
    /**
     * @param  array<string, mixed>  $receipt  hasil InvoiceService::receiptData()
     * @return array<string, mixed>
     */
    public static function forPublic(array $receipt): array
    {
        return self::build($receipt, staff: false);
    }

    /**
     * Sama dengan forPublic ditambah siapa yang mencatat tiap pembayaran, untuk layar Kasir.
     *
     * @param  array<string, mixed>  $receipt
     * @return array<string, mixed>
     */
    public static function forStaff(array $receipt): array
    {
        return self::build($receipt, staff: true);
    }

    /**
     * @param  array<string, mixed>  $receipt
     * @return array<string, mixed>
     */
    private static function build(array $receipt, bool $staff): array
    {
        $invoice = $receipt['invoice'];
        $booking = $receipt['booking'];
        $vehicle = $receipt['vehicle'];
        $service = $receipt['service'];
        $warranty = $receipt['warranty'];
        $balance = $receipt['balance'];
        $business = $receipt['business'];

        $issuedAt = LocalTime::at($invoice->issued_at);
        $startAt = LocalTime::at($booking->start_at);

        $paidLabel = 'Sudah dibayar';
        if ($balance->downPayment > 0) {
            $paidLabel .= ' (termasuk DP '.Rupiah::format($balance->downPayment).')';
        }

        $whatsapp = (string) $business['whatsapp'];

        return [
            'number' => $invoice->invoice_number,
            'issued_long' => self::id($issuedAt)->isoFormat('D MMMM YYYY'),
            'issued_label' => LocalTime::dayLong($issuedAt).' · '.LocalTime::clock($issuedAt),
            'code' => $booking->booking_code,
            'customer' => $receipt['customer']->name,
            'plate' => $vehicle->plate_number,
            'car_model' => filled($vehicle->car_model) ? $vehicle->car_model : null,
            'schedule' => LocalTime::dayLong($startAt).', pukul '.LocalTime::clock($startAt),
            'service' => $service->name,
            'size' => $booking->car_size->label(),
            'total' => $balance->total,
            'paid' => $balance->paid,
            'paid_label' => $paidLabel,
            'down_payment' => $balance->downPayment,
            'remaining' => $balance->remaining,
            'status' => $balance->status,
            'is_paid' => $balance->status === InvoiceStatus::Lunas,
            'payments' => $receipt['payments']
                ->map(fn (Payment $payment): array => self::payment($payment, $staff))
                ->values()
                ->all(),
            'cancelled' => $booking->stage === Stage::Batal,
            'warranty' => $warranty === null ? null : [
                'start' => self::id(LocalTime::at($warranty->start_date))->isoFormat('D MMM YYYY'),
                'end' => self::id(LocalTime::at($warranty->end_date))->isoFormat('D MMM YYYY'),
            ],
            'warranty_days' => (int) $service->warranty_days,
            'business' => [
                'name' => $business['name'],
                'address' => $business['address'],
                'whatsapp' => $whatsapp,
                'whatsapp_text' => $whatsapp !== '' && ctype_digit($whatsapp) ? '+'.$whatsapp : $whatsapp,
            ],
        ];
    }

    /**
     * @return array{when: string, method: string, amount: int, by?: string|null}
     */
    private static function payment(Payment $payment, bool $staff): array
    {
        $paidAt = LocalTime::at($payment->paid_at);

        $row = [
            'when' => self::id($paidAt)->isoFormat('D MMM YYYY').', '.LocalTime::clock($paidAt),
            'method' => $payment->method->label(),
            'amount' => Rupiah::fromDecimal($payment->amount),
        ];

        if ($staff) {
            $row['by'] = $payment->recorder?->name;
        }

        return $row;
    }

    private static function id(CarbonInterface $time): CarbonImmutable
    {
        return CarbonImmutable::instance($time)->locale('id');
    }
}
