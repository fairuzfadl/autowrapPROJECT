<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Concerns\ReadsFormText;
use App\Http\Controllers\Concerns\RespondsToDomainFailures;
use App\Http\Controllers\Controller;
use App\Http\Presenters\LocalTime;
use App\Http\Presenters\SettingsPresenter;
use App\Models\Holiday;
use App\Models\WorkArea;
use App\Services\BusinessSettingsService;
use App\Services\WorkAreaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S19 Pengaturan (SRS 2.6, FR-02.3, FR-23.4): profil usaha, jam buka dan hari tutup, tanggal libur, dan area kerja dalam satu
 * halaman. Tiap bagian punya formulir dan rute sendiri. Aturan pesanan mendatang (jam, hari tutup, libur, area) dijaga Service;
 * pesannya (sukses, galat isian, atau penolakan aturan) tampil di atas halaman, jadi semua pengalihan kembali ke halaman tanpa
 * #bagian. Panjang slot tetap 30 menit dan hanya ditampilkan. Hanya Pemilik.
 */
class SettingsController extends Controller
{
    use ReadsFormText;
    use RespondsToDomainFailures;

    public function __construct(
        private readonly BusinessSettingsService $settings,
        private readonly WorkAreaService $areas,
    ) {}

    public function show(Request $request): View
    {
        return view('pemilik.pengaturan', [
            'userName' => $request->user()->name,
            'settings' => $this->settings->current(),
            'timeOptions' => SettingsPresenter::timeOptions(),
            'weekdays' => SettingsPresenter::weekdays(),
            'holidays' => $this->settings->holidays()->map(SettingsPresenter::holiday(...))->all(),
            'areas' => $this->areas->list()->map(SettingsPresenter::area(...))->all(),
            'today' => LocalTime::now()->toDateString(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.pengaturan'), function () use ($request): RedirectResponse {
            $this->settings->update($this->formText($request, ['business_name', 'address', 'map_url', 'whatsapp']), $request->user());

            return redirect()->route('pemilik.pengaturan')->with('ok', 'Profil usaha disimpan.');
        });
    }

    public function updateHours(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.pengaturan'), function () use ($request): RedirectResponse {
            $data = $this->formText($request, ['open_time', 'close_time', 'max_advance_days']);
            $data['closed_weekdays'] = $this->closedWeekdays($request);

            $this->settings->update($data, $request->user());

            return redirect()->route('pemilik.pengaturan')->with('ok', 'Jam buka dan hari tutup disimpan. Berlaku untuk pemesanan berikutnya.');
        });
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.pengaturan'), function () use ($request): RedirectResponse {
            $data = $this->formText($request, ['date', 'note']);
            $note = trim($data['note'] ?? '');
            $holiday = $this->settings->addHoliday($data['date'] ?? '', $note === '' ? null : $note, $request->user());

            return redirect()->route('pemilik.pengaturan')
                ->with('ok', 'Libur '.SettingsPresenter::holiday($holiday)['label'].' ditambahkan. Pemesanan pada tanggal itu ditutup.');
        });
    }

    public function destroyHoliday(Request $request, Holiday $holiday): RedirectResponse
    {
        $label = SettingsPresenter::holiday($holiday)['label'];
        $this->settings->removeHoliday($holiday, $request->user());

        return redirect()->route('pemilik.pengaturan')->with('ok', 'Libur '.$label.' dihapus. Tanggal itu buka lagi untuk pemesanan.');
    }

    public function storeArea(Request $request): RedirectResponse
    {
        return $this->guarded(route('pemilik.pengaturan'), function () use ($request): RedirectResponse {
            $area = $this->areas->create($this->singleText($request->input('name')), $request->user());

            return redirect()->route('pemilik.pengaturan')->with('ok', 'Area '.$area->name.' ditambahkan dan langsung dipakai untuk pesanan baru.');
        });
    }

    public function renameArea(Request $request, WorkArea $area): RedirectResponse
    {
        return $this->guarded(route('pemilik.pengaturan'), function () use ($request, $area): RedirectResponse {
            $updated = $this->areas->rename($area, $this->singleText($request->input('name')), $request->user());

            return redirect()->route('pemilik.pengaturan')->with('ok', 'Nama area diganti menjadi '.$updated->name.'.');
        });
    }

    public function toggleArea(Request $request, WorkArea $area): RedirectResponse
    {
        // Hanya "1" atau "0": isian kosong atau hilang tidak boleh dibaca sebagai "nonaktifkan".
        $active = match ($request->input('is_active')) {
            '1', 1, true => true,
            '0', 0, false => false,
            default => null,
        };

        if ($active === null) {
            return redirect()->route('pemilik.pengaturan')->with('error', 'Pilih status area: aktif atau nonaktif.');
        }

        return $this->guarded(route('pemilik.pengaturan'), function () use ($request, $area, $active): RedirectResponse {
            $updated = $this->areas->setActive($area, $active, $request->user());

            return redirect()->route('pemilik.pengaturan')->with('ok', $active
                ? 'Area '.$updated->name.' aktif lagi dan dipakai untuk pesanan baru.'
                : 'Area '.$updated->name.' dinonaktifkan. Pesanan baru tidak ditempatkan di area ini.');
        });
    }

    /**
     * Hari tutup dari kotak centang: kosong berarti tidak ada hari tutup (kotak yang tidak dicentang tidak terkirim).
     *
     * @return list<string>
     */
    private function closedWeekdays(Request $request): array
    {
        $submitted = $request->input('closed_weekdays');

        return array_values(array_filter(
            array_map($this->singleText(...), is_array($submitted) ? $submitted : []),
            fn (string $day): bool => $day !== '',
        ));
    }
}
