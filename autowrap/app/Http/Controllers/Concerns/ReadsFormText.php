<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Mengambil isian formulir sebagai teks untuk Service yang memvalidasi sendiri (layar S16 s.d. S19). Isian yang dikirim
 * sebagai larik (`name[]=x`, URL buatan) atau kosong diubah menjadi "" agar Service menolaknya dengan pesan galat biasa,
 * bukan TypeError (500) pada parameter bertipe skalar.
 */
trait ReadsFormText
{
    /**
     * Hanya kunci yang dikirim; Service memeriksa kunci yang ada saja pada pembaruan sebagian.
     *
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    protected function formText(Request $request, array $keys): array
    {
        $data = [];

        foreach ($keys as $key) {
            if ($request->exists($key)) {
                $data[$key] = $this->singleText($request->input($key));
            }
        }

        return $data;
    }

    protected function singleText(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
