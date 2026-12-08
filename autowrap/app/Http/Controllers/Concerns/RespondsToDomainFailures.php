<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\BookingRuleViolation;
use App\Exceptions\SlotTakenException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Mengubah kegagalan aturan bisnis dari Service menjadi pesan ramah di halaman asal, bukan galat 500.
 *
 * Kunci flash yang dibaca oleh partials/flash.blade.php dan halaman:
 *  - error        pesan BookingRuleViolation (tahap atau jadwal tidak mengizinkan)
 *  - slot_taken   jam bentrok: pesan + saran jam (tombol kirim ulang dengan `time`)
 *  - open_dialog  nama dialog yang dibuka kembali setelah isian ditolak
 *
 * StageTransitionNotAllowed dan AuthorizationException sengaja TIDAK ditangkap: Laravel menjawabnya 403
 * dan halaman errors/403 menampilkan pesannya (TC-04, TC-05).
 */
trait RespondsToDomainFailures
{
    /**
     * @param  Closure(): RedirectResponse  $action
     */
    protected function guarded(string $backTo, Closure $action, ?string $dialog = null, ?string $context = null): RedirectResponse
    {
        try {
            return $action();
        } catch (SlotTakenException $e) {
            return redirect($backTo)
                ->withInput($this->flashableInput())
                ->with('slot_taken', [
                    'message' => $e->getMessage(),
                    'times' => array_column($e->nearestSlots, 'time'),
                    'requested' => $e->requestedTime,
                    'context' => $context,
                ])
                ->with('open_dialog', $dialog);
        } catch (BookingRuleViolation $e) {
            return redirect($backTo)->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            return redirect($backTo)
                ->withErrors($e->errors())
                ->withInput($this->flashableInput())
                ->with('open_dialog', $dialog);
        }
    }

    /**
     * Isian yang boleh dikembalikan ke formulir setelah ditolak. withInput() tidak menyaring kata sandi (hanya penangan
     * galat bawaan Laravel yang menyaringnya), padahal sesi disimpan di basis data: kata sandi tidak boleh ikut tersimpan.
     *
     * @return array<string, mixed>
     */
    protected function flashableInput(): array
    {
        return request()->except(['password', 'password_confirmation', 'current_password']);
    }
}
