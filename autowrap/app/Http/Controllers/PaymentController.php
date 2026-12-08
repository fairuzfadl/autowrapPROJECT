<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentRuleViolation;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Requests\RecordPaymentRequest;
use App\Models\Invoice;
use App\Services\PaymentService;
use App\Support\Rupiah;
use Illuminate\Http\RedirectResponse;

/**
 * POST /invoices/{invoice}/payments: catat pembayaran manual atas nota (FR-12.2, TC-08). Hanya Kasir.
 */
class PaymentController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(private readonly PaymentService $payments) {}

    public function store(RecordPaymentRequest $request, Invoice $invoice): RedirectResponse
    {
        $back = route('kasir.nota.show', $invoice->booking_id);

        return $this->guarded($back, function () use ($request, $invoice, $back): RedirectResponse {
            try {
                $payment = $this->payments->recordPayment($invoice, $request->paymentMethod(), $request->amount(), $request->user());
            } catch (PaymentRuleViolation $e) {
                // Nominal melebihi sisa: galat di bawah kolom nominal dengan isian tetap. Nota yang ternyata sudah lunas
                // (Kasir lain mendahului) tidak punya kolom lagi, jadi pesannya tampil sebagai pesan halaman.
                return $e->remaining === 0
                    ? redirect($back)->with('error', $e->getMessage())
                    : redirect($back)->withInput()->withErrors(['amount' => $e->getMessage()]);
            }

            $balance = $this->payments->balance($invoice);

            return redirect($back)->with('ok', sprintf(
                'Pembayaran %s (%s) tercatat. %s',
                Rupiah::format(Rupiah::fromDecimal($payment->amount)),
                $payment->method->label(),
                $balance->isPaid() ? 'Sisa Rp0 · Lunas.' : 'Sisa '.Rupiah::format($balance->remaining).'.',
            ));
        });
    }
}
