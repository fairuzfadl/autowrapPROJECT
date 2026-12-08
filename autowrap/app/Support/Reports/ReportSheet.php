<?php

namespace App\Support\Reports;

use App\Support\IndonesianDate;

/**
 * Tata letak satu lembar ekspor dari sebuah Report: kepala (usaha, judul, periode, waktu dibuat), tiap tabel
 * Report::tables() (judul, kepala kolom, baris, total, atau pesan kosong), lalu catatan cara hitung.
 *
 * Inilah SATU-SATUNYA tempat isi berkas ditentukan; CSV dan Excel hanya menuliskannya, jadi keduanya selalu
 * berisi data yang sama dengan layar (UC-16 langkah 4).
 */
final class ReportSheet
{
    /**
     * @return list<SheetRow>
     */
    public static function rows(Report $report): array
    {
        $rows = [
            new SheetRow([$report->businessName], SheetRow::TITLE),
            new SheetRow([$report->title], SheetRow::SUBTITLE),
            new SheetRow(['Periode', $report->periodLabel], SheetRow::LABEL),
            new SheetRow(['Dibuat pada', IndonesianDate::date($report->generatedAt).' '.IndonesianDate::time($report->generatedAt)], SheetRow::LABEL),
        ];

        if ($report->emptyMessage() !== null) {
            $rows[] = new SheetRow([$report->emptyMessage()], SheetRow::NOTE);
        }

        foreach ($report->tables() as $table) {
            $rows[] = new SheetRow;
            $rows[] = new SheetRow([$table->title], SheetRow::SECTION);
            $rows[] = new SheetRow($table->headers, SheetRow::HEADER);

            if ($table->isEmpty()) {
                if ($table->emptyMessage !== null) {
                    $rows[] = new SheetRow([$table->emptyMessage], SheetRow::NOTE);
                }

                continue;
            }

            foreach ($table->rows as $cells) {
                $rows[] = new SheetRow($cells, SheetRow::BODY, $table->moneyColumns);
            }

            if ($table->footer !== null) {
                $rows[] = new SheetRow($table->footer, SheetRow::TOTAL, $table->moneyColumns);
            }
        }

        $rows[] = new SheetRow;
        $rows[] = new SheetRow(['Catatan'], SheetRow::SECTION);
        foreach ($report->notes as $note) {
            $rows[] = new SheetRow([$note], SheetRow::NOTE);
        }

        return $rows;
    }
}
