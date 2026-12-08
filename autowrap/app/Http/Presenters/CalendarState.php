<?php

namespace App\Http\Presenters;

use App\Models\User;
use App\Services\CalendarService;
use App\Support\CalendarView;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pilihan tampilan S9 yang ikut di URL: `tampilan` (hari atau pekan), `tanggal`, dan `area` (satu-satunya area yang tampil
 * di HP). Tab, tombol sebelum dan berikutnya, pemilih tanggal, dan tautan hari di tampilan pekan semua dibentuk dari satu
 * objek ini, jadi halaman selalu menunjuk jadwal yang sama. Tanggal dari URL dibiarkan apa adanya: CalendarService yang
 * menolak tanggal yang tidak sah (kunci date).
 */
final readonly class CalendarState
{
    public const DAY = 'hari';

    public const WEEK = 'pekan';

    public function __construct(
        public string $view,
        public string $date,
        public ?int $area,
    ) {}

    /** Tampilan dari query; yang tidak diisi atau tidak dikenal memakai hari ini dalam tampilan hari. */
    public static function fromRequest(Request $request, CarbonImmutable $today): self
    {
        $date = $request->query('tanggal');
        $area = $request->query('area');

        return new self(
            $request->query('tampilan') === self::WEEK ? self::WEEK : self::DAY,
            is_string($date) && trim($date) !== '' ? trim($date) : $today->toDateString(),
            is_string($area) && ctype_digit($area) && strlen($area) <= 9 ? (int) $area : null,
        );
    }

    public function isWeek(): bool
    {
        return $this->view === self::WEEK;
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function load(CalendarService $calendar, User $actor): CalendarView
    {
        return $this->isWeek() ? $calendar->week($this->date, $actor) : $calendar->day($this->date, $actor);
    }

    /** Tampilan yang sama pada hari ini, dipakai bila tanggal dari URL ditolak. */
    public function fallback(CarbonImmutable $today): self
    {
        return new self($this->view, $today->toDateString(), $this->area);
    }

    /** Tanggal lain pada tampilan yang sama. */
    public function onDate(string $date): self
    {
        return new self($this->view, $date, $this->area);
    }

    public function inView(string $view): self
    {
        return new self($view === self::WEEK ? self::WEEK : self::DAY, $this->date, $this->area);
    }

    public function withArea(?int $area): self
    {
        return new self($this->view, $this->date, $area);
    }

    /** Sehari atau sepekan sebelum (-1) atau sesudah (+1) tanggal ini. Dipakai hanya pada tanggal yang sudah diterima Service. */
    public function step(int $direction): self
    {
        $days = $this->isWeek() ? 7 : 1;

        return new self($this->view, $this->day()->addDays($direction * $days)->toDateString(), $this->area);
    }

    /** Apakah rentang yang tampil memuat hari ini: sama dengan hari ini (hari) atau satu pekan Senin-Minggu dengannya (pekan). */
    public function isCurrent(CarbonImmutable $today): bool
    {
        if (! $this->isWeek()) {
            return $this->date === $today->toDateString();
        }

        return $this->day()->startOfWeek(CarbonInterface::MONDAY)->equalTo($today->startOfWeek(CarbonInterface::MONDAY));
    }

    /**
     * Parameter URL tampilan ini; area hanya ikut bila dipilih.
     *
     * @return array<string, string|int>
     */
    public function query(): array
    {
        $query = ['tampilan' => $this->view, 'tanggal' => $this->date];

        if ($this->area !== null) {
            $query['area'] = $this->area;
        }

        return $query;
    }

    public function url(): string
    {
        return route('kalender', $this->query());
    }

    private function day(): CarbonImmutable
    {
        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $this->date, TimeHelper::TIMEZONE);

        return $parsed instanceof CarbonImmutable ? $parsed : LocalTime::now()->startOfDay();
    }
}
