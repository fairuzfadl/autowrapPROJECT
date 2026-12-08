<?php

namespace App\Services\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Memasang atribut hasil hitung (jumlah, penanda, alasan blokir) pada model untuk layar daftar, tanpa menandainya
 * "kotor": save()/update() pada model itu tidak akan mencoba menulis kolom yang tidak ada.
 */
trait AttachesComputedAttributes
{
    protected function attachComputed(Model $model, string $attribute, mixed $value, ?string $cast = null): void
    {
        $model->setAttribute($attribute, $value);
        $model->syncOriginalAttribute($attribute);

        if ($cast !== null) {
            $model->mergeCasts([$attribute => $cast]);
        }
    }
}
