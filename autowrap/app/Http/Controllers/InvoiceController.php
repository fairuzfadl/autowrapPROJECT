<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\ReceiptPresenter;
use App\Models\Booking;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S12 Nota dan pembayaran (FR-12, UC-10): terbitkan nota dari pesanan dan tampilkan ringkasan tagihan, pembayaran,
 * serta cara membagikannya. Pencatatan pembayaran ada di PaymentController. Hanya Kasir.
 */
class InvoiceController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly NotificationService $notifications,
    ) {}

    public function show(Request $request, Booking $booking): View
    {
        $booking->load(['customer', 'vehicle', 'service']);

        $invoice = $this->invoices->findForBooking($booking);
        $receipt = $invoice === null ? null : ReceiptPresenter::forStaff($this->invoices->receiptData($invoice));
        $cancelled = $booking->stage === Stage::Batal;

        return view('kasir.nota', [
            'booking' => $booking,
            'cancelled' => $cancelled,
            'userName' => $request->user()->name,
            'receipt' => $receipt,
            'issued' => $invoice === null ? null : $this->issuedLabel($invoice),
            'share' => $invoice === null ? null : $this->share($invoice),
            'paymentUrl' => $invoice === null ? null : route('invoices.payments.store', $invoice),
            'canPay' => $receipt !== null && ! $cancelled && $receipt['remaining'] > 0,
            'methods' => PaymentMethod::cases(),
            'dayLabel' => LocalTime::dayLong($booking->start_at),
        ]);
    }

    /**
     * Klik ganda atau dua Kasir sekaligus tetap menghasilkan satu nota: Service mengembalikan nota yang ada.
     */
    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $back = route('kasir.nota.show', $booking);

        return $this->guarded($back, function () use ($request, $booking, $back): RedirectResponse {
            $invoice = $this->invoices->issueInvoice($booking, $request->user());

            return redirect($back)->with('ok', $invoice->wasRecentlyCreated
                ? 'Nota '.$invoice->invoice_number.' dibuat.'
                : 'Nota '.$invoice->invoice_number.' sudah ada.');
        });
    }

    /**
     * Tautan untuk pelanggan: halaman nota (S20), PDF, dan draf WhatsApp. Tautan WhatsApp kosong bila pelanggan
     * tidak dapat dihubungi (data dihapus atau nomor tidak valid); alasannya ditampilkan, tombolnya tidak.
     *
     * @return array{url: string, view_url: string, pdf_url: string, wa_link: string|null}
     */
    private function share(Invoice $invoice): array
    {
        try {
            $waLink = $this->notifications->invoiceWaLink($invoice);
        } catch (BookingRuleViolation) {
            $waLink = null;
        }

        return [
            'url' => $this->notifications->invoiceUrl($invoice),
            'view_url' => route('nota.show', $invoice->public_token),
            'pdf_url' => route('nota.pdf', $invoice->public_token),
            'wa_link' => $waLink,
        ];
    }

    private function issuedLabel(Invoice $invoice): string
    {
        $invoice->loadMissing('issuer');

        return LocalTime::dayLong($invoice->issued_at).' '.LocalTime::clock($invoice->issued_at)
            .($invoice->issuer === null ? '' : ' oleh '.$invoice->issuer->name);
    }
}
