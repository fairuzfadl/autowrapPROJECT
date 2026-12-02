<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Dilempar saat slot yang dipilih baru saja terisi oleh pemesan lain (FR-03.1, FR-03.2).
 * Membawa daftar 3 jam kosong terdekat agar UI dapat menawarkannya tanpa menghapus isian formulir.
 */
class SlotTakenException extends RuntimeException
{
    /**
     * @param  list<array{time: string, start_at: string, end_at: string, status: string, available: bool, is_past: bool}>  $nearestSlots
     */
    public function __construct(
        public readonly array $nearestSlots = [],
        public readonly string $requestedTime = '',
        string $message = 'Jam yang dipilih baru saja terisi oleh pelanggan lain.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
