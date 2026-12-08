<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReportFormat;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Material;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\ReportExporter;
use App\Services\ReportService;
use App\Support\Reports\CsvWriter;
use App\Support\Reports\Report;
use App\Support\Reports\ReportSheet;
use App\Support\Reports\ReportTable;
use App\Support\Reports\SheetRow;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Services\Support\Scenario;
use Tests\Unit\Support\Spreadsheet\XlsxReader;

/*
|--------------------------------------------------------------------------
| T-408: ReportExporter (Excel dan CSV berisi sama seperti layar, UC-16)
|--------------------------------------------------------------------------
*/

beforeEach(function () {
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    $this->reports = app(ReportService::class);
    $this->exporter = app(ReportExporter::class);
    $this->pemilik = Scenario::pemilik();
});

/**
 * Pesanan dengan nota yang dilunasi sekaligus pada $paidAt (null = nota terbit, belum dibayar).
 */
function exportSale(Service $service, int $price, string $start, ?string $paidAt, Stage $stage = Stage::Diambil): Booking
{
    $booking = Scenario::rawBookingAt($start, 60, ['service_id' => $service->id, 'price' => $price], $stage);

    // Pesanan Batal tidak dapat dibuatkan nota.
    if ($stage === Stage::Batal) {
        return $booking;
    }

    $kasir = User::query()->where('role', 'kasir')->first() ?? Scenario::kasir();
    $invoice = app(InvoiceService::class)->issueInvoice($booking, $kasir);

    if ($paidAt !== null) {
        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'method' => PaymentMethod::Tunai,
            'amount' => $price,
            'status' => PaymentStatus::Berhasil,
            'paid_at' => jakarta($paidAt),
        ]);
    }

    return $booking;
}

/**
 * Data satu bulan: dua layanan, beberapa mobil dan pembayaran, satu batal, satu bahan menipis.
 */
function exportSeedMonth(): void
{
    $poles = Service::factory()->create(['name' => 'Poles Body']);
    $coating = Service::factory()->create(['name' => 'Coating']);

    exportSale($poles, 250_000, '2026-12-01 10:00', '2026-12-01 12:00');
    exportSale($coating, 1_200_000, '2026-12-03 10:00', '2026-12-04 09:00');
    exportSale($poles, 250_000, '2026-12-07 10:00', '2026-12-07 12:00');
    exportSale($poles, 250_000, '2026-12-07 13:00', '2026-12-07 15:00');
    exportSale($coating, 900_000, '2026-12-31 10:00', '2026-12-31 23:59:59');
    exportSale($poles, 250_000, '2026-12-10 10:00', null);
    exportSale($poles, 250_000, '2026-12-11 10:00', null, Stage::Batal);

    Material::factory()->create(['name' => 'Wax premium', 'unit' => 'pcs', 'stock_qty' => 2, 'min_stock' => 5]);
}

/**
 * Uraian CSV (BOM dibuang) sebagai baris sel; baris kosong menjadi [].
 *
 * @return list<list<string>>
 */
function exportParseCsv(string $csv, string $delimiter = ';'): array
{
    $handle = fopen('php://memory', 'r+');
    fwrite($handle, str_starts_with($csv, CsvWriter::BOM) ? substr($csv, 3) : $csv);
    rewind($handle);

    $rows = [];
    while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
        $rows[] = $row === [null] ? [] : $row;
    }

    fclose($handle);

    return $rows;
}

/**
 * Tata letak yang seharusnya, dengan seluruh sel dijadikan teks (CSV tidak membedakan angka dan teks).
 *
 * @return list<list<string>>
 */
function exportExpectedText(Report $report): array
{
    return array_map(
        static fn (SheetRow $row): array => array_map(static fn (int|string $cell): string => (string) $cell, $row->cells),
        ReportSheet::rows($report),
    );
}

/**
 * Tata letak yang seharusnya, angka tetap angka (Excel membedakan angka dan teks).
 *
 * @return list<list<int|string>>
 */
function exportExpectedTyped(Report $report): array
{
    return array_map(static fn (SheetRow $row): array => $row->cells, ReportSheet::rows($report));
}

/**
 * Baris tepat setelah baris judul bagian sampai baris kosong berikutnya (kepala kolom, isi, total).
 *
 * @param  list<list<int|string>>  $rows
 * @return list<list<int|string>>
 */
