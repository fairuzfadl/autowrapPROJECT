<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

/**
 * Pelaku tidak berhak memindahkan tahap pesanan (FR-07.1, TC-04, TC-05):
 * teknisi memajukan pesanan milik orang lain, teknisi menandai Selesai/Diambil,
 * Pemilik mengubah tahap, atau non-Kasir memundurkan tahap.
 *
 * Turunan AuthorizationException, jadi bila tidak ditangkap Laravel otomatis menjawab 403.
 * Pesan berbahasa Indonesia dan siap ditampilkan.
 */
class StageTransitionNotAllowed extends AuthorizationException {}
