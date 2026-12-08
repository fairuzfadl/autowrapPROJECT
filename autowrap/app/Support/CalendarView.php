<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Hasil CalendarService untuk layar S9 Kalender (FR-05, UC-09): jadwal satu hari, satu pekan, atau rentang hari
 * sebagai rel slot per area kerja. Semua tanggal dan jam dalam zona Asia/Jakarta.
 *
 * Susunan: days[] (satu per tanggal, urut naik) -> areas[] (satu rel per area kerja) -> slots[] (satu per 30 menit)
 * dan blocks[] (satu per pesanan, untuk menggambar kartu yang membentang beberapa slot). Slot dan blok sama-sama
 * berasal dari `booking_slots`, jadi kalender selalu sama dengan penegak kapasitas.
 *
 * @phpstan-type Slot array{time: string, start_at: string, status: string, booking_id: int|null, is_past: bool, outside_hours: bool}
 * @phpstan-type Block array{booking_id: int, booking_code: string, plate_number: string, car_model: string|null, customer_name: string, service_name: string, stage: string, stage_label: string, is_late: bool, technician_id: int|null, technician_name: string|null, start_at: string, end_at: string, start_time: string, end_time: string, time_label: string, slot_index: int, slot_span: int}
 * @phpstan-type Rail array{area_id: int, name: string, is_active: bool, slots: list<Slot>, blocks: list<Block>, occupied_slots: int, free_slots: int, occupancy_percent: int}
 * @phpstan-type Day array{date: string, weekday: string, label: string, is_today: bool, is_past: bool, is_closed: bool, closed_reason: string|null, open_time: string|null, close_time: string|null, times: list<string>, areas: list<Rail>, booking_count: int, occupied_slots: int, total_slots: int, occupancy_percent: int}
 */
final readonly class CalendarView
{
    /** Slot kosong: tidak ada pesanan yang memegangnya. */
    public const SLOT_FREE = 'kosong';

    /** Slot terisi: dipegang satu pesanan (lihat `booking_id`). */
    public const SLOT_BUSY = 'terisi';

    /**
     * @param  string  $from  tanggal pertama (Y-m-d)
     * @param  string  $to  tanggal terakhir, termasuk (Y-m-d)
     * @param  list<array{id: int, name: string, is_active: bool}>  $areas  area yang tampil: semua area aktif, ditambah area nonaktif yang masih punya pesanan pada rentang
     * @param  list<Day>  $days
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $title,
        public array $areas,
        public array $days,
        public CarbonImmutable $generatedAt,
    ) {}

    /**
     * Satu hari menurut tanggalnya (Y-m-d), atau null bila di luar rentang.
     *
     * @return Day|null
     */
    public function day(string $date): ?array
    {
        foreach ($this->days as $day) {
            if ($day['date'] === $date) {
                return $day;
            }
        }

        return null;
    }

    /**
     * Jumlah pesanan pada seluruh rentang (tiap pesanan tepat satu hari dan satu area).
     */
    public function bookingCount(): int
    {
        return array_sum(array_column($this->days, 'booking_count'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'from' => $this->from,
            'to' => $this->to,
            'title' => $this->title,
            'areas' => $this->areas,
            'days' => $this->days,
            'booking_count' => $this->bookingCount(),
            'generated_at' => $this->generatedAt->format('Y-m-d H:i:s'),
        ];
    }
}
