<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Services\BookingService;
use App\Services\QueueService;
use App\Support\BusinessSettings;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S4 Status pengerjaan untuk pelanggan (T-207 sisi publik, FR-08, UC-04)
|--------------------------------------------------------------------------
|
| Tanpa login: akses hanya dengan tracking_token. Yang tampil hanya data aman untuk pelanggan.
|
*/

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 08.30
    Scenario::businessHours();
    Scenario::area('A1');
    $this->service = Scenario::service(60, '250000.00');
    $this->booking = Scenario::booking($this->service, '2026-12-07 10:00'); // online, dibuat 08.30
    $this->plate = $this->booking->vehicle->plate_number;
    $this->status = '/status/'.$this->booking->tracking_token;
    $this->kasir = Scenario::kasir();
});

// --- Halaman ---------------------------------------------------------------------------------------------------

it('menampilkan status kepada tamu tanpa masuk: plat, layanan, perkiraan selesai, dan tahap', function () {
    $this->get($this->status)
        ->assertOk()
        ->assertSee('<title>Status pengerjaan - 317 Autowrap</title>', false)
        ->assertSee($this->plate)
        ->assertSee($this->service->name)
        ->assertSee('Perkiraan selesai')
        ->assertSee('11.00')
        ->assertSee('Sen, 7 Des 2026')
        ->assertSee('Tahap pengerjaan')
        ->assertSee('Foto akan muncul setelah teknisi mengunggahnya.');
});

it('menampilkan kelima tahap berurutan dengan tahap berjalan bertuliskan keterangan, bukan warna saja', function () {
    $this->get($this->status)
        ->assertSeeInOrder(['Menunggu', 'Dikerjakan', 'Pemeriksaan akhir (QC)', 'Selesai', 'Diambil'])
        ->assertSee('aria-current="step"', false)
        ->assertSee('Sedang berlangsung')
        ->assertSee('(belum dimulai)');
});

it('tahap maju terlihat: yang lewat berjam, yang berjalan bertanda, Selesai berarti siap diambil', function () {
    $queue = app(QueueService::class);
    $queue->advanceStage($this->booking, $this->kasir);

    $this->get($this->status)
        ->assertSee('(sudah lewat)')
        ->assertSee('Pukul 08.30')
        ->assertSee('Sedang berlangsung')
        ->assertDontSee('Siap diambil');

    $queue->advanceStage($this->booking->fresh(), $this->kasir);
    $queue->advanceStage($this->booking->fresh(), $this->kasir);

    $this->get($this->status)->assertSee('Siap diambil');
});

it('tidak membocorkan data staf atau pelanggan lain: WhatsApp, nama, teknisi, harga, pelaku riwayat', function () {
    $teknisi = Scenario::teknisi(['name' => 'Agus Rahasia', 'email' => 'agus.rahasia@autowrap.test']);
    $kasir = Scenario::kasir();
    $kasir->update(['name' => 'Kasir Rahasia']);
    app(QueueService::class)->assignTechnician($this->booking, $teknisi->id, $kasir);
    app(QueueService::class)->advanceStage($this->booking->fresh(), $kasir);
    HttpScenario::photo($this->booking->fresh(), PhotoType::Sebelum);

    $page = $this->get($this->status)->assertOk();
    $data = $this->getJson($this->status.'/data')->assertOk();

    foreach ([$page->getContent(), $data->getContent()] as $content) {
        expect($content)
            ->not->toContain($this->booking->customer->whatsapp)
            ->not->toContain($this->booking->customer->name)
            ->not->toContain('Agus Rahasia')
            ->not->toContain('agus.rahasia')
            ->not->toContain('Kasir Rahasia')
            ->not->toContain('250.000')
            ->not->toContain('booking-photos');
    }
});

it('tidak boleh diindeks, tidak membocorkan Referer, dan tidak disimpan cache', function () {
    foreach ([$this->get($this->status), $this->getJson($this->status.'/data'), $this->get('/status/token-palsu')] as $response) {
        expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
    }
});

it('memberi tahu pelanggan bila pengerjaan melewati perkiraan, hanya selama masih berjalan', function () {
    $this->travelTo(jakarta('2026-12-07 10:30:00'));
    $this->get($this->status)->assertDontSee('Pengerjaan melewati perkiraan.');

    $this->travelTo(jakarta('2026-12-07 11:05:00'));
    $this->get($this->status)->assertSee('Pengerjaan melewati perkiraan. Kasir akan menghubungi Anda.');

    $this->booking->update(['stage' => Stage::Selesai]);
    $this->get($this->status)->assertDontSee('Pengerjaan melewati perkiraan.');
});

it('pesanan dibatalkan: pesan pembatalan tanpa linimasa, tanpa alasan internal, dengan WhatsApp usaha', function () {
    app(BusinessSettings::class)->set('whatsapp', '6281234500000');
    app(BookingService::class)->cancel($this->booking, 'Pelanggan tidak datang', $this->kasir);

    $this->get($this->status)
        ->assertOk()
        ->assertSee($this->plate)
        ->assertSee('Pesanan ini dibatalkan')
        ->assertSee('href="https://wa.me/6281234500000"', false)
        ->assertDontSee('Perkiraan selesai')
        ->assertDontSee('Tahap pengerjaan')
        ->assertDontSee('Pelanggan tidak datang');
});

