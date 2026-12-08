<?php

use App\Support\Reports\CsvWriter;
use App\Support\Reports\SheetRow;
use App\Support\Reports\XlsxWriter;
use App\Support\Reports\ZipWriter;
use Carbon\CarbonImmutable;
use Tests\Unit\Support\Spreadsheet\XlsxReader;
use Tests\Unit\Support\Spreadsheet\ZipReader;

/*
|--------------------------------------------------------------------------
| T-408: penulis berkas laporan (CSV, ZIP, XLSX) tanpa ext-zip
|--------------------------------------------------------------------------
| Pembaca ZIP/XLSX di tes ditulis terpisah dari penulisnya (tests/Unit/Support/Spreadsheet).
*/

/**
 * Baris dari sel-sel teks/angka.
 *
 * @param  list<int|string>  $cells
 * @param  list<int>  $money
 */
function sheetRow(array $cells, string $style = SheetRow::BODY, array $money = []): SheetRow
{
    return new SheetRow($cells, $style, $money);
}

/**
 * Hasil uraian CSV (tanpa BOM) sebagai baris sel; baris kosong menjadi [].
 *
 * @return list<list<string>>
 */
function parseCsv(string $csv, string $delimiter = ';'): array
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

// CSV ---------------------------------------------------------------------------------------------

it('CSV diawali BOM UTF-8, berakhir CRLF, dan memakai titik koma bawaan', function () {
    $csv = (new CsvWriter)->write([
        sheetRow(['Layanan', 'Mobil', 'Pendapatan (Rp)'], SheetRow::HEADER),
        sheetRow(['Poles Body', 3, 750000], SheetRow::BODY, [2]),
    ]);

    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and(substr($csv, 3))->toBe("Layanan;Mobil;Pendapatan (Rp)\r\nPoles Body;3;750000\r\n");
});

it('BOM dapat dimatikan dan pemisah dapat diganti koma', function () {
    $csv = (new CsvWriter(',', false))->write([sheetRow(['a', 'b', 1])]);

    expect($csv)->toBe("a,b,1\r\n");
});

it('baris kosong menjadi baris kosong dan sel angka ditulis polos', function () {
    $csv = (new CsvWriter(';', false))->write([
        sheetRow(['Total', -1250, 15000000000]),
        new SheetRow,
        sheetRow(['Akhir']),
    ]);

    expect($csv)->toBe("Total;-1250;15000000000\r\n\r\nAkhir\r\n");
});

it('sel yang memuat pemisah, tanda kutip, atau baris baru dikutip dan dapat dibaca kembali utuh', function () {
    $cells = ['Poles; Wax', 'Kata "bagus"', "Baris satu\nBaris dua", 'Aman', 'a,b'];

    $csv = (new CsvWriter(';', false))->write([sheetRow($cells)]);

    expect($csv)->toBe("\"Poles; Wax\";\"Kata \"\"bagus\"\"\";\"Baris satu\nBaris dua\";Aman;a,b\r\n")
        ->and(parseCsv($csv)[0])->toBe($cells);
});

it('pemisah koma mengutip sel yang memuat koma', function () {
    $csv = (new CsvWriter(',', false))->write([sheetRow(['a,b', 'c;d'])]);

    expect($csv)->toBe("\"a,b\",c;d\r\n");
});

it('huruf Unicode dan tanda baca Indonesia tetap utuh', function () {
    $cells = ['Pemeriksaan akhir (QC)', 'Poles — “Premium” ñ', 'Rp1.250,5'];

    $csv = (new CsvWriter(';'))->write([sheetRow($cells)]);

    expect(parseCsv($csv)[0])->toBe($cells);
});

it('mencegah injeksi rumus tetapi tidak merusak angka minus', function (string $input, string $expected) {
    expect(CsvWriter::neutralize($input))->toBe($expected);
})->with([
    'rumus sama dengan' => ['=SUM(A1:A9)', "'=SUM(A1:A9)"],
    'rumus HYPERLINK' => ['=HYPERLINK("http://x","y")', "'=HYPERLINK(\"http://x\",\"y\")"],
    'plus' => ['+1+1', "'+1+1"],
    'minus teks' => ['-cmd|calc', "'-cmd|calc"],
    'at' => ['@SUM(1)', "'@SUM(1)"],
    'tab' => ["\tX", "'\tX"],
    'stok minus desimal' => ['-3,5', '-3,5'],
    'stok minus ribuan' => ['-1.250,5', '-1.250,5'],
    'plus angka' => ['+5', '+5'],
    'penanda tidak ada' => ['-', '-'],
    'dua minus' => ['--', "'--"],
    'teks biasa' => ['Poles Body', 'Poles Body'],
    'kosong' => ['', ''],
    'angka di tengah' => ['a=b', 'a=b'],
]);

