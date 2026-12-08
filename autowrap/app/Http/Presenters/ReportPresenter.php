<?php

namespace App\Http\Presenters;

use App\Enums\Stage;
use App\Support\Reports\Report;
use App\Support\Rupiah;

/**
 * Bahan tampilan S8 dari Report: batang grafik, ringkasan teks grafik untuk pembaca layar, dan baris tahap.
 * Angkanya tidak dihitung ulang di sini; semuanya dari Report, sumber yang sama dengan berkas Excel dan CSV.
 */
final class ReportPresenter
{
    /**
     * Satu batang per hari. `height` adalah persen tinggi area batang (pendapatan tertinggi = 100); hari tanpa
     * pendapatan tidak punya batang. `compact` adalah label singkat di atas batang ("1,25 jt", "850 rb").
     *
     * @return list<array{date: string, label: string, day: string, full_label: string, revenue: int, cars: int, selected: bool, height: int, compact: ?string}>
     */
    public static function bars(Report $report): array
    {
        $max = $report->seriesMaxRevenue();

        return array_map(static fn (array $point): array => [
            'date' => $point['date'],
            'label' => $point['label'],
            'day' => (string) (int) substr($point['date'], 8, 2),
            'full_label' => $point['full_label'],
            'revenue' => $point['revenue'],
            'cars' => $point['cars'],
            'selected' => $point['is_selected'],
            'height' => $max > 0 && $point['revenue'] > 0 ? max(3, (int) round($point['revenue'] * 100 / $max)) : 0,
            'compact' => $point['revenue'] > 0 ? self::compact($point['revenue']) : null,
        ], $report->series);
    }

    /**
     * Kalimat yang dibaca pembaca layar sebagai ganti batang: judul grafik, total, dan hari tertinggi.
     */
    public static function summary(Report $report): string
    {
        $total = array_sum(array_column($report->series, 'revenue'));

        if ($total === 0) {
            return $report->seriesTitle.'. Tidak ada pendapatan pada rentang ini.';
        }

        $top = collect($report->series)->sortByDesc('revenue')->first();

        return $report->seriesTitle.'. Total '.Rupiah::format($total).'. Tertinggi '.Rupiah::format($top['revenue']).' pada '.$top['full_label'].'.';
    }

    /**
     * Tahap menurut urutan alur, dengan jumlah pesanan yang jadwalnya jatuh di periode.
     *
     * @return list<array{stage: string, label: string, count: int}>
     */
    public static function stages(Report $report): array
    {
        return array_map(static fn (Stage $stage): array => [
            'stage' => $stage->value,
            'label' => $stage->label(),
            'count' => $report->stageCounts[$stage->value] ?? 0,
        ], Stage::cases());
    }

    /** 1.250.000 menjadi "1,25 jt"; 850.000 menjadi "850 rb"; di bawah seribu apa adanya. */
    public static function compact(int $amount): string
    {
        if ($amount >= 1_000_000) {
            $value = rtrim(rtrim(number_format($amount / 1_000_000, 2, ',', '.'), '0'), ',');

            return $value.' jt';
        }

        if ($amount >= 1_000) {
            return number_format((int) round($amount / 1_000), 0, ',', '.').' rb';
        }

        return (string) $amount;
    }
}
