<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Aksi ditolak karena aturan bisnis pesanan: tahap atau jadwal pesanan tidak mengizinkannya
 * (mis. batal pesanan yang sudah Dikerjakan, TC-07; maju dari Diambil; tahap sudah berubah).
 *
 * Pesan selalu berbahasa Indonesia dan siap ditampilkan ke staf. Turunan HttpException (409)
 * hanya sebagai jaring pengaman: bila tidak ditangkap, Laravel menjawab 409, bukan 500.
 * Bedakan dari:
 *  - AuthorizationException / StageTransitionNotAllowed: pelaku tidak berhak (403)
 *  - ValidationException: isian salah (kunci galat = nama isian, 422)
 *  - SlotTakenException: jam atau area bentrok (membawa saran jam)
 */
class BookingRuleViolation extends HttpException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(409, $message, $previous);
    }
}
