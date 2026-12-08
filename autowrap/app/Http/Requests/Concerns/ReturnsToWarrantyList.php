<?php

namespace App\Http\Requests\Concerns;

use App\Http\Presenters\WarrantyListState;

/**
 * Formulir keluhan S14 membawa pencarian dan filter daftar (`q`, `saring`) dan garansi yang sedang dibuka (`_garansi`).
 * Disimpan atau ditolak, Kasir kembali ke daftar yang sama dan garansi yang sama, bukan ke awal halaman.
 */
trait ReturnsToWarrantyList
{
    public function listUrl(int $warrantyId): string
    {
        return WarrantyListState::url($this->input('q'), $this->input('saring'), $warrantyId);
    }

    protected function getRedirectUrl(): string
    {
        return $this->listUrl((int) $this->input('_garansi'));
    }
}
