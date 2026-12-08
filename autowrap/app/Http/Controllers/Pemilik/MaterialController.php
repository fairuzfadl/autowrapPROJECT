<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Concerns\ReadsFormText;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Controllers\Controller;
use App\Http\Presenters\StockPresenter;
use App\Models\Material;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Services\MaterialService;
use App\Support\Quantity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S16 Stok (FR-18, FR-19.1, UC-15): daftar bahan, bahan baru, stok masuk, ubah nama, satuan, dan batas minimum, riwayat, dan
 * hapus bahan yang belum pernah dipakai. Saldo hanya berubah lewat InventoryService (stok masuk atau pemakaian pesanan).
 * Hanya Pemilik (rute dan Service); Kasir membaca daftar peringatan lewat StockAlertController.
 */
class MaterialController extends Controller
{
    use ReadsFormText;
    use RespondsToDomainFailures;

    /** Jejak stok yang ditampilkan di halaman bahan. */
    private const HISTORY_LIMIT = 25;

    public function __construct(
        private readonly MaterialService $materials,
        private readonly InventoryService $inventory,
    ) {}

    public function index(Request $request): View
    {
        $rows = StockPresenter::rows($this->materials->overview());
        $filter = $request->query('saring') === 'menipis' ? 'menipis' : 'semua';
        $low = array_values(array_filter($rows, fn (array $row): bool => $row['low']));

        return view('pemilik.stok.index', [
            'userName' => $request->user()->name,
            'rows' => $filter === 'menipis' ? $low : $rows,
            'filter' => $filter,
            'counts' => ['semua' => count($rows), 'menipis' => count($low)],
        ]);
    }

    public function show(Request $request, Material $material): View
    {
        $material->loadCount('services');
        $movements = $this->inventory->movements($material, self::HISTORY_LIMIT);

        return view('pemilik.stok.show', [
            'userName' => $request->user()->name,
            'material' => StockPresenter::row($material),
            'history' => $movements->map(fn (StockMovement $movement): array => StockPresenter::movement($movement, $material->unit))->all(),
            'historyLimit' => self::HISTORY_LIMIT,
            'historyFull' => $movements->count() >= self::HISTORY_LIMIT,
            'deletionBlock' => $this->materials->deletionBlock($material),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.stok'), function () use ($request): RedirectResponse {
            $material = $this->materials->create(
                $this->formText($request, ['name', 'unit', 'min_stock', 'initial_stock']),
                $request->user(),
            );

            return redirect()->route('pemilik.stok')
                ->with('ok', 'Bahan '.$material->name.' ditambahkan. Stok sekarang '.Quantity::withUnit($material->stock_qty, $material->unit).'.');
        });
    }

    public function update(Request $request, Material $material): RedirectResponse
    {
        return $this->guarded($this->showUrl($material, 'ubah-bahan'), function () use ($request, $material): RedirectResponse {
            $data = $this->formText($request, ['name', 'unit', 'min_stock']);

            // Batas minimum yang dikosongkan berarti 0 (tanpa peringatan), bukan "biarkan nilai lama".
            if (array_key_exists('min_stock', $data) && trim($data['min_stock']) === '') {
                $data['min_stock'] = '0';
            }

            $updated = $this->materials->update($material, $data, $request->user());

            return redirect($this->showUrl($updated))->with('ok', 'Bahan '.$updated->name.' diperbarui.');
        });
    }

    public function destroy(Request $request, Material $material): RedirectResponse
    {
        return $this->guarded($this->showUrl($material, 'hapus-bahan'), function () use ($request, $material): RedirectResponse {
            $this->materials->delete($material, $request->user());

            return redirect()->route('pemilik.stok')->with('ok', 'Bahan '.$material->name.' dihapus.');
        });
    }

    public function addStock(Request $request, Material $material): RedirectResponse
    {
        return $this->guarded($this->showUrl($material, 'stok-masuk'), function () use ($request, $material): RedirectResponse {
            $data = $this->formText($request, ['qty', 'note']);
            $movement = $this->inventory->addStock($material, $data['qty'] ?? '', $request->user(), ($data['note'] ?? '') === '' ? null : $data['note']);

            return redirect($this->showUrl($material))->with(
                'ok',
                'Stok '.$material->name.' bertambah '.Quantity::withUnit($movement->qty, $material->unit)
                    .'. Stok sekarang '.Quantity::withUnit($movement->material->stock_qty, $material->unit).'.',
            );
        });
    }

    private function showUrl(Material $material, ?string $fragment = null): string
    {
        return route('pemilik.stok.show', $material).($fragment === null ? '' : '#'.$fragment);
    }
}
