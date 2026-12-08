<?php

namespace App\Http\Presenters;

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Vehicle;
use App\Services\WarrantyService;
use App\Support\InvoiceBalance;
use App\Support\Rupiah;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Baris hasil pencarian dan profil pelanggan untuk S13 (FR-14). View tidak menyentuh model.
 *
 * Kasir dapat membuka detail pesanan (S11) dan nota (S12) dari riwayat; Pemilik melihat riwayat yang sama tanpa
 * tautan itu, karena kedua halaman tersebut khusus Kasir dan akan menjawab 403.
 */
final class CustomerPresenter
{
    /**
     * @return array{id: int, name: string, whatsapp: string, plates: list<string>, bookings_count: int, last_visit: string|null, url: string}
     */
    public static function listRow(Customer $customer): array
    {
        $lastVisit = $customer->getAttribute('last_visit_at');

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'whatsapp' => $customer->whatsapp,
            'plates' => $customer->vehicles->map(fn (Vehicle $vehicle): string => $vehicle->plate_number)->values()->all(),
            'bookings_count' => (int) $customer->getAttribute('bookings_count'),
            // withMax mengembalikan teks "Y-m-d H:i:s" dalam zona aplikasi (Asia/Jakarta).
            'last_visit' => is_string($lastVisit) ? LocalTime::dayLong(CarbonImmutable::parse($lastVisit, TimeHelper::TIMEZONE)) : null,
            'url' => route('pelanggan.show', $customer),
        ];
    }

    /**
     * @param  Customer  $customer  hasil CustomerService::profile (kendaraan, pesanan beserta layanan, nota, garansi, keluhan)
     * @return array<string, mixed>
     */
    public static function profile(Customer $customer, Role $viewer): array
    {
        $canOpen = $viewer === Role::Kasir;
        $anonymized = $customer->deleted_at !== null;
        $balances = self::balances($customer->bookings->pluck('invoice')->filter());
        $warranties = app(WarrantyService::class);

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'whatsapp' => $anonymized ? null : $customer->whatsapp,
            'anonymized' => $anonymized,
            'anonymized_on' => $anonymized ? LocalTime::date($customer->deleted_at) : null,
            'consent_reminder' => (bool) $customer->consent_reminder,
            'vehicles' => $customer->vehicles
                ->map(fn (Vehicle $vehicle): array => ['plate' => $vehicle->plate_number, 'model' => filled($vehicle->car_model) ? $vehicle->car_model : null])
                ->values()
                ->all(),
            'history' => $customer->bookings
                ->map(function (Booking $booking) use ($canOpen, $balances, $warranties): array {
                    $invoice = $booking->invoice;
                    $warranty = $booking->warranty;
                    $plate = $booking->vehicle->plate_number;

                    return [
                        'id' => $booking->id,
                        'when' => LocalTime::dayLong($booking->start_at),
                        'time' => LocalTime::clock($booking->start_at),
                        'code' => $booking->booking_code,
                        'plate' => $plate,
                        'service' => $booking->service->name,
                        'size' => $booking->car_size->label(),
                        'price' => Rupiah::fromDecimal($booking->price),
                        'stage' => $booking->stage->value,
                        'cancelled' => $booking->stage === Stage::Batal,
                        'booking_url' => $canOpen ? route('kasir.pesanan.show', $booking) : null,
                        'invoice' => $invoice === null ? null : [
                            'number' => $invoice->invoice_number,
                            'status' => $balances[$invoice->id]->status,
                            'remaining' => $balances[$invoice->id]->remaining,
                            'url' => $canOpen ? route('kasir.nota.show', $booking) : null,
                        ],
                        'warranty' => $warranty === null ? null : [
                            'expired' => $warranties->isExpired($warranty),
                            'until' => LocalTime::date($warranty->end_date),
                            'claims' => $warranty->claims->count(),
                            'url' => $canOpen ? route('garansi.index', ['q' => $plate]) : null,
                        ],
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * Posisi tagihan tiap nota dalam satu query (bukan satu per baris riwayat). Status diturunkan InvoiceBalance,
     * satu-satunya tempat aturan Belum dibayar, Sebagian, dan Lunas; PaymentService::balance() melakukan hal yang
     * sama untuk satu nota.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return array<int, InvoiceBalance> id nota => posisi tagihan
     */
    private static function balances(Collection $invoices): array
    {
        if ($invoices->isEmpty()) {
            return [];
        }

        $paid = Payment::query()
            ->whereIn('invoice_id', $invoices->pluck('id')->all())
            ->where('status', PaymentStatus::Berhasil->value)
            ->selectRaw('invoice_id, COALESCE(SUM(amount), 0) AS paid')
            ->groupBy('invoice_id')
            ->pluck('paid', 'invoice_id');

        return $invoices
            ->mapWithKeys(fn (Invoice $invoice): array => [
                $invoice->id => new InvoiceBalance(
                    total: Rupiah::fromDecimal($invoice->total),
                    paid: Rupiah::fromDecimal($paid->get($invoice->id)),
                    downPayment: 0, // tidak mempengaruhi status
                ),
            ])
            ->all();
    }
}
