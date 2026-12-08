<?php

namespace App\Support\Reports;

use App\Enums\ReportFormat;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Berkas unduhan hasil ReportExporter: nama, jenis isi, dan isi biner. Controller cukup menjawab
 * `response($file->contents, 200, $file->headers())`.
 */
final readonly class ExportFile
{
    public function __construct(
        public string $filename,
        public string $mimeType,
        public string $contents,
        public ReportFormat $format,
    ) {}

    public function size(): int
    {
        return strlen($this->contents);
    }

    /**
     * Header HTTP unduhan. Laporan khusus Pemilik, jadi tidak boleh tersimpan di cache bersama.
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [
            'Content-Type' => $this->mimeType,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->filename),
            'Cache-Control' => 'private, no-store',
        ];
    }
}
