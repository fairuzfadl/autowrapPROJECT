<?php

namespace App\Http\Presenters;

use App\Enums\ReportPeriod;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Reports\Report;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Periode laporan S8 yang ikut di URL (`periode`, `tanggal`, `bulan`, `tahun`), supaya tab, pemilih, tombol sebelum
 * dan berikutnya, serta unduhan selalu menunjuk laporan yang sama. Nilai mentah dari URL dibiarkan apa adanya:
 * ReportService yang menolak tanggal, bulan, atau tahun yang tidak sah (kunci date, month, year).
 */
final readonly class ReportPeriodState
{
    public function __construct(
        public ReportPeriod $period,
        public string $date,
        public string $month,
        public string $year,
    ) {}

    /** Periode dari query; yang tidak diisi memakai hari ini atau bulan ini. */
    public static function fromRequest(Request $request, CarbonImmutable $today): self
    {
        $period = ReportPeriod::tryFrom((string) $request->query('periode')) ?? ReportPeriod::Harian;
        $default = self::fallback($period, $today);

        return new self(
            $period,
            self::text($request->query('tanggal'), $default->date),
            self::text($request->query('bulan'), $default->month),
            self::text($request->query('tahun'), $default->year),
        );
    }

    /** Hari ini (Harian) atau bulan ini (Bulanan). */
    public static function fallback(ReportPeriod $period, CarbonImmutable $today): self
    {
        return new self($period, $today->toDateString(), (string) $today->month, (string) $today->year);
    }

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function report(ReportService $reports, User $actor): Report
    {
        return $this->period === ReportPeriod::Bulanan
            ? $reports->monthly((int) $this->year, (int) $this->month, $actor)
            : $reports->daily($this->date, $actor);
    }

    /**
     * Parameter URL laporan ini.
     *
     * @return array<string, string>
     */
    public function query(): array
    {
        return $this->period === ReportPeriod::Bulanan
            ? ['periode' => 'bulanan', 'bulan' => $this->month, 'tahun' => $this->year]
            : ['periode' => 'harian', 'tanggal' => $this->date];
    }

    /**
     * Parameter URL laporan sebelumnya (-1) atau berikutnya (+1): sehari atau sebulan.
     *
     * @return array<string, string>
     */
    public function step(int $direction): array
    {
        if ($this->period === ReportPeriod::Bulanan) {
            $month = $this->monthStart()->addMonths($direction);

            return ['periode' => 'bulanan', 'bulan' => (string) $month->month, 'tahun' => (string) $month->year];
        }

        return ['periode' => 'harian', 'tanggal' => $this->day()->addDays($direction)->toDateString()];
    }

    /**
     * Parameter URL tab lain, dengan periode yang sama: tanggal Harian menjadi bulannya, dan bulan Bulanan menjadi
     * hari ini bila bulan itu bulan berjalan, selain itu tanggal 1.
     *
     * @return array<string, string>
     */
    public function switchedTo(ReportPeriod $target, CarbonImmutable $today): array
    {
        if ($target === $this->period) {
            return $this->query();
        }

        if ($target === ReportPeriod::Bulanan) {
            $day = $this->day();

            return ['periode' => 'bulanan', 'bulan' => (string) $day->month, 'tahun' => (string) $day->year];
        }

        $month = $this->monthStart();
        $sameMonth = $month->year === $today->year && $month->month === $today->month;

        return ['periode' => 'harian', 'tanggal' => ($sameMonth ? $today : $month)->toDateString()];
    }

    /**
     * Parameter URL periode berjalan (hari ini atau bulan ini).
     *
     * @return array<string, string>
     */
    public function current(CarbonImmutable $today): array
    {
        return self::fallback($this->period, $today)->query();
    }

    /**
     * Tahun yang dapat dipilih di tab Bulanan: empat tahun terakhir sampai tahun depan, ditambah tahun terpilih.
     *
     * @return list<int>
     */
    public function years(CarbonImmutable $today): array
    {
        $years = range($today->year - 4, $today->year + 1);
        $selected = (int) $this->year;

        if (! in_array($selected, $years, true) && $selected >= ReportService::YEAR_MIN && $selected <= ReportService::YEAR_MAX) {
            $years[] = $selected;
            sort($years);
        }

        return $years;
    }

    private function day(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $this->date, 'Asia/Jakarta')->startOfDay();
    }

    private function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::create((int) $this->year, (int) $this->month, 1, 0, 0, 0, 'Asia/Jakarta');
    }

    private static function text(mixed $value, string $default): string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }
}