it('pesanan dibatalkan tanpa nomor WhatsApp usaha tetap memberi arahan', function () {
    app(BookingService::class)->cancel($this->booking, 'Pelanggan tidak datang', $this->kasir);

    $this->get($this->status)
        ->assertSee('Pesanan ini dibatalkan')
        ->assertSee('Hubungi kasir bila ingin menjadwalkan ulang.')
        ->assertDontSee('wa.me');
});

// --- Foto ------------------------------------------------------------------------------------------------------

it('foto tampil lewat rute berbasis token, bukan rute staf, dengan teks alternatif bermakna', function () {
    $before = HttpScenario::photo($this->booking, PhotoType::Sebelum);
    $after = HttpScenario::photo($this->booking, PhotoType::Sesudah);
    $token = $this->booking->tracking_token;

    $this->get($this->status)
        ->assertSee('src="'.route('status.foto', [$token, $before->id]).'"', false)
        ->assertSee('src="'.route('status.foto', [$token, $after->id]).'"', false)
        ->assertSee('alt="Foto sebelum pengerjaan mobil '.$this->plate.'"', false)
        ->assertSee('alt="Foto sesudah pengerjaan mobil '.$this->plate.'"', false)
        ->assertDontSee('/photos/', false)
        ->assertDontSee('Foto akan muncul setelah teknisi mengunggahnya.');
});

it('melayani foto pesanan ini sebagai JPEG privat, tanpa login', function () {
    $photo = HttpScenario::photo($this->booking);

    $response = $this->get(route('status.foto', [$this->booking->tracking_token, $photo->id], false))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(substr($response->streamedContent(), 0, 3))->toBe("\xFF\xD8\xFF");
});

it('foto pesanan lain dengan token ini dijawab 404, begitu juga token palsu dan id bukan angka', function () {
    $other = Scenario::booking($this->service, '2026-12-07 12:00');
    $foreign = HttpScenario::photo($other);
    $own = HttpScenario::photo($this->booking);
    $token = $this->booking->tracking_token;

    $this->get(route('status.foto', [$token, $foreign->id], false))->assertNotFound();
    $this->get(route('status.foto', ['token-palsu', $own->id], false))->assertNotFound();
    $this->get('/status/'.$token.'/foto/abc')->assertNotFound();
    $this->get(route('status.foto', [$token, 999999], false))->assertNotFound();
});

// --- Polling 30 detik --------------------------------------------------------------------------------------------

it('GET /status/{token}/data mengirim pecahan isi dan label tahap', function () {
    $this->getJson($this->status.'/data')
        ->assertOk()
        ->assertJsonStructure(['updated_at', 'hash', 'stage_label', 'html'])
        ->assertJsonPath('updated_at', '08.30')
        ->assertJsonPath('stage_label', 'Menunggu')
        ->assertJsonPath('html', fn (string $html): bool => str_contains($html, $this->plate) && ! str_contains($html, '<html'));
});

it('hash polling pertama sama dengan hash halaman, tidak berubah karena jam saja', function () {
    $pageHash = $this->get($this->status)->viewData('hash');
    $first = $this->getJson($this->status.'/data')->json('hash');

    $this->travelTo(jakarta('2026-12-07 08:31:00'));

    expect($pageHash)->toBeString()->not->toBe('')->toBe($first)
        ->and($this->getJson($this->status.'/data')->json('hash'))->toBe($first);
});

it('hash dan label berubah saat tahap, foto, atau keterlambatan berubah', function () {
    $hashes = [$this->getJson($this->status.'/data')->json('hash')];

    app(QueueService::class)->advanceStage($this->booking, $this->kasir);
    $afterStage = $this->getJson($this->status.'/data');
    $hashes[] = $afterStage->json('hash');

    HttpScenario::photo($this->booking->fresh(), PhotoType::Sebelum);
    $hashes[] = $this->getJson($this->status.'/data')->json('hash');

    $this->travelTo(jakarta('2026-12-07 11:05:00'));
    $hashes[] = $this->getJson($this->status.'/data')->json('hash');

    expect($afterStage->json('stage_label'))->toBe('Dikerjakan')
        ->and(array_unique($hashes))->toHaveCount(4);
});

// --- Token tidak dikenal (04-UIUX-FLOW F2) -------------------------------------------------------------------------------

it('token tidak dikenal dijawab 404 dengan kalimat F2 dan jalan kembali ke beranda', function () {
    $this->get('/status/token-palsu')
        ->assertNotFound()
        ->assertSee('Status pesanan tidak bisa dibuka')
        ->assertSee('Tautan tidak ditemukan. Periksa kembali tautan dari WhatsApp, atau cek dengan kode booking di beranda.')
        ->assertSee('Kembali ke beranda')
        ->assertSee('href="'.route('beranda').'"', false)
        ->assertDontSee($this->plate);
});

it('kode booking bukan token: tidak membuka status', function () {
    $this->get('/status/'.$this->booking->booking_code)->assertNotFound();
});

it('data polling untuk token tidak dikenal dijawab 404 JSON tanpa keterangan apa pun', function () {
    $this->getJson('/status/token-palsu/data')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Tautan tidak ditemukan.']);
});

it('halaman status dibuka tamu maupun staf yang sedang masuk dengan isi yang sama', function () {
    $guest = $this->get($this->status)->assertOk()->viewData('hash');

    $this->actingAs($this->kasir);
    expect($this->get($this->status)->assertOk()->viewData('hash'))->toBe($guest);
});
