<?php

namespace App\Http\Presenters;

use App\Models\Reminder;

/**
 * Baris S15 Pengingat perawatan dari ReminderService::dueReminders (FR-16.1). View tidak menyentuh model.
 */
final class ReminderPresenter
{
    /**
     * @param  Reminder  $reminder  membawa `wa_link` (null bila nomor pelanggan tidak valid) dan relasi booking.customer/vehicle/service
     * @return array<string, mixed>
     */
    public static function row(Reminder $reminder): array
    {
        $booking = $reminder->booking;
        $today = LocalTime::now()->startOfDay();
        $due = LocalTime::at($reminder->due_date)->startOfDay();
        $overdueDays = $due->lessThan($today) ? (int) $due->diffInDays($today) : 0;

        return [
            'id' => $reminder->id,
            'customer' => $booking->customer->name,
            'whatsapp' => $booking->customer->whatsapp,
            'plate' => $booking->vehicle->plate_number,
            'service' => $booking->service->name,
            'last_service' => LocalTime::date($booking->start_at),
            'due' => LocalTime::date($reminder->due_date),
            'overdue_days' => $overdueDays,
            'wa_link' => $reminder->getAttribute('wa_link'),
            'sent_url' => route('pengingat.terkirim', $reminder),
            'skip_url' => route('pengingat.lewati', $reminder),
        ];
    }
}