function exportSection(array $rows, string $title): array
{
    $start = null;
    foreach ($rows as $index => $row) {
        if ($row === [$title]) {
            $start = $index;
            break;
        }
    }

    if ($start === null) {
        return [];
    }

    $section = [];
    for ($i = $start + 1; $i < count($rows) && $rows[$i] !== []; $i++) {
        $section[] = $rows[$i];
    }

    return $section;
}

/**
 * Isi tabel seperti yang tampil di layar: kepala kolom, baris, baris total (atau pesan kosong).
 *
 * @return list<list<int|string>>
 */
function exportTableRows(ReportTable $table): array
{
    if ($table->isEmpty()) {
        return [$table->headers, ...($table->emptyMessage === null ? [] : [[$table->emptyMessage]])];
    }

    return [$table->headers, ...$table->allRows()];
}

/**
 * @param  list<list<int|string>>  $rows
 * @return list<list<string>>
 */
function exportToText(array $rows): array
{
    return array_map(static fn (array $row): array => array_map(static fn (int|string $cell): string => (string) $cell, $row), $rows);
}

// Berkas ------------------------------------------------------------------------------------------

it('CSV memuat persis tata letak laporan dengan nama, jenis, dan BOM yang benar', function () {
    exportSeedMonth();
    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    $file = $this->exporter->toCsv($report);

    expect($file->filename)->toBe('laporan-bulanan-2026-12.csv')
        ->and($file->mimeType)->toBe('text/csv; charset=UTF-8')
        ->and($file->format)->toBe(ReportFormat::Csv)
        ->and($file->size())->toBe(strlen($file->contents))
        ->and(str_starts_with($file->contents, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(str_ends_with($file->contents, "\r\n"))->toBeTrue()
        ->and(exportParseCsv($file->contents))->toBe(exportExpectedText($report));
});

it('Excel memuat persis tata letak laporan dengan nama, jenis, dan angka asli', function () {
    exportSeedMonth();
    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    $file = $this->exporter->toXlsx($report);
    $read = XlsxReader::read($file->contents);

    expect($file->filename)->toBe('laporan-bulanan-2026-12.xlsx')
        ->and($file->mimeType)->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and($file->format)->toBe(ReportFormat::Xlsx)
        ->and($file->size())->toBe(strlen($file->contents))
        ->and($read['sheets'])->toBe(['Laporan'])
        ->and($read['rows'])->toBe(exportExpectedTyped($report));
});

it('setiap tabel di layar muncul utuh di CSV dan di Excel, angka sama persis', function (string $period) {
    exportSeedMonth();
    $report = $period === 'harian'
        ? $this->reports->daily('2026-12-07', $this->pemilik)
        : $this->reports->monthly(2026, 12, $this->pemilik);

    $csvRows = exportParseCsv($this->exporter->toCsv($report)->contents);
    $xlsxRows = XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'];

    expect($report->tables())->toHaveCount(5);

    foreach ($report->tables() as $table) {
        $onScreen = exportTableRows($table);

        expect(exportSection($xlsxRows, $table->title))->toBe($onScreen, 'Excel: '.$table->title)
            ->and(exportSection($csvRows, $table->title))->toBe(exportToText($onScreen), 'CSV: '.$table->title);
    }
})->with(['harian', 'bulanan']);

it('kartu ringkasan layar (pendapatan, jumlah mobil, layanan terlaris) sama dengan baris ringkasan berkas', function () {
    exportSeedMonth();
    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    $summary = exportSection(XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'], 'Ringkasan');

    expect($report->revenue)->toBe(2_850_000)
        ->and($report->carCount)->toBe(6)
        ->and($report->topServiceName())->toBe('Poles Body')
        ->and($summary[1])->toBe(['Desember 2026', $report->revenue, $report->carCount, $report->paidInvoices, 'Poles Body']);
});

it('CSV dan Excel berisi data yang sama untuk laporan harian, bulanan, dan kosong', function (string $kind) {
    exportSeedMonth();
    $report = match ($kind) {
        'harian' => $this->reports->daily('2026-12-07', $this->pemilik),
        'bulanan' => $this->reports->monthly(2026, 12, $this->pemilik),
        'kosong' => $this->reports->monthly(2027, 6, $this->pemilik),
    };

    $csv = exportParseCsv($this->exporter->toCsv($report)->contents);
    $xlsx = XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'];

    expect($csv)->toBe(exportToText($xlsx));
})->with(['harian', 'bulanan', 'kosong']);

it('laporan kosong memuat pesan kosong dan pesan pengganti tabel di kedua format', function () {
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    $csv = exportParseCsv($this->exporter->toCsv($report)->contents);
    $xlsx = XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'];

    foreach ([$csv, $xlsx] as $rows) {
        expect($rows)->toContain(['Belum ada transaksi pada periode ini.'])
            ->and($rows)->toContain(['Tidak ada bahan di bawah batas minimum.'])
            ->and($rows)->toContain(['Belum ada mobil atau pembayaran pada periode ini.']);
    }

    expect(exportSection($xlsx, 'Ringkasan')[1])->toBe(['Senin, 7 Des 2026', 0, 0, 0, '-']);
});

it('laporan bulanan memuat satu baris per tanggal dan jumlahnya sama dengan total', function () {
    exportSeedMonth();
    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    $rows = XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'];
    $series = exportSection($rows, 'Pendapatan per hari, Desember 2026');

    expect($series)->toHaveCount(1 + 31)
        ->and($series[0])->toBe(['Tanggal', 'Jumlah mobil', 'Pendapatan (Rp)'])
        ->and($series[1][0])->toBe('Selasa, 1 Des 2026')
        ->and($series[31][0])->toBe('Kamis, 31 Des 2026')
        ->and(array_sum(array_column(array_slice($series, 1), 2)))->toBe($report->revenue)
        ->and(array_sum(array_column(array_slice($series, 1), 1)))->toBe($report->carCount);
});

it('uang pada Excel adalah angka berformat ribuan, bukan teks', function () {
    exportSeedMonth();
    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    $read = XlsxReader::read($this->exporter->toXlsx($report)->contents);

    // Baris ringkasan: judul "Ringkasan" ada di baris ke-n; kepala kolom n+1; isi n+2 (nomor baris sel dimulai 1).
    $titleIndex = array_search(['Ringkasan'], $read['rows'], true);
    $bodyRow = $titleIndex + 3;

    expect($read['rows'][$titleIndex + 2][1])->toBeInt()->toBe(2_850_000)
        ->and($read['formats']['B'.$bodyRow])->toBe(3)
        ->and($read['formats']['C'.$bodyRow])->toBe(0);
});

it('ekspor ulang laporan yang sama menghasilkan berkas yang sama persis', function () {
    exportSeedMonth();
    $report = $this->reports->monthly(2026, 12, $this->pemilik);

    expect($this->exporter->toXlsx($report)->contents)->toBe($this->exporter->toXlsx($report)->contents)
        ->and($this->exporter->toCsv($report)->contents)->toBe($this->exporter->toCsv($report)->contents);
});

it('total besar ditulis tanpa kehilangan ketelitian', function () {
    $service = Service::factory()->create(['name' => 'Wrap Penuh']);
    foreach (['10:00', '11:00', '12:00'] as $time) {
        exportSale($service, 5_000_000_000, '2026-12-07 '.$time, '2026-12-07 '.$time);
    }
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    $csv = exportParseCsv($this->exporter->toCsv($report)->contents);
    $xlsx = XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'];

    expect(exportSection($csv, 'Ringkasan')[1][1])->toBe('15000000000')
        ->and(exportSection($xlsx, 'Ringkasan')[1][1])->toBe(15_000_000_000);
});

// Karakter khusus ---------------------------------------------------------------------------------

it('nama layanan dengan karakter khusus tetap utuh di kedua format', function () {
    $name = 'Poles & Wax <Pro> "Premium" ñ — 100%';
    exportSale(Service::factory()->create(['name' => $name]), 250_000, '2026-12-07 10:00', '2026-12-07 11:00');
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    $csv = exportParseCsv($this->exporter->toCsv($report)->contents);
    $xlsx = XlsxReader::read($this->exporter->toXlsx($report)->contents)['rows'];

    expect(exportSection($csv, 'Rincian per layanan')[1][0])->toBe($name)
        ->and(exportSection($xlsx, 'Rincian per layanan')[1][0])->toBe($name);
});

it('nama layanan berbentuk rumus dinetralkan di CSV dan tidak pernah menjadi rumus di Excel', function () {
    $name = '=HYPERLINK("http://contoh.test","klik")';
    exportSale(Service::factory()->create(['name' => $name]), 250_000, '2026-12-07 10:00', '2026-12-07 11:00');
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    $csvFile = $this->exporter->toCsv($report);
    $xlsxFile = $this->exporter->toXlsx($report);
    $read = XlsxReader::read($xlsxFile->contents);

    expect(exportSection(exportParseCsv($csvFile->contents), 'Rincian per layanan')[1][0])->toBe("'".$name)
        ->and(exportSection($read['rows'], 'Rincian per layanan')[1][0])->toBe($name)
        ->and($read['sheet_xml'])->not->toContain('<f>');
});

// Konfigurasi -------------------------------------------------------------------------------------

it('pemisah CSV mengikuti config dan kembali ke titik koma bila tidak sah', function (string $configured, string $delimiter) {
    config(['report.csv.delimiter' => $configured]);
    exportSeedMonth();
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    $file = $this->exporter->toCsv($report);

    expect(exportParseCsv($file->contents, $delimiter))->toBe(exportExpectedText($report))
        ->and(exportSection(exportParseCsv($file->contents, $delimiter), 'Ringkasan')[0])->toHaveCount(5);
})->with([
    'titik koma' => [';', ';'],
    'koma' => [',', ','],
    'garis tegak' => ['|', '|'],
    'tab' => ['tab', "\t"],
    'TAB huruf besar' => ['TAB', "\t"],
    'tidak sah' => ['xyz', ';'],
    'kosong' => ['', ';'],
]);

it('BOM CSV dapat dimatikan lewat config', function () {
    config(['report.csv.bom' => false]);
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect(str_starts_with($this->exporter->toCsv($report)->contents, "\xEF\xBB\xBF"))->toBeFalse();
});

// Pintasan export() dan header unduhan ------------------------------------------------------------

it('export() memilih format dari teks tanpa membedakan huruf besar kecil dan spasi', function (string $input, string $extension) {
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($this->exporter->export($report, $input)->filename)->toBe('laporan-harian-2026-12-07.'.$extension);
})->with([
    'xlsx' => ['xlsx', 'xlsx'],
    'XLSX' => ['XLSX', 'xlsx'],
    'csv dengan spasi' => [' csv ', 'csv'],
    'CSV' => ['CSV', 'csv'],
]);

it('export() menerima enum format dan menolak format tidak dikenal', function () {
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    expect($this->exporter->export($report, ReportFormat::Xlsx)->format)->toBe(ReportFormat::Xlsx)
        ->and($this->exporter->export($report, ReportFormat::Csv)->format)->toBe(ReportFormat::Csv);

    foreach (['pdf', '', 'xls', 'docx'] as $unknown) {
        try {
            $this->exporter->export($report, $unknown);
            $this->fail('Format "'.$unknown.'" seharusnya ditolak.');
        } catch (ValidationException $e) {
            expect(array_keys($e->errors()))->toBe(['format']);
        }
    }
});

it('berkas unduhan membawa header HTTP yang benar dan tidak boleh di-cache bersama', function () {
    $report = $this->reports->daily('2026-12-07', $this->pemilik);

    $csv = $this->exporter->toCsv($report)->headers();
    $xlsx = $this->exporter->toXlsx($report)->headers();

    expect($csv['Content-Type'])->toBe('text/csv; charset=UTF-8')
        ->and($csv['Content-Disposition'])->toBe('attachment; filename=laporan-harian-2026-12-07.csv')
        ->and($csv['Cache-Control'])->toBe('private, no-store')
        ->and($xlsx['Content-Type'])->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and($xlsx['Content-Disposition'])->toBe('attachment; filename=laporan-harian-2026-12-07.xlsx');
});

it('enum format menyediakan label, ekstensi, dan jenis isi', function () {
    expect(ReportFormat::values())->toBe(['xlsx', 'csv'])
        ->and(ReportFormat::Xlsx->label())->toBe('Excel (.xlsx)')
        ->and(ReportFormat::Csv->label())->toBe('CSV (.csv)')
        ->and(ReportFormat::Csv->extension())->toBe('csv');
});
