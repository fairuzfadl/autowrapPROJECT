<?php

namespace App\Http\Controllers;

use App\Http\Presenters\CustomerPresenter;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * S13 Pelanggan (FR-14, UC-11): cari, profil dengan kendaraan dan riwayat, dan penghapusan data pribadi (NFR-07).
 * Kasir dan Pemilik melihat; hanya Pemilik yang menghapus data pribadi (dijaga rute dan CustomerService).
 */
class CustomerController extends Controller
{
    private const LIMIT = 25;

    private const TERM_MAX_LENGTH = 100;

    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request): View
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, self::TERM_MAX_LENGTH);
        $found = $this->customers->search($term, self::LIMIT);

        return view('staff.pelanggan.index', [
            'role' => $request->user()->role->value,
            'userName' => $request->user()->name,
            'term' => $term,
            'rows' => $found->map(CustomerPresenter::listRow(...))->all(),
            'limit' => self::LIMIT,
            'limited' => $found->count() >= self::LIMIT,
        ]);
    }

    public function show(Request $request, Customer $customer): View
    {
        $role = $request->user()->role;
        $profile = CustomerPresenter::profile($this->customers->profile($customer), $role);

        return view('staff.pelanggan.show', [
            'role' => $role->value,
            'userName' => $request->user()->name,
            'profile' => $profile,
            'canAnonymize' => $role->value === 'pemilik' && ! $profile['anonymized'],
        ]);
    }

    /**
     * Tidak dapat dibatalkan (CustomerService::anonymize). Pelanggan yang sudah dianonimkan dibiarkan tanpa galat.
     */
    public function anonymize(Request $request, Customer $customer): RedirectResponse
    {
        $this->customers->anonymize($customer, $request->user());

        return redirect()
            ->route('pelanggan.index')
            ->with('ok', 'Data pribadi pelanggan sudah dihapus. Pesanan, nota, dan pembayaran tetap tercatat.');
    }
}
