<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\Material;
use App\Models\Payment;
use App\Models\Service;
use App\Services\InvoiceService;
use App\Support\Rupiah;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S8 Laporan Operasional (T-407, FR-19.2, FR-20, FR-21, UC-16)
|--------------------------------------------------------------------------
|
| Hanya Pemilik. Senin 7 Des 2026 adalah hari tes. Matriks akses semua rute ada di RouteAccessTest; di sini isi halaman,
| pemilih periode, kasus periode kosong dan tidak sah, serta berkas unduhan.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW));
    Scenario::businessHours();
    $this->pemilik = Scenario::pemilik();
});

/** Pesanan dengan nota yang dilunasi pada $paidAt (null: nota terbit, belum dibayar). */
function penjualan(Service $service, int $price, string $start, ?string $paidAt, Stage $stage = Stage::Diambil): Booking
{
    $booking = Scenario::rawBookingAt($start, 60, ['service_id' => $service->id, 'price' => $price], $stage);
    $invoice = app(InvoiceService::class)->issueInvoice($booking, Scenario::kasir());

    if ($paidAt !== null) {
        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'method' => PaymentMethod::Tunai,
            'amount' => Rupiah::fromDecimal($invoice->total),
            'status' => PaymentStatus::Berhasil,
            'paid_at' => jakarta($paidAt),
        ]);
    }

    return $booking;
}

it('menolak tamu, Kasir, dan Teknisi dari laporan', function () {
    $this->get('/pemilik/laporan')->assertRedirect('/login');
    $this->actingAs(Scenario::kasir())->get('/pemilik/laporan')->assertForbidden();
    $this->actingAs(Scenario::teknisi())->get('/pemilik/laporan')->assertForbidden();
    $this->actingAs(Scenario::kasir())->get('/pemilik/laporan/unduh?format=csv')->assertForbidden();
});

it('menampilkan laporan harian hari ini: angka utama, grafik dengan tabel datanya, rincian layanan dan tahap', function () {
    $poles = Service::factory()->create(['name' => 'Poles Body']);
    $coating = Service::factory()->create(['name' => 'Coating Kaca']);
    penjualan($poles, 350000, '2026-12-07 09:00', '2026-12-07 08:10');
    penjualan($poles, 150000, '2026-12-07 10:00', '2026-12-07 08:20');
    penjualan($coating, 500000, '2026-12-07 11:00', '2026-12-07 08:25');
    penjualan($coating, 900000, '2026-12-05 09:00', '2026-12-05 12:00');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/laporan')->assertOk();

    $response->assertSee('<title>Laporan Operasional - 317 Autowrap</title>', false)
        ->assertSeeText('Laporan Operasional')
        ->assertSeeText('Total pendapatan')
        ->assertSeeText('Rp1.000.000')
        ->assertSeeText('Layanan terlaris')
        ->assertSeeText('Poles Body')
        ->assertSeeText('Pendapatan per hari')
        ->assertSeeText('Rincian per layanan')
        ->assertSeeText('Pesanan per tahap')
        ->assertSeeText('Cara menghitung')
        ->assertSee('aria-current="page"', false);

    // Grafik: gambar dengan teks alternatif berisi ringkasan, dan tabel datanya (A11Y-18).
    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//*[@role="img"][contains(@aria-label, "Total Rp")]')->length)->toBe(1)
        ->and($dom->query('//details//table/caption')->length)->toBe(1)
        ->and($dom->query('//details//table//th[@scope="col"]')->length)->toBe(3)
        ->and($dom->query('//ol[contains(@class, "report-bars")]/li')->length)->toBe(14);
});

it('menandai hari yang dipilih pada grafik dengan teks, bukan hanya warna', function () {
    penjualan(Service::factory()->create(), 350000, '2026-12-07 09:00', '2026-12-07 08:10');

    $dom = HttpScenario::dom($this->actingAs($this->pemilik)->get('/pemilik/laporan')->getContent());

    expect($dom->query('//details//tr[@aria-current="date"]')->length)->toBe(1)
        ->and($dom->query('//details//tr[@aria-current="date"]')->item(0)->textContent)->toContain('(dipilih)');
});

