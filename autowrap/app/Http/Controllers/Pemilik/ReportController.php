<?php

namespace App\Http\Controllers\Pemilik;

use App\Enums\ReportPeriod;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\ReportPeriodState;
use App\Http\Presenters\ReportPresenter;
use App\Services\ReportExporter;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * S8 Laporan Operasional (FR-19.2, FR-20, FR-21, UC-16): harian atau bulanan, dengan unduhan Excel dan CSV.
 * Hanya Pemilik (rute dan ReportService). Angka dan berkas unduhan berasal dari satu objek Report.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportExporter $exporter,
    ) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $today = LocalTime::now();
        $state = ReportPeriodState::fromRequest($request, $today);
        $problems = [];

        try {
            $report = $state->report($this->reports, $user);
        } catch (ValidationException $e) {
            // Periode dari URL yang tidak sah (salah ketik atau URL buatan): tampilkan periode berjalan beserta alasannya.
            $problems = collect($e->errors())->flatten()->all();
            $state = ReportPeriodState::fallback($state->period, $today);
            $report = $state->report($this->reports, $user);
        }

        return view('pemilik.laporan', [
            'userName' => $user->name,
            'report' => $report,
            'state' => $state,
            'today' => $today,
            'problems' => $problems,
            'bars' => ReportPresenter::bars($report),
            'chartSummary' => ReportPresenter::summary($report),
            'stages' => ReportPresenter::stages($report),
            'tabs' => [
                ReportPeriod::Harian->value => $state->switchedTo(ReportPeriod::Harian, $today),
                ReportPeriod::Bulanan->value => $state->switchedTo(ReportPeriod::Bulanan, $today),
            ],
        ]);
    }

    /**
     * Berkas Excel atau CSV dari laporan yang sedang tampil. Periode atau format yang tidak sah dikembalikan ke
     * halaman laporan, yang menjelaskan alasannya.
     */
    public function download(Request $request): Response|RedirectResponse
    {
        $state = ReportPeriodState::fromRequest($request, LocalTime::now());

        try {
            $file = $this->exporter->export(
                $state->report($this->reports, $request->user()),
                (string) $request->query('format'),
            );
        } catch (ValidationException $e) {
            return redirect()->route('pemilik.laporan', $state->query())->withErrors($e->errors());
        }

        return response($file->contents, 200, $file->headers());
    }
}
