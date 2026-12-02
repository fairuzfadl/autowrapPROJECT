<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Exceptions\BookingRuleViolation;
use App\Http\Requests\PhotoUploadRequest;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Services\PhotoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto pengerjaan (FR-10.1, UC-13): unggah, hapus, dan tampil lewat rute terotorisasi. Berkas ada di disk privat,
 * tidak punya URL langsung. Pesan galat unggahan sepenuhnya dari PhotoService.
 *
 * Unggahan dari S7 memakai XHR (progres terlihat) dan menerima JSON; formulir biasa tetap berfungsi tanpa JS.
 */
class PhotoController extends Controller
{
    public function __construct(
        private readonly PhotoService $photos,
    ) {}

    public function store(PhotoUploadRequest $request, Booking $booking): RedirectResponse|JsonResponse
    {
        $type = $request->photoType();
        $back = $this->backUrl($request, $booking);

        try {
            $file = $request->file('photo');
            if ($file === null) {
                throw ValidationException::withMessages(['photo' => 'Pilih foto terlebih dahulu.']);
            }

            $this->photos->upload($booking, $file, $type, $request->user());
        } catch (ValidationException $e) {
            $message = (string) collect($e->errors())->flatten()->first();

            return $request->wantsJson()
                ? response()->json(['message' => $message, 'errors' => $e->errors()], 422)
                : redirect($back)->with('error', $message);
        } catch (BookingRuleViolation $e) {
            return $request->wantsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : redirect($back)->with('error', $e->getMessage());
        }

        $message = 'Foto '.$type->value.' terunggah.';

        // Unggahan dari S7 (XHR) menyegarkan kartu di tempat, jadi jawabannya cukup JSON tanpa flash.
        return $request->wantsJson()
            ? response()->json(['ok' => true, 'message' => $message])
            : redirect($back)->with('ok', $message)->with('flash_row', $booking->id);
    }

    public function destroy(Request $request, BookingPhoto $photo): RedirectResponse
    {
        $booking = $photo->booking()->firstOrFail();
        $this->photos->delete($photo, $request->user());

        return redirect($this->backUrl($request, $booking))->with('ok', 'Foto dihapus.');
    }

    /**
     * Tampilkan foto ke staf: Kasir dan Pemilik semua foto, Teknisi hanya pesanan miliknya (T-505).
     */
    public function show(Request $request, BookingPhoto $photo): StreamedResponse
    {
        abort_unless($this->photos->canView($photo, $request->user()), 403, 'Foto ini bukan dari pesanan milik Anda.');

        return $this->photos->streamResponse($photo);
    }

    private function backUrl(Request $request, Booking $booking): string
    {
        if ($request->user()->role === Role::Teknisi) {
            return route('teknisi.tugas').'#tugas-'.$booking->id;
        }

        return route('kasir.pesanan.show', $booking).'#foto';
    }
}
