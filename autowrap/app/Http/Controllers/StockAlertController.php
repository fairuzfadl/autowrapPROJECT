<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Presenters\StockPresenter;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daftar bahan di bawah batas minimum untuk Kasir (FR-19.2), hanya dibaca: Kasir tidak menambah stok atau mengubah bahan.
 * Pemilik punya S16 yang lengkap, jadi tautan lama ke daftar ini dialihkan ke sana.
 */
class StockAlertController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->role === Role::Pemilik) {
            return redirect()->route('pemilik.stok', ['saring' => 'menipis']);
        }

        return view('kasir.stok', [
            'userName' => $user->name,
            'rows' => StockPresenter::rows($this->inventory->lowStockList()),
        ]);
    }
}
