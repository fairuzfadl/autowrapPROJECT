<?php

namespace App\Support\Reports;

/**
 * Satu baris lembar ekspor: sel-sel (int atau string), gaya baris, dan kolom yang berisi rupiah.
 * Baris kosong (`cells` []) adalah pemisah antarbagian. Dibentuk oleh ReportSheet; dibaca CsvWriter dan XlsxWriter.
 */
final readonly class SheetRow
{
    public const BLANK = 'blank';

    /** Nama usaha. */
    public const TITLE = 'title';

    /** Judul laporan. */
    public const SUBTITLE = 'subtitle';

    /** "Periode", "Dibuat pada": sel pertama tebal. */
    public const LABEL = 'label';

    /** Judul tabel. */
    public const SECTION = 'section';

    public const HEADER = 'header';

    public const BODY = 'body';

    public const TOTAL = 'total';

    public const NOTE = 'note';

    /**
     * @param  list<int|string>  $cells
     * @param  list<int>  $moneyColumns  indeks kolom (mulai 0) yang berisi rupiah bulat
     */
    public function __construct(
        public array $cells = [],
        public string $style = self::BODY,
        public array $moneyColumns = [],
    ) {}

    public function isBlank(): bool
    {
        return $this->cells === [];
    }

    public function isMoney(int $column): bool
    {
        return in_array($column, $this->moneyColumns, true);
    }
}
