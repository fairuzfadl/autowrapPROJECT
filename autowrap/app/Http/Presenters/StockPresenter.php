<?php

namespace App\Http\Presenters;

use App\Enums\StockMovementType;
use App\Models\Material;
use App\Models\StockMovement;
use App\Support\Quantity;

/**
 * Bentuk bahan dan jejak stok untuk layar S16 (Pemilik) dan daftar peringatan Kasir. Status "Menipis" dan "Minus" datang
 * dari Material (bilangan bulat satuan-per-seratus), bukan dari perbandingan float di tampilan.
 */
final class StockPresenter
{
    /**
     * @return array{
     *     id: int, name: string, unit: string, stock: string, min: string, stock_label: string, min_label: string,
     *     min_input: string, services: int, low: bool, negative: bool, status: string, status_label: string, shortfall: string|null
     * }
     */
    public static function row(Material $material): array
    {
        $negative = $material->isOverdrawn();
        $low = $material->isLowStock();
        $shortfall = $low ? Quantity::fromUnits(Quantity::units($material->min_stock) - Quantity::units($material->stock_qty)) : null;

        return [
            'id' => $material->id,
            'name' => $material->name,
            'unit' => $material->unit,
            'stock' => Quantity::display($material->stock_qty),
            'min' => Quantity::display($material->min_stock),
            'stock_label' => Quantity::withUnit($material->stock_qty, $material->unit),
            'min_label' => Quantity::withUnit($material->min_stock, $material->unit),
            'min_input' => self::plain($material->min_stock),
            'services' => (int) ($material->services_count ?? 0),
            'low' => $low,
            'negative' => $negative,
            'status' => $negative ? 'minus' : ($low ? 'menipis' : 'cukup'),
            'status_label' => $negative ? 'Minus' : ($low ? 'Menipis' : 'Cukup'),
            'shortfall' => $shortfall === null ? null : Quantity::withUnit($shortfall, $material->unit),
        ];
    }

    /**
     * @param  iterable<Material>  $materials
     * @return list<array<string, mixed>>
     */
    public static function rows(iterable $materials): array
    {
        $rows = [];

        foreach ($materials as $material) {
            $rows[] = self::row($material);
        }

        return $rows;
    }

    /**
     * Satu baris jejak stok. Jumlah bertanda (+ masuk dan dikembalikan, - dipakai) supaya arahnya terbaca tanpa warna.
     *
     * @return array{id: int, type: string, label: string, qty: string, time: string, by: string, note: string|null, reversed: bool}
     */
    public static function movement(StockMovement $movement, string $unit): array
    {
        $sign = $movement->type === StockMovementType::Keluar ? '-' : '+';

        return [
            'id' => $movement->id,
            'type' => $movement->type->value,
            'label' => $movement->type === StockMovementType::Keluar ? 'Dipakai' : $movement->type->label(),
            'qty' => $sign.Quantity::withUnit($movement->qty, $unit),
            'time' => LocalTime::dayShort($movement->created_at).', '.LocalTime::clock($movement->created_at),
            'by' => $movement->creator?->name ?? 'Sistem',
            'note' => $movement->note !== null && trim($movement->note) !== '' ? $movement->note : null,
            'reversed' => $movement->reversed_at !== null,
        ];
    }

    /**
     * Jumlah untuk diisi kembali ke kolom isian: tanpa pemisah ribuan, koma desimal ("1250", "2,5"). Bentuk tampilan
     * ("1.250") akan ditolak Quantity sebagai tiga desimal.
     */
    public static function plain(int|float|string|null $value): string
    {
        $units = abs(Quantity::units($value));
        $fraction = rtrim(sprintf('%02d', $units % 100), '0');

        return intdiv($units, 100).($fraction === '' ? '' : ','.$fraction);
    }
}
