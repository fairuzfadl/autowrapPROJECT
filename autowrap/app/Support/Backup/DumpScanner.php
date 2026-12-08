<?php

namespace App\Support\Backup;

/**
 * Memeriksa dump SQL mysqldump sambil dialirkan (T-411): menghitung tabel (`CREATE TABLE` di awal baris) dan
 * memastikan baris penutup "-- Dump completed on ..." ada sebagai baris terakhir. Dump yang terpotong tidak
 * memiliki baris itu, sehingga cadangan semacam itu ditolak sebelum dianggap berhasil atau dimuat ke basis data.
 *
 * Dipanggil per potongan: feed() berkali-kali lalu finish().
 */
final class DumpScanner
{
    private const TAIL_BYTES = 2048;

    private string $pendingLine = '';

    private string $tail = '';

    private int $tables = 0;

    private int $bytes = 0;

    private bool $finished = false;

    public function feed(string $chunk): void
    {
        $this->bytes += strlen($chunk);
        $this->tail = substr($this->tail.$chunk, -self::TAIL_BYTES);

        $buffer = $this->pendingLine.$chunk;
        $lastNewline = strrpos($buffer, "\n");

        if ($lastNewline === false) {
            $this->pendingLine = $buffer;

            return;
        }

        $this->tables += $this->countTables(substr($buffer, 0, $lastNewline + 1));
        $this->pendingLine = substr($buffer, $lastNewline + 1);
    }

    public function finish(): void
    {
        if (! $this->finished) {
            $this->tables += $this->countTables($this->pendingLine);
            $this->pendingLine = '';
            $this->finished = true;
        }
    }

    public function tables(): int
    {
        return $this->tables;
    }

    public function bytes(): int
    {
        return $this->bytes;
    }

    /**
     * Baris penutup mysqldump ada dan tidak ada isi lain sesudahnya.
     */
    public function completed(): bool
    {
        return preg_match('/^-- Dump completed on [^\r\n]*(?:\r?\n)*\s*\z/m', $this->tail) === 1;
    }

    private function countTables(string $text): int
    {
        return preg_match_all('/^CREATE TABLE /m', $text);
    }
}
