<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

enum Role: string
{
    use HasValues;

    case Pemilik = 'pemilik';
    case Kasir = 'kasir';
    case Teknisi = 'teknisi';

    public function label(): string
    {
        return match ($this) {
            self::Pemilik => 'Pemilik',
            self::Kasir => 'Kasir',
            self::Teknisi => 'Teknisi',
        };
    }

    /**
     * Halaman awal setelah login (SDD 3.8 homeFor).
     */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Kasir => '/kasir/antrean',
            self::Teknisi => '/teknisi/tugas',
            self::Pemilik => '/pemilik/laporan',
        };
    }
}
