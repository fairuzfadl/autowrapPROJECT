<?php

namespace App\Http\Presenters;

/**
 * Pencarian dan filter daftar S14 yang ikut di URL (`q`, `status`) dan disalin ke formulir keluhan (`q`, `saring`),
 * supaya Kasir kembali ke daftar yang sama, tepat di garansi yang baru diubah. Kolom salinan bernama `saring` karena
 * `status` di formulir ubah keluhan adalah status penanganan.
 */
final class WarrantyListState
{
    public const TERM_MAX_LENGTH = 100;

    public const STATUSES = ['aktif', 'kedaluwarsa'];

    public static function term(mixed $value): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, self::TERM_MAX_LENGTH) : '';
    }

    public static function status(mixed $value): ?string
    {
        return is_string($value) && in_array($value, self::STATUSES, true) ? $value : null;
    }

    public static function url(mixed $term, mixed $status, int $warrantyId = 0): string
    {
        $query = array_filter(['q' => self::term($term), 'status' => self::status($status)]);

        return route('garansi.index', $query).($warrantyId > 0 ? '#garansi-'.$warrantyId : '');
    }
}
