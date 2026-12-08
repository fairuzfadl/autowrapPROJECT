<?php

namespace App\Support\Reports;

use Carbon\CarbonInterface;

/**
 * Penulis berkas Excel (.xlsx, Office Open XML) berbahasa PHP murni dengan satu lembar, dibungkus ZipWriter.
 *
 * Isi lembar sama persis dengan CSV (keduanya dari ReportSheet::rows). Sel teks ditulis sebagai inline string,
 * angka sebagai angka asli (uang berformat ribuan `#,##0`, mengikuti bahasa Excel pemakai), sehingga Pemilik dapat
 * menjumlah, mengurutkan, dan membuat grafik langsung. Tidak ada rumus, jadi tidak ada risiko injeksi rumus.
 */
final class XlsxWriter
{
    public const SHEET_NAME = 'Laporan';

    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NS_PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** Indeks gaya sel (urutan `cellXfs` pada styles.xml). */
    private const STYLE_DEFAULT = 0;

    private const STYLE_TITLE = 1;

    private const STYLE_SUBTITLE = 2;

    private const STYLE_BOLD = 3;

    private const STYLE_HEADER = 4;

    private const STYLE_MONEY = 5;

    private const STYLE_TOTAL = 6;

    private const STYLE_TOTAL_MONEY = 7;

    private const STYLE_NOTE = 8;

    /** Lebar kolom (satuan karakter) paling kecil dan paling besar. */
    private const MIN_WIDTH = 12;

    private const MAX_WIDTH = 60;

    /**
     * @param  list<SheetRow>  $rows
     */
    public function write(array $rows, CarbonInterface $modifiedAt): string
    {
        $zip = new ZipWriter($modifiedAt);

        $zip->addFile('[Content_Types].xml', $this->contentTypes());
        $zip->addFile('_rels/.rels', $this->packageRels());
        $zip->addFile('xl/workbook.xml', $this->workbook());
        $zip->addFile('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFile('xl/styles.xml', $this->styles());
        $zip->addFile('xl/worksheets/sheet1.xml', $this->sheet($rows));

        return $zip->toString();
    }

    private function header(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
    }

    private function contentTypes(): string
    {
        return $this->header()
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function packageRels(): string
    {
        return $this->header()
            .'<Relationships xmlns="'.self::NS_PACKAGE_REL.'">'
            .'<Relationship Id="rId1" Type="'.self::NS_REL.'/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbook(): string
    {
        return $this->header()
            .'<workbook xmlns="'.self::NS_MAIN.'" xmlns:r="'.self::NS_REL.'">'
            .'<sheets><sheet name="'.self::SHEET_NAME.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function workbookRels(): string
    {
        return $this->header()
            .'<Relationships xmlns="'.self::NS_PACKAGE_REL.'">'
            .'<Relationship Id="rId1" Type="'.self::NS_REL.'/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="'.self::NS_REL.'/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    /**
     * Gaya: huruf (biasa, tebal 11, tebal 14, tebal 12, miring abu), isian abu-abu untuk kepala kolom, garis bawah
     * kepala dan garis atas total, serta format angka bawaan Excel nomor 3 (`#,##0`).
     */
    private function styles(): string
    {
        return $this->header()
            .'<styleSheet xmlns="'.self::NS_MAIN.'">'
            .'<fonts count="5">'
            .'<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="14"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="12"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><i/><sz val="10"/><color rgb="FF595959"/><name val="Calibri"/><family val="2"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD9D9D9"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color auto="1"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top style="thin"><color auto="1"/></top><bottom/><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="9">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1"/>'
            .'<xf numFmtId="3" fontId="1" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * @param  list<SheetRow>  $rows
     */
    private function sheet(array $rows): string
    {
        $sheetData = '';
        $columnCount = 1;
        $lastRow = 1;
        $widths = [];

        foreach ($rows as $index => $row) {
            if ($row->isBlank()) {
                continue;
            }

            $rowNumber = $index + 1;
            $cells = '';

            foreach ($row->cells as $column => $value) {
                $cells .= $this->cell($column, $rowNumber, $value, $row);

                if (in_array($row->style, [SheetRow::HEADER, SheetRow::BODY, SheetRow::TOTAL, SheetRow::LABEL], true)) {
                    $length = is_int($value) ? strlen(number_format($value, 0, '.', ',')) : mb_strlen($value);
                    $widths[$column] = max($widths[$column] ?? 0, $length);
                }
            }

            $columnCount = max($columnCount, count($row->cells));
            $lastRow = $rowNumber;
            $sheetData .= '<row r="'.$rowNumber.'">'.$cells.'</row>';
        }

        $cols = '';
        for ($column = 0; $column < $columnCount; $column++) {
            $width = min(self::MAX_WIDTH, max(self::MIN_WIDTH, ($widths[$column] ?? 0) + 3));
            $cols .= '<col min="'.($column + 1).'" max="'.($column + 1).'" width="'.$width.'" customWidth="1"/>';
        }

        return $this->header()
            .'<worksheet xmlns="'.self::NS_MAIN.'">'
            .'<dimension ref="A1:'.$this->columnName($columnCount - 1).$lastRow.'"/>'
            .'<sheetViews><sheetView workbookViewId="0" tabSelected="1"/></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<cols>'.$cols.'</cols>'
            .'<sheetData>'.$sheetData.'</sheetData>'
            .'<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            .'</worksheet>';
    }

    private function cell(int $column, int $rowNumber, int|string $value, SheetRow $row): string
    {
        $reference = $this->columnName($column).$rowNumber;
        $style = $this->styleFor($row, $column, $value);
        $styleAttribute = $style === self::STYLE_DEFAULT ? '' : ' s="'.$style.'"';

        if (is_int($value)) {
            return '<c r="'.$reference.'"'.$styleAttribute.'><v>'.$value.'</v></c>';
        }

        return '<c r="'.$reference.'"'.$styleAttribute.' t="inlineStr"><is><t xml:space="preserve">'
            .$this->escape($value)
            .'</t></is></c>';
    }

    private function styleFor(SheetRow $row, int $column, int|string $value): int
    {
        $money = is_int($value) && $row->isMoney($column);

        return match ($row->style) {
            SheetRow::TITLE => self::STYLE_TITLE,
            SheetRow::SUBTITLE => self::STYLE_SUBTITLE,
            SheetRow::SECTION => self::STYLE_BOLD,
            SheetRow::LABEL => $column === 0 ? self::STYLE_BOLD : self::STYLE_DEFAULT,
            SheetRow::HEADER => self::STYLE_HEADER,
            SheetRow::TOTAL => $money ? self::STYLE_TOTAL_MONEY : self::STYLE_TOTAL,
            SheetRow::NOTE => self::STYLE_NOTE,
            default => $money ? self::STYLE_MONEY : self::STYLE_DEFAULT,
        };
    }

    /**
     * Nama kolom Excel dari indeks mulai 0: 0 = A, 25 = Z, 26 = AA.
     */
    private function columnName(int $index): string
    {
        $name = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /**
     * Teks aman untuk XML: karakter kendali yang dilarang XML 1.0 dibuang, UTF-8 rusak dibersihkan, lalu
     * karakter khusus XML di-escape.
     */
    private function escape(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_scrub($text)) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
