<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsPrivacyHeaders;
use App\Http\Presenters\ReceiptPresenter;
use App\Services\InvoiceService;
use App\Support\BusinessSettings;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * S20 Nota publik (FR-12.1, temuan SDD #7): halaman nota dan unduhan PDF-nya, hanya dengan public_token, tanpa login.
 *
 * Tautan ini dibagikan lewat WhatsApp, jadi siapa pun yang memegangnya dapat membukanya: isinya dibatasi pada yang juga
 * tertulis di nota PDF (ReceiptPresenter::forPublic), dan responsnya tidak boleh disimpan atau diindeks (SendsPrivacyHeaders,
 * seperti /status/{token}). Token yang salah bentuk atau tidak ada dijawab 404 yang sama, tanpa petunjuk.
 */
class PublicInvoiceController extends Controller
{
    use SendsPrivacyHeaders;

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly BusinessSettings $settings,
    ) {}

    public function show(string $publicToken): Response
    {
        $invoice = $this->invoices->findByPublicToken($publicToken);

        if ($invoice === null) {
            return $this->missing();
        }

        return response()
            ->view('public.nota', [
                'receipt' => ReceiptPresenter::forPublic($this->invoices->receiptData($invoice)),
                'pdfUrl' => route('nota.pdf', $publicToken),
            ])
            ->withHeaders($this->privacyHeaders());
    }

    public function pdf(string $publicToken): Response
    {
        $invoice = $this->invoices->findByPublicToken($publicToken);

        if ($invoice === null) {
            return $this->missing();
        }

        $binary = $this->invoices->renderPdf($invoice);

        return response($binary, 200, [
            ...$this->privacyHeaders(),
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->invoices->pdfFileName($invoice)),
            'Content-Length' => (string) strlen($binary),
        ]);
    }

    private function missing(): Response
    {
        return response()
            ->view('public.nota-missing', ['whatsapp' => $this->settings->whatsapp()], 404)
            ->withHeaders($this->privacyHeaders());
    }
}
