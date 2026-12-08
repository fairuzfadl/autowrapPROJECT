<?php

namespace App\Exceptions;

use Throwable;

/**
 * Pembayaran ditolak karena aturan bisnis nota (FR-12, TC-08): nominal melebihi sisa tagihan,
 * atau nota sudah lunas.
 *
 * Turunan BookingRuleViolation (409, pesan Indonesia siap tampil), sehingga controller yang sudah
 * menangkap BookingRuleViolation (RespondsToDomainFailures::guarded) otomatis menampilkannya sebagai
 * pesan galat, bukan 500. `remaining` membawa sisa tagihan (rupiah bulat) agar layar S12 dapat
 * mengisi ulang nominal; null bila penolakan bukan soal sisa.
 *
 * Isian nominal yang tidak valid (kosong, nol, pecahan) bukan ini, melainkan ValidationException
 * dengan kunci `amount`.
 */
class PaymentRuleViolation extends BookingRuleViolation
{
    public function __construct(
        string $message,
        public readonly ?int $remaining = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $previous);
    }
}
