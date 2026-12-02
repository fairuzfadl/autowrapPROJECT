<?php

namespace App\Http\Controllers;

use App\Enums\CarSize;
use App\Enums\Role;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\QueueRowPresenter;
use App\Models\Service;
use App\Models\User;
use App\Services\QueueService;
use App\Support\BusinessSettings;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S6 Antrean hari ini (FR-06): papan harian untuk Kasir, dan endpoint polling 10 detik (T-208).
 * Render pertama dari server; polling mengganti isi papan di tempat.
 */
class QueueBoardController extends Controller
{
    /** Nilai filter ringkasan yang sah: lima tahap terbuka + diambil + terlambat. */
    private const FILTERS = ['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil', 'late'];

    public function __construct(
        private readonly QueueService $queue,
        private readonly QueueRowPresenter $presenter,
        private readonly BusinessSettings $settings,
    ) {}

    public function index(Request $request): View
    {
        $now = LocalTime::now();
        $filter = $request->query('tahap');
        $board = $this->board($now);
        $walkIn = $this->walkInInfo($now);

        return view('kasir.antrean', [
            ...$board,
            'filter' => in_array($filter, self::FILTERS, true) ? $filter : null,
            'dayLabel' => LocalTime::dayShort($now),
            'updatedAt' => LocalTime::clock($now),
            'userName' => $request->user()->name,
            'technicians' => $this->technicians(),
            'services' => Service::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'duration_minutes']),
            'carSizes' => CarSize::cases(),
            'walkIn' => $walkIn,
            'today' => $now->toDateString(),
            'flashRow' => session('flash_row'),
            // Dasar pembanding polling: poll pertama tidak mengganti papan yang isinya sama.
            'stages' => $this->stages($board['rows']),
            'hash' => $this->hash($board, $walkIn),
        ]);
    }

    public function data(): JsonResponse
    {
        $now = LocalTime::now();
        $board = $this->board($now);
        $walkIn = $this->walkInInfo($now);

        $html = view('kasir.partials.board', [
            'rows' => $board['rows'],
            'flashRow' => null,
            'walkIn' => $walkIn,
        ])->render();

        return response()->json([
            'updated_at' => LocalTime::clock($now),
            'hash' => $this->hash($board, $walkIn),
            'counts' => $board['counts'],
            'stages' => $this->stages($board['rows']),
            'html' => $html,
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Sidik isi papan dari datanya, bukan dari HTML: halaman pertama memberi kilatan baris (kelas CSS) yang tidak ada di pecahan polling.
     *
     * @param  array{rows: list<array<string, mixed>>, counts: array<string, int>}  $board
     * @param  array<string, mixed>  $walkIn
     */
    private function hash(array $board, array $walkIn): string
    {
        return md5((string) json_encode([$board['rows'], $board['counts'], $walkIn['closed'], $walkIn['ended']]));
    }

    /**
     * Tahap tiap baris, untuk pengumuman pembaca layar saat tahap berubah.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array{label: string, plate: string}>
     */
    private function stages(array $rows): array
    {
        return collect($rows)->mapWithKeys(fn (array $row): array => [
            $row['id'] => ['label' => $row['stage_label'], 'plate' => $row['plate']],
        ])->all();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int>}
     */
    private function board(CarbonImmutable $now): array
    {
        return [
            'rows' => $this->presenter->rows($this->queue->todayBoard($now)),
            'counts' => $this->queue->stageCounts($now),
        ];
    }

    /**
     * Jam mulai walk-in yang akan dipakai bila kasir tidak mengubahnya: slot 30 menit berikutnya,
     * atau jam buka bila pelanggan datang sebelum buka (sama dengan BookingService::createWalkIn).
     *
     * @return array{closed: bool, ended: bool, start_label: string, start_time: string, open_time: string, close_time: string}
     */
    private function walkInInfo(CarbonImmutable $now): array
    {
        $open = $this->settings->openAt($now);
        $close = $this->settings->closeAt($now);
        $earliest = TimeHelper::roundUpToSlot($now);
        if ($earliest->lessThan($open)) {
            $earliest = $open;
        }

        return [
            'closed' => $this->settings->isClosedDay($now),
            'ended' => ! $earliest->lessThan($close),
            'start_label' => $earliest->format('H.i'),
            'start_time' => $earliest->format('H:i'),
            'open_time' => $open->format('H:i'),
            'close_time' => $close->format('H:i'),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function technicians(): Collection
    {
        return User::query()
            ->where('role', Role::Teknisi->value)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
