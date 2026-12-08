<?php

namespace App\Support\Reports;

/**
 * Satu tabel rincian laporan (S8): judul, kepala kolom, baris, dan baris total opsional. Layar dan berkas
 * ekspor sama-sama dirender dari tabel ini, itulah jaminan "berkas berisi sama seperti layar" (UC-16).
 *
 * Sel berupa int atau string. Kolom uang ($moneyColumns) berisi rupiah bulat: layar menampilkannya sebagai
 * "Rp350.000", berkas sebagai angka polos (CSV) atau angka berformat ribuan (Excel). Kepala kolom uang sudah
 * memuat "(Rp)" supaya satuannya jelas di berkas.
 */
final readonly class ReportTable
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<int|string>>  $rows
     * @param  list<int>  $moneyColumns  indeks kolom (mulai 0) yang berisi rupiah bulat
     * @param  list<int|string>|null  $footer  baris total, jumlah selnya sama dengan $headers
     * @param  string|null  $emptyMessage  teks pengganti bila $rows kosong (mis. "Tidak ada bahan di bawah batas minimum.")
     */
    public function __construct(
        public string $title,
        public array $headers,
        public array $rows,
        public array $moneyColumns = [],
        public ?array $footer = null,
        public ?string $emptyMessage = null,
    ) {}

    public function isMoneyColumn(int $index): bool
    {
        return in_array($index, $this->moneyColumns, true);
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    /**
     * Seluruh baris yang tampil berurutan: baris data lalu baris total (bila ada).
     *
     * @return list<list<int|string>>
     */
    public function allRows(): array
    {
        return $this->footer === null ? $this->rows : [...$this->rows, $this->footer];
    }

    /**
     * @return array{title: string, headers: list<string>, rows: list<list<int|string>>, money_columns: list<int>, footer: list<int|string>|null, empty_message: string|null}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'headers' => $this->headers,
            'rows' => $this->rows,
            'money_columns' => $this->moneyColumns,
            'footer' => $this->footer,
            'empty_message' => $this->emptyMessage,
        ];
    }
}
