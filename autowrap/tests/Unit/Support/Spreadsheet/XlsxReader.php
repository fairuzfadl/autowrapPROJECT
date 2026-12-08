<?php

namespace Tests\Unit\Support\Spreadsheet;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Pembaca .xlsx khusus tes (ZipReader + DOM). Mengembalikan isi lembar pertama sebagai baris sel bertipe: angka
 * asli menjadi int, teks (inline string atau shared string) menjadi string, baris kosong menjadi []. Juga
 * memverifikasi bahwa seluruh bagian XML berbentuk benar dan bagian wajib OOXML ada.
 */
final class XlsxReader
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REQUIRED_PARTS = [
        '[Content_Types].xml',
        '_rels/.rels',
        'xl/workbook.xml',
        'xl/_rels/workbook.xml.rels',
        'xl/styles.xml',
        'xl/worksheets/sheet1.xml',
    ];

    /**
     * @return array{
     *     sheets: list<string>,
     *     rows: list<list<int|string>>,
     *     formats: array<string, int>,
     *     dimension: string,
     *     sheet_xml: string,
     *     parts: list<string>
     * }
     *
     * @throws RuntimeException berkas bukan .xlsx yang sah
     */
    public static function read(string $binary): array
    {
        if (! str_starts_with($binary, "PK\x03\x04")) {
            throw new RuntimeException('Berkas tidak diawali tanda tangan ZIP.');
        }

        $parts = ZipReader::entries($binary);

        foreach (self::REQUIRED_PARTS as $required) {
            if (! isset($parts[$required])) {
                throw new RuntimeException('Bagian wajib tidak ada: '.$required);
            }
        }

        $documents = [];
        foreach ($parts as $name => $xml) {
            $document = new DOMDocument;

            if (@$document->loadXML($xml, LIBXML_NONET) === false) {
                throw new RuntimeException('XML tidak berbentuk benar: '.$name);
            }

            $documents[$name] = $document;
        }

        $workbook = new DOMXPath($documents['xl/workbook.xml']);
        $workbook->registerNamespace('m', self::NS_MAIN);
        $sheets = [];
        foreach ($workbook->query('//m:sheets/m:sheet') as $sheet) {
            $sheets[] = $sheet->getAttribute('name');
        }

        $styles = new DOMXPath($documents['xl/styles.xml']);
        $styles->registerNamespace('m', self::NS_MAIN);
        $numberFormats = [];
        foreach ($styles->query('//m:cellXfs/m:xf') as $index => $xf) {
            $numberFormats[$index] = (int) $xf->getAttribute('numFmtId');
        }

        $sheet = new DOMXPath($documents['xl/worksheets/sheet1.xml']);
        $sheet->registerNamespace('m', self::NS_MAIN);

        $rows = [];
        $formats = [];
        $previousRow = 0;

        foreach ($sheet->query('//m:sheetData/m:row') as $rowElement) {
            /** @var DOMElement $rowElement */
            $rowNumber = (int) $rowElement->getAttribute('r');

            if ($rowNumber <= $previousRow) {
                throw new RuntimeException('Baris tidak menaik pada baris '.$rowNumber.'.');
            }

            while (count($rows) < $rowNumber - 1) {
                $rows[] = [];
            }

            $cells = [];
            $previousColumn = -1;

            foreach ($sheet->query('m:c', $rowElement) as $cellElement) {
                /** @var DOMElement $cellElement */
                $reference = $cellElement->getAttribute('r');

                if (preg_match('/^([A-Z]+)(\d+)$/', $reference, $m) !== 1 || (int) $m[2] !== $rowNumber) {
                    throw new RuntimeException('Referensi sel tidak sah: '.$reference);
                }

                $column = self::columnIndex($m[1]);

                if ($column !== $previousColumn + 1) {
                    throw new RuntimeException('Sel tidak berurutan atau ada celah pada '.$reference);
                }

                $previousColumn = $column;
                $cells[] = self::value($cellElement, $sheet, $reference, $numberFormats, $formats);
            }

            $rows[] = $cells;
            $previousRow = $rowNumber;
        }

        $dimension = $sheet->query('//m:dimension');

        return [
            'sheets' => $sheets,
            'rows' => $rows,
            'formats' => $formats,
            'dimension' => $dimension->length > 0 ? $dimension->item(0)->getAttribute('ref') : '',
            'sheet_xml' => $parts['xl/worksheets/sheet1.xml'],
            'parts' => array_keys($parts),
        ];
    }

    /**
     * @param  array<int, int>  $numberFormats
     * @param  array<string, int>  $formats
     */
    private static function value(DOMElement $cell, DOMXPath $sheet, string $reference, array $numberFormats, array &$formats): int|string
    {
        $type = $cell->getAttribute('t');

        if ($type === 'inlineStr') {
            $text = '';
            foreach ($sheet->query('m:is/m:t', $cell) as $part) {
                $text .= $part->textContent;
            }

            return $text;
        }

        if ($type !== '' && $type !== 'n') {
            throw new RuntimeException('Tipe sel tidak dikenal ('.$type.') pada '.$reference);
        }

        $node = $sheet->query('m:v', $cell)->item(0);

        if ($node === null || ! preg_match('/^-?\d+$/', $node->textContent)) {
            throw new RuntimeException('Sel angka bukan bilangan bulat pada '.$reference);
        }

        $style = (int) ($cell->getAttribute('s') ?: 0);
        $formats[$reference] = $numberFormats[$style] ?? 0;

        return (int) $node->textContent;
    }

    private static function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }
}
