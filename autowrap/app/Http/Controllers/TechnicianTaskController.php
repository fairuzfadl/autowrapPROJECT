<?php

namespace App\Http\Controllers;

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\StageActions;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\User;
use App\Services\QueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * S7 Tugas saya (FR-07, FR-10): kartu kerja teknisi, dan endpoint polling 30 detik.
 * Teknisi hanya melihat pesanan yang ditugaskan kepadanya; QueueService::tasksFor yang menyaring.
 */
class TechnicianTaskController extends Controller
{
    public function __construct(
        private readonly QueueService $queue,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $payload = $this->payload($user);

        return view('teknisi.tugas', [
            ...$payload,
            'firstName' => Str::before($user->name, ' '),
            'userName' => $user->name,
            'updatedAt' => LocalTime::clock(LocalTime::now()),
            'flashTask' => session('flash_row'),
            // Dasar pembanding polling: poll pertama tidak mengganti kartu yang isinya sama.
            'stages' => $this->stages($payload['tasks']),
            'hash' => $this->hash($payload['tasks']),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $payload = $this->payload($request->user());

        $html = view('teknisi.partials.cards', ['tasks' => $payload['tasks'], 'flashTask' => null])->render();

        return response()->json([
            'updated_at' => LocalTime::clock(LocalTime::now()),
            'hash' => $this->hash($payload['tasks']),
            'stages' => $this->stages($payload['tasks']),
            'html' => $html,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Sidik isi kartu dari datanya, bukan dari HTML: halaman pertama memberi kilatan kartu yang tidak ada di pecahan polling.
     *
     * @param  list<array<string, mixed>>  $tasks
     */
    private function hash(array $tasks): string
    {
        return md5((string) json_encode($tasks));
    }

    /**
     * @param  list<array<string, mixed>>  $tasks
     * @return array<int, array{label: string, plate: string}>
     */
    private function stages(array $tasks): array
    {
        return collect($tasks)->mapWithKeys(fn (array $task): array => [
            $task['id'] => ['label' => $task['stage_label'], 'plate' => $task['plate']],
        ])->all();
    }

    /**
     * @return array{tasks: list<array<string, mixed>>}
     */
    private function payload(User $user): array
    {
        $bookings = $this->queue->tasksFor($user);

        $photoCounts = BookingPhoto::query()
            ->whereIn('booking_id', $bookings->modelKeys())
            ->selectRaw('booking_id, type, COUNT(*) AS total')
            ->groupBy('booking_id', 'type')
            ->get()
            ->groupBy('booking_id');

        $tasks = $bookings
            ->map(function (Booking $booking) use ($photoCounts, $user): array {
                $counts = ($photoCounts->get($booking->id) ?? collect())
                    ->mapWithKeys(fn ($row): array => [$row->getRawOriginal('type') => (int) $row->getAttribute('total')]);
                $after = (int) $counts->get(PhotoType::Sesudah->value, 0);

                return [
                    'id' => $booking->id,
                    'plate' => $booking->vehicle->plate_number,
                    'service' => $booking->service->name,
                    'size' => $booking->car_size->label(),
                    'area' => $booking->workArea->name,
                    'range' => LocalTime::range($booking->start_at, $booking->end_at),
                    'stage' => $booking->stage->value,
                    'stage_label' => $booking->stage->label(),
                    'late' => (bool) $booking->getAttribute('is_late'),
                    'before_count' => (int) $counts->get(PhotoType::Sebelum->value, 0),
                    'after_count' => $after,
                    'advance_label' => in_array($booking->stage, [Stage::Menunggu, Stage::Dikerjakan], true)
                        ? StageActions::advanceLabel($booking->stage)
                        : null,
                    'warn_after_photo' => StageActions::warnsAboutAfterPhoto($booking->stage, $user->role, $after > 0),
                    'after_photo_question' => StageActions::afterPhotoQuestion($booking->stage),
                    'done' => ! in_array($booking->stage, [Stage::Menunggu, Stage::Dikerjakan], true),
                ];
            })
            ->all();

        // Kartu yang sudah QC, Selesai, atau Diambil turun ke bawah; usort stabil sejak PHP 8, jadi urutan jam tetap.
        usort($tasks, fn (array $a, array $b): int => $a['done'] <=> $b['done']);

        return ['tasks' => $tasks];
    }
}
