<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /invoices/{invoice}/payments: metode dan nominal. Aturan bisnis (nominal tidak melebihi sisa, bulat > 0)
 * ada di PaymentService; di sini hanya bentuk isian.
 */
class RecordPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kasir mengetik "150.000" atau "Rp 150.000" seperti di nota. PaymentService membaca "150.000" sebagai 150
     * (titik desimal bernilai nol), jadi titik ribuan dibuang di sini sebelum sampai ke Service.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('amount'))) {
            $this->merge(['amount' => self::normalizeAmount($this->input('amount'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(PaymentMethod::values())],
            'amount' => ['required', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method.required' => 'Pilih metode pembayaran: tunai, QRIS, transfer, atau DP.',
            'method.in' => 'Pilih metode pembayaran: tunai, QRIS, transfer, atau DP.',
            'amount.required' => 'Isi nominal pembayaran, contoh 150000.',
            'amount.max' => 'Nominal terlalu panjang. Tulis angka rupiah bulat, contoh 150000.',
        ];
    }

    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from((string) $this->input('method'));
    }

    public function amount(): string
    {
        return (string) $this->input('amount');
    }

    /**
     * "Rp 150.000" dan "150.000" menjadi "150000"; "150.000,00" menjadi "150000.00"; pecahan bukan nol
     * ("150000,50") tetap pecahan agar ditolak Service sebagai bukan rupiah bulat.
     */
    public static function normalizeAmount(string $raw): string
    {
        $value = preg_replace('/\s+/', '', trim($raw)) ?? '';
        $value = preg_replace('/^rp\.?/i', '', $value) ?? '';

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $value) === 1) {
            $value = str_replace('.', '', $value);
        }

        return str_replace(',', '.', $value);
    }
}
