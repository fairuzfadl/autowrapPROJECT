<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Services\Concerns\GuardsBookingMutations;
use App\Support\BusinessSettings;
use App\Support\InvoiceBalance;
use App\Support\TokenGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M5 Nota: penerbitan nota (satu per pesanan), pencarian nota lewat tautan publik, dan nota PDF
 * (FR-12.1, UC-10, temuan SDD #7). Pembayaran dan sisa tagihan ada di PaymentService.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - BookingRuleViolation   pesanan Batal tidak dapat dibuatkan nota, atau pesanan sudah tidak ada (409)
 *  - AuthorizationException pelaku bukan Kasir (403)
 */
class InvoiceService
{
    use GuardsBookingMutations;

    /** Token publik: 32 karakter base64 URL-safe (TokenGenerator::make32). */
    private const PUBLIC_TOKEN_PATTERN = '/^[A-Za-z0-9_-]{32}$/';

    /** Ukuran kertas nota PDF. */
    private const PAPER = 'a5';

    public function __construct(
        private readonly PaymentService $payments,
        private readonly BusinessSettings $settings,
    ) {}

    /**
     * Terbitkan nota untuk pesanan: SATU nota per pesanan (UNIQUE booking_id). Dipanggil berulang
     * (klik ganda, dua Kasir) mengembalikan nota yang sudah ada tanpa membuat yang baru; baris pesanan
     * dikunci FOR UPDATE sehingga dua permintaan bersamaan tidak dapat sama-sama membuat nota.
     * `$invoice->wasRecentlyCreated` membedakan nota baru dari nota yang sudah ada.
     *
     * Nota dapat diterbitkan di tahap apa pun kecuali Batal (DP biasanya dibayar sebelum Selesai).
     * Total = harga pesanan yang disalin saat memesan (TC-14); nomor nota `INV-yymmdd-XXXX` diturunkan
     * dari kode booking (`BK-yymmdd-XXXX`); `public_token` untuk tautan publik GET /nota/{token}.
     *
     * @throws AuthorizationException pelaku bukan Kasir
     * @throws BookingRuleViolation pesanan Batal atau sudah tidak ada
     */
    public function issueInvoice(Booking $booking, User $actor): Invoice
    {
        if ($actor->role !== Role::Kasir) {
            throw new AuthorizationException('Hanya Kasir yang dapat menerbitkan nota.');
        }

        return DB::transaction(function () use ($booking, $actor): Invoice {
            $this->lockBooking($booking);

            if ($booking->stage === Stage::Batal) {
                throw new BookingRuleViolation('Pesanan yang dibatalkan tidak dapat dibuatkan nota.');
            }

            $existing = Invoice::query()->where('booking_id', $booking->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            return Invoice::query()->create([
                'booking_id' => $booking->id,
                'invoice_number' => self::numberFor($booking),
                'total' => $booking->price,
                'issued_by' => $actor->id,
                'issued_at' => now(),
                'public_token' => TokenGenerator::make32(),
            ]);
        });
    }

    /**
     * Nota milik pesanan, atau null bila belum diterbitkan (tombol S11 "Buat nota" atau "Lihat nota").
     */
    public function findForBooking(Booking $booking): ?Invoice
    {
        return Invoice::query()->where('booking_id', $booking->id)->first();
    }

    /**
     * Nota dari tautan publik (S20, GET /nota/{token}) dengan relasi yang dibutuhkan tampilan:
     * booking.customer, booking.vehicle, booking.service, payments. Null bila token bukan 32 karakter
     * URL-safe atau tidak ada. Pencocokan persis, termasuk huruf besar/kecil (kolom utf8mb4_bin).
     */
    public function findByPublicToken(string $token): ?Invoice
    {
        if (preg_match(self::PUBLIC_TOKEN_PATTERN, $token) !== 1) {
            return null;
        }

        return Invoice::query()
            ->where('public_token', $token)
            ->with(['booking.customer', 'booking.vehicle', 'booking.service', 'payments'])
            ->first();
    }

    /**
     * Isi nota PDF (DomPDF, kertas A5) sebagai string biner, dirender dari resources/views/pdf/nota.blade.php.
     * Dirender setiap diminta, bukan disimpan, karena sisa tagihan berubah setiap ada pembayaran.
     */
    public function renderPdf(Invoice $invoice): string
    {
        return Pdf::loadView('pdf.nota', $this->receiptData($invoice))
            ->setPaper(self::PAPER, 'portrait')
            // Tanpa subset, seluruh berkas huruf DejaVu (sekitar 1 MB) tertanam di setiap nota; dengan subset
            // hanya karakter yang dipakai (sekitar 20 KB), penting untuk unduhan lewat 4G.
            ->setOption(['enable_font_subsetting' => true])
            ->output();
    }

    /**
     * Nama berkas unduhan, contoh "nota-INV-261207-7K3P.pdf".
     */
    public function pdfFileName(Invoice $invoice): string
    {
        return 'nota-'.$invoice->invoice_number.'.pdf';
    }

    /**
     * Data nota untuk tampilan (PDF dan S20) agar angka keduanya identik.
     *
     * @return array{
     *     invoice: Invoice,
     *     booking: Booking,
     *     customer: Customer,
     *     vehicle: Vehicle,
     *     service: Service,
     *     warranty: Warranty|null,
     *     payments: Collection<int, Payment>,
     *     balance: InvoiceBalance,
     *     business: array{name: string, address: string, whatsapp: string}
     * }
     */
    public function receiptData(Invoice $invoice): array
    {
        $invoice->loadMissing(['booking.customer', 'booking.vehicle', 'booking.service', 'booking.warranty']);

        /** @var Booking $booking */
        $booking = $invoice->booking;

        return [
            'invoice' => $invoice,
            'booking' => $booking,
            'customer' => $booking->customer,
            'vehicle' => $booking->vehicle,
            'service' => $booking->service,
            'warranty' => $booking->warranty,
            'payments' => $this->payments->payments($invoice),
            'balance' => $this->payments->balance($invoice),
            'business' => [
                'name' => $this->settings->businessName(),
                'address' => $this->settings->address(),
                'whatsapp' => $this->settings->whatsapp(),
            ],
        ];
    }

    /**
     * Nomor nota dari kode booking: BK-261207-7K3P -> INV-261207-7K3P. Tanpa penghitung urut sehingga
     * tidak ada balapan antar permintaan; tetap unik karena kode booking unik dan nota 1:1 dengan pesanan.
     */
    public static function numberFor(Booking $booking): string
    {
        return 'INV-'.substr($booking->booking_code, 3);
    }
}
