<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token tautan khusus harus dicocokkan persis, termasuk huruf besar/kecil.
 *
 * Kolom `bookings.tracking_token` dan `invoices.public_token` semula memakai kolasi bawaan
 * utf8mb4_unicode_ci (tidak peka huruf), sehingga `/status/ABC` cocok dengan token `abc`. Token
 * dibuat dari base64 URL-safe yang peka huruf, jadi kolasi biner (utf8mb4_bin) menjaga seluruh
 * entropinya dan menolak tebakan yang hanya berbeda huruf besar/kecil.
 *
 * Indeks UNIQUE tetap ada (MySQL membangunnya ulang bersama kolom).
 */
return new class extends Migration
{
    private const TOKEN_COLUMNS = [
        'bookings' => 'tracking_token',
        'invoices' => 'public_token',
    ];

    public function up(): void
    {
        foreach (self::TOKEN_COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->char($column, 32)->collation('utf8mb4_bin')->change();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TOKEN_COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->char($column, 32)->collation('utf8mb4_unicode_ci')->change();
            });
        }
    }
};
