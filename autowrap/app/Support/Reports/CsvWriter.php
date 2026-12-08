<?php

namespace App\Support\Reports;

/**
 * Penulis CSV untuk berkas laporan: UTF-8 dengan BOM (Excel membaca huruf dengan benar), akhir baris CRLF
 * (RFC 4180), kolom dipisah titik koma secara bawaan (Excel berbahasa Indonesia memakai titik koma sebagai
 * pemisah daftar; dengan koma semua kolom menumpuk di kolom A). Uang ditulis angka polos tanpa pemisah ribuan.
 */
final class CsvWriter
{
    public const BOM = "\xEF\xBB\xBF";

    public function __construct(
        private readonly string $delimiter = ';',
        private readonly bool $bom = true,
    ) {}

    /**
     * @param  list<SheetRow>  $rows
     */
    public function write(array $rows): string
    {
        $lines = [];
        foreach ($rows as $row) {
            $lines[] = implode($this->delimiter, array_map($this->field(...), $row->cells));
        }

        return ($this->bom ? self::BOM : '').implode("\r\n", $lines)."\r\n";
    }

    /**
     * Cegah injeksi rumus: sel teks yang diawali = + - @ (atau tab/CR) dibaca Excel sebagai rumus. Awalan satu
     * tanda petik membuatnya tetap teks. Angka biasa seperti "-3,5" (stok minus) dan tanda "-" sendirian
     * (penanda "tidak ada") tidak disentuh, supaya CSV tetap sama dengan layar dan Excel.
     */
    public static function neutralize(string $text): string
    {
        if ($text === '' || $text === '-' || ! in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return $text;
        }

        if (preg_match('/^[+-]?\d[\d.,]*$/', $text) === 1) {
            return $text;
        }

        return "'".$text;
    }

    private function field(int|string $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        $text = self::neutralize($value);

        if (strpbrk($text, $this->delimiter."\"\r\n") !== false) {
            return '"'.str_replace('"', '""', $text).'"';
        }

        return $text;
    }
}