it('menampilkan laporan bulanan dengan pemilih bulan dan tahun', function () {
    $service = Service::factory()->create(['name' => 'Poles Body']);
    penjualan($service, 350000, '2026-12-03 09:00', '2026-12-03 12:00');
    penjualan($service, 450000, '2026-12-05 09:00', '2026-12-05 12:00');
    penjualan($service, 999000, '2026-11-20 09:00', '2026-11-20 12:00');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/laporan?periode=bulanan&bulan=12&tahun=2026')
        ->assertOk()
        ->assertSeeText('Rp800.000')
        ->assertDontSeeText('Rp999.000')
        ->assertSeeText('Bulan sebelumnya')
        ->assertSeeText('Bulan berikutnya');

    $dom = HttpScenario::dom($response->getContent());
    expect($dom->query('//select[@id="bulan"]/option[@selected]')->item(0)->textContent)->toBe('Desember')
        ->and($dom->query('//select[@id="tahun"]/option[@selected]')->item(0)->textContent)->toBe('2026')
        ->and($dom->query('//ol[contains(@class, "report-bars")]/li')->length)->toBe(62);
});

it('menaut tab, tombol sebelum dan berikutnya, serta unduhan ke periode yang sedang tampil', function () {
    penjualan(Service::factory()->create(), 350000, '2026-12-07 09:00', '2026-12-07 08:10');

    $response = $this->actingAs($this->pemilik)->get('/pemilik/laporan?tanggal=2026-12-07')->assertOk();
    $dom = HttpScenario::dom($response->getContent());

    $hrefs = collect($dom->query('//a/@href'))->map(fn ($node) => html_entity_decode($node->value))->all();

    expect($hrefs)->toContain(route('pemilik.laporan', ['periode' => 'harian', 'tanggal' => '2026-12-06']))
        ->and($hrefs)->toContain(route('pemilik.laporan', ['periode' => 'harian', 'tanggal' => '2026-12-08']))
        ->and($hrefs)->toContain(route('pemilik.laporan', ['periode' => 'bulanan', 'bulan' => '12', 'tahun' => '2026']))
        ->and($hrefs)->toContain(route('pemilik.laporan.unduh', ['periode' => 'harian', 'tanggal' => '2026-12-07', 'format' => 'xlsx']))
        ->and($hrefs)->toContain(route('pemilik.laporan.unduh', ['periode' => 'harian', 'tanggal' => '2026-12-07', 'format' => 'csv']));
});

it('menampilkan kalimat periode kosong dan mematikan unduhan dengan alasan yang terbaca', function () {
    $response = $this->actingAs($this->pemilik)->get('/pemilik/laporan?tanggal=2026-12-02')
        ->assertOk()
        ->assertSeeText('Belum ada transaksi pada periode ini.')
        ->assertSeeText('Tidak ada data pada periode ini, jadi belum ada yang bisa diunduh.')
        ->assertDontSeeText('Total pendapatan');

    $dom = HttpScenario::dom($response->getContent());
    $buttons = $dom->query('//button[@disabled][@aria-describedby="alasan-unduh"]');

    expect($buttons->length)->toBe(2)
        ->and($dom->query('//a[contains(@href, "/unduh")]')->length)->toBe(0)
        ->and($dom->query('//p[@id="alasan-unduh"]')->length)->toBe(1);
});

it('memberi tahu periode yang tidak sah dan menampilkan periode berjalan sebagai gantinya', function () {
    penjualan(Service::factory()->create(), 350000, '2026-12-07 09:00', '2026-12-07 08:10');

    $this->actingAs($this->pemilik)->get('/pemilik/laporan?periode=harian&tanggal=bukan-tanggal')
        ->assertOk()
        ->assertSeeText('Laporan tidak bisa ditampilkan sesuai permintaan')
        ->assertSeeText('Yang tampil sekarang adalah laporan hari ini.')
        ->assertSeeText('Rp350.000');

    $this->actingAs($this->pemilik)->get('/pemilik/laporan?periode=bulanan&bulan=13&tahun=2026')
        ->assertOk()
        ->assertSeeText('Yang tampil sekarang adalah laporan bulan ini.');

    $this->actingAs($this->pemilik)->get('/pemilik/laporan?tanggal[]=2026-12-07')
        ->assertOk();
});

