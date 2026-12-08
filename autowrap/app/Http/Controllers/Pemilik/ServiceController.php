<?php

namespace App\Http\Controllers\Pemilik;

use App\Enums\CarSize;
use App\Http\Controllers\Concerns\ReadsFormText;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Controllers\Controller;
use App\Http\Presenters\ServicePresenter;
use App\Models\Material;
use App\Models\Service;
use App\Services\MaterialService;
use App\Services\ServiceCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * S17 Layanan dan harga (FR-11, UC-14): daftar, layanan baru, ubah (nama, durasi, harga per ukuran, garansi, pengingat, takaran
 * bahan), dan aktif atau nonaktif. Layanan tidak dihapus: pesanan lama tetap menunjuk ke layanannya. Hanya Pemilik.
 */
class ServiceController extends Controller
{
    use ReadsFormText;
    use RespondsToDomainFailures;

    public function __construct(
        private readonly ServiceCatalogService $catalog,
        private readonly MaterialService $materials,
    ) {}

    public function index(Request $request): View
    {
        return view('pemilik.layanan.index', [
            'userName' => $request->user()->name,
            'rows' => $this->catalog->list()->map(ServicePresenter::row(...))->all(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Service $service): View
    {
        return $this->form($request, $service->load(['prices', 'materials']));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.layanan.create'), function () use ($request): RedirectResponse {
            $service = $this->save(fn (array $data) => $this->catalog->create($data, $request->user()), $request);

            return redirect()->route('pemilik.layanan')->with('ok', 'Layanan '.$service->name.' ditambahkan. Layanan ini berlaku untuk pesanan baru.');
        });
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        return $this->guarded(route('pemilik.layanan.edit', $service), function () use ($request, $service): RedirectResponse {
            $updated = $this->save(fn (array $data) => $this->catalog->update($service, $data, $request->user()), $request);

            return redirect()->route('pemilik.layanan')->with('ok', 'Layanan '.$updated->name.' diperbarui. Perubahan berlaku untuk pesanan baru.');
        });
    }

    public function toggle(Request $request, Service $service): RedirectResponse
    {
        // Hanya "1" atau "0": filter_var membaca isian kosong atau hilang sebagai false, yaitu menonaktifkan layanan tanpa diminta.
        $active = match ($request->input('is_active')) {
            '1', 1, true => true,
            '0', 0, false => false,
            default => null,
        };

        if ($active === null) {
            return redirect()->route('pemilik.layanan')->with('error', 'Pilih status layanan: aktif atau nonaktif.');
        }

        $updated = $this->catalog->setActive($service, $active, $request->user());

        return redirect()->route('pemilik.layanan')->with('ok', $active
            ? 'Layanan '.$updated->name.' aktif lagi dan tampil di pemesanan baru.'
            : 'Layanan '.$updated->name.' dinonaktifkan. Layanan ini tidak tampil di pemesanan baru, pesanan yang ada tidak berubah.');
    }

    private function form(Request $request, ?Service $service): View
    {
        $values = ServicePresenter::form($service);

        return view('pemilik.layanan.form', [
            'userName' => $request->user()->name,
            'service' => $service === null ? null : ServicePresenter::row($service),
            'values' => $values,
            'durations' => ServicePresenter::durationOptions((int) old('duration_minutes', $values['minutes'])),
            'sizes' => array_map(fn (CarSize $size): array => ['key' => $size->value, 'label' => $size->label()], CarSize::cases()),
            'materialOptions' => $this->materials->overview()
                ->mapWithKeys(fn (Material $material): array => [$material->id => $material->name.' ('.$material->unit.')'])
                ->all(),
        ]);
    }

    /**
     * Susun isian formulir menjadi data Service, lalu simpan lewat $persist. Baris takaran yang kosong seluruhnya dibuang
     * (satu baris kosong selalu ada di formulir tanpa JS); galat Service menyebut baris menurut urutan setelah dibuang,
     * jadi kuncinya dikembalikan ke nomor baris yang dikirim agar galat muncul di baris yang benar.
     *
     * @param  callable(array<string, mixed>): Service  $persist
     */
    private function save(callable $persist, Request $request): Service
    {
        $data = $this->formText($request, ['name', 'duration_minutes', 'warranty_days', 'reminder_interval_days']);
        $prices = $request->input('prices');
        $data['prices'] = [];

        foreach (CarSize::cases() as $size) {
            $data['prices'][$size->value] = $this->singleText(is_array($prices) ? ($prices[$size->value] ?? null) : null);
        }

        if ($request->exists('is_active')) {
            $data['is_active'] = $this->singleText($request->input('is_active'));
        }

        [$data['materials'], $origins] = $this->materialLines($request);

        try {
            return $persist($data);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages($this->restoreRowKeys($e->errors(), $origins));
        }
    }

    /**
     * @return array{0: list<array{material_id: string, qty: string}>, 1: list<int|string>} baris tidak kosong dan nomor aslinya
     */
    private function materialLines(Request $request): array
    {
        $lines = [];
        $origins = [];
        $submitted = $request->input('materials');

        foreach (is_array($submitted) ? $submitted : [] as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $line = [
                'material_id' => $this->singleText($row['material_id'] ?? null),
                'qty' => $this->singleText($row['qty'] ?? null),
            ];

            if (trim($line['material_id']) === '' && trim($line['qty']) === '') {
                continue;
            }

            $lines[] = $line;
            $origins[] = $index;
        }

        return [$lines, $origins];
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  list<int|string>  $origins
     * @return array<string, list<string>>
     */
    private function restoreRowKeys(array $errors, array $origins): array
    {
        $restored = [];

        foreach ($errors as $key => $messages) {
            if (preg_match('/^materials\.(\d+)\.(.+)$/', $key, $match) === 1 && isset($origins[(int) $match[1]])) {
                $key = 'materials.'.$origins[(int) $match[1]].'.'.$match[2];
            }

            $restored[$key] = $messages;
        }

        return $restored;
    }
}
