<?php

namespace App\Services;

use App\Enums\ReportFormat;
use App\Support\Reports\CsvWriter;
use App\Support\Reports\ExportFile;
use App\Support\Reports\Report;
use App\Support\Reports\ReportSheet;
use App\Support\Reports\XlsxWriter;
use Illuminate\Validation\ValidationException;

/**
 * M7 Unduhan laporan: Excel (.xlsx) dan CSV dengan isi yang SAMA seperti layar S8 (FR-21, UC-16 langkah 4).
 * Keputusan S0 #5: hanya Excel dan CSV untuk laporan (PDF hanya untuk nota).
 *
 * Pengekspor tidak mengambil data sendiri. Ia hanya menuliskan Report yang diberikan ReportService, lewat tata letak
 * tunggal ReportSheet (kepala usaha, judul, periode, waktu dibuat, semua tabel, catatan cara hitung), sehingga tidak
 * mungkin berkas dan layar berbeda angka. Pemeriksaan hak akses terjadi di ReportService (hanya Pemilik) saat Report
 * dibuat; rute unduhan tetap di bawah middleware `role:pemilik`.
 *
 * Excel: satu lembar "Laporan", uang sebagai angka asli berformat ribuan, ditulis XlsxWriter (PHP murni, tanpa
 * ext-zip). CSV: UTF-8 dengan BOM, CRLF, pemisah titik koma (config/report.php, `REPORT_CSV_DELIMITER`), uang angka polos.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - ValidationException  format bukan "xlsx" atau "csv" (kunci: format), hanya untuk export()
 */
class ReportExporter
{
    /** Pemisah yang boleh dipilih lewat config; selain itu dipakai titik koma. */
    private const DELIMITERS = [';' => ';', ',' => ',', '|' => '|', 'tab' => "\t"];

    public function toCsv(Report $report): ExportFile
    {
        $writer = new CsvWriter($this->delimiter(), (bool) config('report.csv.bom', true));

        return new ExportFile(
            filename: $report->fileSlug().'.'.ReportFormat::Csv->extension(),
            mimeType: ReportFormat::Csv->mimeType(),
            contents: $writer->write(ReportSheet::rows($report)),
            format: ReportFormat::Csv,
        );
    }

    public function toXlsx(Report $report): ExportFile
    {
        return new ExportFile(
            filename: $report->fileSlug().'.'.ReportFormat::Xlsx->extension(),
            mimeType: ReportFormat::Xlsx->mimeType(),
            contents: (new XlsxWriter)->write(ReportSheet::rows($report), $report->generatedAt),
            format: ReportFormat::Xlsx,
        );
    }

    /**
     * Pintasan untuk controller: format dari pilihan pengguna ("xlsx" atau "csv", huruf besar kecil tidak dibedakan).
     *
     * @throws ValidationException format tidak dikenal (kunci: format)
     */
    public function export(Report $report, ReportFormat|string $format): ExportFile
    {
        $resolved = $format instanceof ReportFormat ? $format : ReportFormat::tryFrom(strtolower(trim($format)));

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'format' => 'Pilih format unduhan: Excel (xlsx) atau CSV (csv).',
            ]);
        }

        return match ($resolved) {
            ReportFormat::Xlsx => $this->toXlsx($report),
            ReportFormat::Csv => $this->toCsv($report),
        };
    }

    private function delimiter(): string
    {
        $configured = strtolower(trim((string) config('report.csv.delimiter', ';')));

        return self::DELIMITERS[$configured] ?? ';';
    }
}