it('memuat peringatan stok dengan tautan ke bahan, atau kalimat bila semua bahan cukup', function () {
    $this->actingAs($this->pemilik)->get('/pemilik/laporan')
        ->assertOk()
        ->assertSeeText('Tidak ada bahan di bawah batas minimum.');

    $material = Material::factory()->create(['name' => 'Cairan Coating', 'unit' => 'ml', 'stock_qty' => '120.00', 'min_stock' => '500.00']);

    $response = $this->actingAs($this->pemilik)->get('/pemilik/laporan')
        ->assertOk()
        ->assertSeeText('Cairan Coating')
        ->assertSeeText('Stok menipis, 120 ml dari batas minimum 500 ml')
        ->assertSee(route('pemilik.stok.show', $material, false), false);

    expect($response->getContent())->toContain(route('pemilik.stok', [], false));
});

it('mengunduh Excel dan CSV dengan jenis berkas, nama, dan isi yang sama dengan laporan di layar', function () {
    $service = Service::factory()->create(['name' => 'Poles Body']);
    penjualan($service, 350000, '2026-12-07 09:00', '2026-12-07 08:10');

    $xlsx = $this->actingAs($this->pemilik)->get('/pemilik/laporan/unduh?periode=harian&tanggal=2026-12-07&format=xlsx')->assertOk();
    $csv = $this->actingAs($this->pemilik)->get('/pemilik/laporan/unduh?periode=harian&tanggal=2026-12-07&format=csv')->assertOk();

    expect($xlsx->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
        ->and($xlsx->headers->get('Content-Disposition'))->toContain('attachment')->toContain('laporan-harian-2026-12-07.xlsx')
        ->and(substr($xlsx->getContent(), 0, 2))->toBe('PK')
        ->and($csv->headers->get('Content-Type'))->toStartWith('text/csv')
        ->and($csv->headers->get('Content-Disposition'))->toContain('attachment')->toContain('laporan-harian-2026-12-07.csv')
        ->and($csv->getContent())->toContain('Poles Body')->toContain('350000');

    $monthly = $this->actingAs($this->pemilik)->get('/pemilik/laporan/unduh?periode=bulanan&bulan=12&tahun=2026&format=csv')->assertOk();
    expect($monthly->headers->get('Content-Disposition'))->toContain('laporan-bulanan-2026-12.csv');
});

it('mengembalikan unduhan dengan format atau periode yang tidak sah ke halaman laporan beserta alasannya', function () {
    $this->actingAs($this->pemilik)->get('/pemilik/laporan/unduh?periode=harian&tanggal=2026-12-07&format=pdf')
        ->assertRedirect('/pemilik/laporan?periode=harian&tanggal=2026-12-07')
        ->assertSessionHasErrors(['format' => 'Pilih format unduhan: Excel (xlsx) atau CSV (csv).']);

    $this->actingAs($this->pemilik)->get('/pemilik/laporan/unduh?format=csv&tanggal=2026-99-99')
        ->assertRedirect()
        ->assertSessionHasErrors('date');

    $this->actingAs($this->pemilik)->get('/pemilik/laporan/unduh')->assertRedirect()->assertSessionHasErrors('format');
});

it('menampilkan alasan unduhan yang ditolak di halaman laporan', function () {
    $this->actingAs($this->pemilik)->followingRedirects()
        ->get('/pemilik/laporan/unduh?periode=harian&tanggal=2026-12-07&format=pdf')
        ->assertOk()
        ->assertSeeText('Pilih format unduhan: Excel (xlsx) atau CSV (csv).');
});
