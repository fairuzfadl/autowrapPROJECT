<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pasangan kunci-nilai pengaturan usaha. Baca lewat App\Support\BusinessSettings (cached).
 */
class BusinessSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];
}
