<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Presenters\ReminderPresenter;
use App\Models\Reminder;
use App\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S15 Pengingat perawatan (FR-16.1, UC-05): pengingat yang siap dikirim hari ini, hanya untuk pelanggan yang setuju
 * (TC-12). Kasir membuka WhatsApp dengan draf terisi, lalu menandai terkirim atau melewati. Hanya Kasir.
 */
class ReminderController extends Controller
{
    use RespondsToDomainFailures;

    public function __construct(private readonly ReminderService $reminders) {}

    public function index(Request $request): View
    {
        return view('staff.pengingat', [
            'userName' => $request->user()->name,
            'rows' => $this->reminders->dueReminders()->map(ReminderPresenter::row(...))->all(),
        ]);
    }

    public function sent(Request $request, Reminder $reminder): RedirectResponse
    {
        return $this->guarded(route('pengingat.index'), function () use ($request, $reminder): RedirectResponse {
            $reminder->loadMissing('booking.vehicle');
            $this->reminders->markSent($reminder, $request->user());

            return redirect()
                ->route('pengingat.index')
                ->with('ok', 'Pengingat untuk '.$reminder->booking->vehicle->plate_number.' ditandai terkirim.');
        });
    }

    public function skip(Request $request, Reminder $reminder): RedirectResponse
    {
        return $this->guarded(route('pengingat.index'), function () use ($request, $reminder): RedirectResponse {
            $reminder->loadMissing('booking.vehicle');
            $this->reminders->skip($reminder, $request->user());

            return redirect()
                ->route('pengingat.index')
                ->with('ok', 'Pengingat untuk '.$reminder->booking->vehicle->plate_number.' dilewati.');
        });
    }
}