it('CSV menetralkan sel teks berbahaya saat menulis', function () {
    $csv = (new CsvWriter(';', false))->write([sheetRow(['=1+1', 'aman', -5])]);

    expect($csv)->toBe("'=1+1;aman;-5\r\n");
});

// ZIP ---------------------------------------------------------------------------------------------

it('ZIP dapat dibaca kembali: nama, isi, CRC, dan ukuran cocok', function () {
    $compressible = str_repeat('Laporan Operasional 317 Autowrap. ', 200);
    $random = random_bytes(512);

    $zip = new ZipWriter(CarbonImmutable::parse('2026-12-07 10:30:42', 'Asia/Jakarta'));
    $zip->addFile('a.txt', $compressible);
    $zip->addFile('folder/b.bin', $random);
    $zip->addFile('kosong.txt', '');
    $zip->addFile('unicode-é.txt', 'isi');

    $entries = ZipReader::inspect($zip->toString());

    expect(array_keys($entries))->toBe(['a.txt', 'folder/b.bin', 'kosong.txt', 'unicode-é.txt'])
        ->and($entries['a.txt']['contents'])->toBe($compressible)
        ->and($entries['a.txt']['method'])->toBe(8)
        ->and($entries['a.txt']['compressed'])->toBeLessThan(strlen($compressible) / 10)
        ->and($entries['folder/b.bin']['contents'])->toBe($random)
        ->and($entries['folder/b.bin']['method'])->toBe(0)
        ->and($entries['kosong.txt']['contents'])->toBe('')
        ->and($entries['kosong.txt']['size'])->toBe(0)
        ->and($entries['a.txt']['crc'])->toBe(crc32($compressible))
        ->and($entries['unicode-é.txt']['flags'] & 0x0800)->toBe(0x0800);
});

it('ZIP mencatat waktu ubah dalam format DOS', function () {
    $zip = new ZipWriter(CarbonImmutable::parse('2026-12-07 10:30:42', 'Asia/Jakarta'));
    $zip->addFile('a.txt', 'x');

    $entry = ZipReader::inspect($zip->toString())['a.txt'];

    expect(($entry['date'] >> 9) + 1980)->toBe(2026)
        ->and(($entry['date'] >> 5) & 0x0F)->toBe(12)
        ->and($entry['date'] & 0x1F)->toBe(7)
        ->and($entry['time'] >> 11)->toBe(10)
        ->and(($entry['time'] >> 5) & 0x3F)->toBe(30)
        ->and(($entry['time'] & 0x1F) * 2)->toBe(42);
});

