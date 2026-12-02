<?php

namespace App\Http\Controllers;

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\StatusTimeline;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\BookingStageLog;
use App\Services\PhotoService;
use App\Services\QueueService;
use App\Support\BusinessSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * S4 Status pengerjaan untuk pelanggan (FR-08, UC-04): halaman, pecahan polling 30 detik, dan foto.
 * Akses ditentukan oleh tracking_token yang tidak bisa ditebak. Hanya data aman yang dikirim ke tampilan:
 * tanpa nomor WhatsApp pelanggan, tanpa nama teknisi, tanpa harga, tanpa alasan batal internal.
 */
class StatusController extends Controller
{
    /** Tautan memuat rahasia pelanggan: jangan diindeks, jangan dibocorkan lewat Referer, jangan disimpan cache. */
    private const PRIVACY_HEADERS = [
        'X-Robots-Tag' => 'noindex, nofollow',
        'Referrer-Policy' => 'no-referrer',
        'Cache-Control' => 'private, no-store',
    ];

    public function __construct(
        private readonly QueueService $queue,
        private readonly PhotoService $photos,
        private readonly BusinessSettings $settings,
    ) {}

    public function show(string $trackingToken): Response
    {
        $booking = $this->find($trackingToken);

        if ($booking === null) {
            return response()
                ->view('public.status-missing', ['whatsapp' => $this->settings->whatsapp()], 404)
                ->withHeaders(self::PRIVACY_HEADERS);
        }

        $viewData = $this->viewData($booking);

        return response()
            ->view('public.status', [...$viewData, 'trackingToken' => $trackingToken, 'hash' => $this->hash($viewData)])
            ->withHeaders(self::PRIVACY_HEADERS);
    }

    public function data(string $trackingToken): JsonResponse
    {
        $booking = $this->find($trackingToken);

        if ($booking === null) {
            return response()->json(['message' => 'Tautan tidak ditemukan.'], 404, self::PRIVACY_HEADERS);
        }

        $viewData = $this->viewData($booking);
        $html = view('public.partials.status-body', [...$viewData, 'trackingToken' => $trackingToken])->render();

        return response()->json([
            'updated_at' => LocalTime::clock(LocalTime::now()),
            'hash' => $this->hash($viewData),
            'stage_label' => $viewData['stageLabel'],
            'html' => $html,
        ], 200, self::PRIVACY_HEADERS);
    }

    /**
     * Foto milik pesanan pada tautan ini saja. Foto pesanan lain, meski id-nya benar, dijawab 404.
     */
    public function photo(string $trackingToken, int $photo): StreamedResponse
    {
        $booking = $this->find($trackingToken);
        abort_if($booking === null, 404, 'Foto tidak ditemukan.');

        $record = BookingPhoto::query()->where('booking_id', $booking->id)->find($photo);
        abort_if($record === null, 404, 'Foto tidak ditemukan.');

        return $this->photos->streamResponse($record);
    }

    /**
     * Sidik isi yang tampil. Jam "diperbarui" tidak ikut: ia berubah tiap permintaan padahal isinya sama.
     *
     * @param  array<string, mixed>  $viewData
     */
    private function hash(array $viewData): string
    {
        unset($viewData['updatedAt']);

        return md5((string) json_encode($viewData));
    }

    private function find(string $trackingToken): ?Booking
    {
        return Booking::query()
            ->where('tracking_token', $trackingToken)
            ->with(['service', 'vehicle'])
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Booking $booking): array
    {
        $logs = BookingStageLog::query()
            ->where('booking_id', $booking->id)
            ->orderBy('changed_at')
            ->orderBy('id')
            ->get();

        $photos = $this->photos->photosFor($booking);

        return [
            'plate' => $booking->vehicle->plate_number,
            'serviceName' => $booking->service->name,
            'endLabel' => LocalTime::clock($booking->end_at),
            'dayLabel' => LocalTime::dayLong($booking->start_at),
            'stage' => $booking->stage->value,
            'stageLabel' => $booking->stage->label(),
            'cancelled' => $booking->stage === Stage::Batal,
            'late' => $this->queue->isLate($booking),
            'steps' => StatusTimeline::steps($booking, $logs),
            'photoIds' => [
                PhotoType::Sebelum->value => $photos->where('type', PhotoType::Sebelum)->pluck('id')->all(),
                PhotoType::Sesudah->value => $photos->where('type', PhotoType::Sesudah)->pluck('id')->all(),
            ],
            'whatsapp' => $this->settings->whatsapp(),
            'updatedAt' => LocalTime::clock(LocalTime::now()),
        ];
    }
}