it('ZIP menolak nama kosong dan nama ganda', function () {
    $zip = new ZipWriter(CarbonImmutable::now());
    $zip->addFile('a.txt', 'x');

    expect(fn () => $zip->addFile('a.txt', 'y'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $zip->addFile('', 'y'))->toThrow(InvalidArgumentException::class);
});

it('ZIP tanpa berkas tetap arsip yang sah dan kosong', function () {
    $bytes = (new ZipWriter(CarbonImmutable::now()))->toString();

    expect(strlen($bytes))->toBe(22)
        ->and(ZipReader::inspect($bytes))->toBe([]);
});

it('pembaca tes menolak ZIP yang CRC-nya rusak', function () {
    $zip = new ZipWriter(CarbonImmutable::now());
    // Data acak tidak termampatkan, jadi tersimpan apa adanya tepat setelah header lokal (30 byte) dan nama.
    $zip->addFile('a.txt', random_bytes(64));
    $bytes = $zip->toString();

    $position = 30 + strlen('a.txt');
    $bytes[$position] = chr(ord($bytes[$position]) ^ 0xFF);

    expect(fn () => ZipReader::inspect($bytes))->toThrow(RuntimeException::class);
});

// XLSX --------------------------------------------------------------------------------------------

it('XLSX berisi seluruh bagian wajib OOXML dan XML-nya berbentuk benar', function () {
    $xlsx = (new XlsxWriter)->write([sheetRow(['halo'])], CarbonImmutable::parse('2026-12-07 10:00:00'));

    $read = XlsxReader::read($xlsx);

    expect($read['parts'])->toBe([
        '[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml',
    ])
        ->and($read['sheets'])->toBe(['Laporan'])
        ->and($read['rows'])->toBe([['halo']])
        ->and($read['dimension'])->toBe('A1:A1');
});

it('XLSX menyimpan teks sebagai teks dan angka sebagai angka asli, termasuk baris kosong', function () {
    $rows = [
        sheetRow(['Nama usaha'], SheetRow::TITLE),
        new SheetRow,
        sheetRow(['Layanan', 'Mobil', 'Pendapatan (Rp)'], SheetRow::HEADER),
        sheetRow(['Poles Body', 3, 750000], SheetRow::BODY, [2]),
        sheetRow(['Total', 3, 15000000000], SheetRow::TOTAL, [2]),
        new SheetRow,
        sheetRow(['Catatan lama'], SheetRow::NOTE),
    ];

    $read = XlsxReader::read((new XlsxWriter)->write($rows, CarbonImmutable::now()));

    expect($read['rows'])->toBe([
        ['Nama usaha'],
        [],
        ['Layanan', 'Mobil', 'Pendapatan (Rp)'],
        ['Poles Body', 3, 750000],
        ['Total', 3, 15000000000],
        [],
        ['Catatan lama'],
    ])->and($read['dimension'])->toBe('A1:C7');
});

it('XLSX memberi format ribuan hanya pada kolom uang dan format umum pada angka lain', function () {
    $rows = [
        sheetRow(['Layanan', 'Mobil', 'Pendapatan (Rp)'], SheetRow::HEADER),
        sheetRow(['Poles Body', 3, 750000], SheetRow::BODY, [2]),
        sheetRow(['Total', 3, 750000], SheetRow::TOTAL, [2]),
    ];

    $formats = XlsxReader::read((new XlsxWriter)->write($rows, CarbonImmutable::now()))['formats'];

    // Nomor format 3 = "#,##0" bawaan Excel (tampil 750.000 pada Excel berbahasa Indonesia).
    expect($formats)->toBe(['B2' => 0, 'C2' => 3, 'B3' => 0, 'C3' => 3]);
});

it('XLSX menamai kolom melewati Z dengan benar', function () {
    $cells = array_map(static fn (int $i): string => 'k'.$i, range(0, 29));

    $read = XlsxReader::read((new XlsxWriter)->write([sheetRow($cells)], CarbonImmutable::now()));

    expect($read['rows'][0])->toBe($cells)
        ->and($read['dimension'])->toBe('A1:AD1')
        ->and($read['sheet_xml'])->toContain('r="Z1"')
        ->and($read['sheet_xml'])->toContain('r="AA1"')
        ->and($read['sheet_xml'])->toContain('r="AD1"');
});

it('XLSX meloloskan karakter khusus XML dan membuang karakter kendali terlarang', function () {
    $text = 'Poles & Wax <Premium> "Pro" \'x\' ñ — Rp1.250';
    $dirty = "A\x00B\x08C\x0BD\x1FE";

    $read = XlsxReader::read((new XlsxWriter)->write([sheetRow([$text, $dirty, '  spasi  '])], CarbonImmutable::now()));

    expect($read['rows'][0])->toBe([$text, 'ABCDE', '  spasi  ']);
});

it('XLSX tidak pernah menulis rumus walau teksnya berupa rumus', function () {
    $read = XlsxReader::read((new XlsxWriter)->write([sheetRow(['=SUM(A1:A9)', '@x'])], CarbonImmutable::now()));

    expect($read['rows'][0])->toBe(['=SUM(A1:A9)', '@x'])
        ->and($read['sheet_xml'])->not->toContain('<f>')
        ->and($read['sheet_xml'])->not->toContain('<f ');
});

it('XLSX membersihkan UTF-8 yang rusak', function () {
    $read = XlsxReader::read((new XlsxWriter)->write([sheetRow(["rusak\xFF\xFEakhir"])], CarbonImmutable::now()));

    expect(mb_check_encoding($read['rows'][0][0], 'UTF-8'))->toBeTrue()
        ->and($read['rows'][0][0])->toStartWith('rusak')->toEndWith('akhir');
});

it('XLSX dengan lembar kosong tetap sah', function () {
    $read = XlsxReader::read((new XlsxWriter)->write([], CarbonImmutable::now()));

    expect($read['rows'])->toBe([])
        ->and($read['dimension'])->toBe('A1:A1');
});
