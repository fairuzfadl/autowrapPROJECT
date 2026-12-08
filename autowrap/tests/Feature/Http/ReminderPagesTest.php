<?php

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\ReminderStatus;
use App\Enums\Stage;
use App\Models\Customer;
use App\Models\MessageLog;
use App\Models\Reminder;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Http\Support\HttpScenario;
use Tests\Feature\Services\Support\Scenario;

/*
|--------------------------------------------------------------------------
| S15 Pengingat perawatan (T-309, FR-16.1, UC-05, TC-12)
|--------------------------------------------------------------------------
|
| Daftar "siap kirim hari ini": hanya pelanggan yang setuju. Kasir membuka WhatsApp (tautan wa.me di tab baru), lalu menekan
| Tandai terkirim, atau Lewati. Akses peran (hanya Kasir) diuji di RouteAccessTest.
|
*/

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(jakarta(HttpScenario::NOW)); // Senin 7 Des 2026, 08.30
    Scenario::businessHours();
    $this->kasir = Scenario::kasir();
    $this->actingAs($this->kasir);
});

/**
 * Pengingat jatuh tempo $due untuk pesanan Diambil (layanan terakhir 8 Sep 2026) milik pelanggan bernama $name.
 * Nomor WhatsApp bawaan unik per panggilan; $consent mengatur persetujuan pengingat.
 */
function pengingatBaru(
    string $plate,
    string $name,
    string $due = '2026-12-07',
    ReminderStatus $status = ReminderStatus::Menunggu,
    bool $consent = true,
    ?string $whatsapp = null,
    string $service = 'Coating',
): Reminder {
    static $urutan = 0;

    $customer = Customer::factory()->create([
        'name' => $name,
        'whatsapp' => $whatsapp ?? sprintf('628130%07d', ++$urutan),
        'consent_reminder' => $consent,
    ]);
    $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate_number' => $plate]);
    $booking = Scenario::pricedBooking(350000, Scenario::warrantyService(30, 90, name: $service), Stage::Diambil, [
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'start_at' => jakarta('2026-09-08 10:00'),
        'end_at' => jakarta('2026-09-08 11:00'),
    ]);

    return Reminder::query()->create(['booking_id' => $booking->id, 'due_date' => $due, 'status' => $status]);
}

it('menampilkan pengingat yang jatuh tempo dengan pelanggan, plat, nomor, layanan terakhir, dan jatuh tempo', function () {
    pengingatBaru('D 4444 DD', 'Budi Santoso', '2026-12-07', whatsapp: '6281234567890');

    $this->get('/pengingat')
        ->assertOk()
        ->assertSee('Pengingat perawatan')
        ->assertSeeText('1 pengingat siap dikirim')
        ->assertSee('Budi Santoso')
        ->assertSee('D 4444 DD')
        ->assertSee('6281234567890')
        ->assertSeeText('Coating')
        ->assertSeeText('terakhir 8 Sep 2026')
        ->assertSeeText('Jatuh tempo 7 Des 2026')
        ->assertDontSeeText('Terlambat');
});

it('mengurutkan menurut jatuh tempo lalu id, dan menandai yang terlambat dengan teks, bukan warna saja', function () {
    pengingatBaru('D 1000 AA', 'Pelanggan Hari Ini', '2026-12-07');
    pengingatBaru('D 2000 BB', 'Pelanggan Lima Hari', '2026-12-02');
    pengingatBaru('D 3000 CC', 'Pelanggan Satu Hari', '2026-12-06');

    $page = $this->get('/pengingat')
        ->assertOk()
        ->assertSeeInOrder(['Pelanggan Lima Hari', 'Pelanggan Satu Hari', 'Pelanggan Hari Ini'])
        ->assertSeeText('3 pengingat siap dikirim')
        ->assertSeeText('Terlambat 5 hari')
        ->assertSeeText('Terlambat 1 hari');

    expect(substr_count($page->getContent(), 'Terlambat'))->toBe(2);
});

it('hanya menampilkan pengingat yang menunggu, sudah jatuh tempo, dan pelanggannya setuju', function () {
    pengingatBaru('D 1000 AA', 'Pelanggan Tampil');
    pengingatBaru('D 2000 BB', 'Tanpa Persetujuan', consent: false);
    pengingatBaru('D 3000 CC', 'Sudah Dikirim', status: ReminderStatus::Terkirim);
    pengingatBaru('D 4000 DD', 'Sudah Dilewati', status: ReminderStatus::Dilewati);
    pengingatBaru('D 5000 EE', 'Belum Jatuh Tempo', due: '2026-12-08');
    $dihapus = pengingatBaru('D 6000 FF', 'Data Dihapus');
    $dihapus->booking->customer->update(['deleted_at' => now()]);

    $this->get('/pengingat')
        ->assertOk()
        ->assertSeeText('1 pengingat siap dikirim')
        ->assertSee('Pelanggan Tampil')
        ->assertDontSee('Tanpa Persetujuan')
        ->assertDontSee('Sudah Dikirim')
        ->assertDontSee('Sudah Dilewati')
        ->assertDontSee('Belum Jatuh Tempo')
        ->assertDontSee('Data Dihapus');
});

it('menjawab daftar kosong dengan keterangan dan tanpa tombol', function () {
    pengingatBaru('D 2000 BB', 'Belum Jatuh Tempo', due: '2026-12-08');

    $page = $this->get('/pengingat')
        ->assertOk()
        ->assertSee('Tidak ada pengingat yang siap dikirim')
        ->assertSee('Pengingat muncul di sini saat jadwal perawatan pelanggan yang setuju sudah tiba.')
        ->assertDontSee('pengingat siap dikirim');

    expect(HttpScenario::dom($page->getContent())->query('//li[starts-with(@id, "pengingat-")]')->length)->toBe(0);
});

it('tombol Kirim WhatsApp membuka wa.me berisi draf di tab baru, dengan nama yang menyebut tujuan dan tab barunya', function () {
    pengingatBaru('D 4444 DD', 'Budi Santoso', whatsapp: '6281234567890');

    $page = $this->get('/pengingat')->assertOk();
    $dom = HttpScenario::dom($page->getContent());

    $link = $dom->query('//a[starts-with(@href, "https://wa.me/6281234567890?text=")]');
    expect($link->length)->toBe(1);

    $anchor = $link->item(0);
    expect($anchor->getAttribute('target'))->toBe('_blank')
        ->and($anchor->getAttribute('rel'))->toBe('noopener noreferrer')
        ->and(preg_replace('/\s+/', ' ', trim($anchor->textContent)))->toBe('Kirim WhatsApp ke Budi Santoso, membuka WhatsApp di tab baru')
        ->and(urldecode($anchor->getAttribute('href')))->toContain('Halo Budi');
});

it('Tandai terkirim dan Lewati adalah formulir POST bertoken CSRF yang namanya menyebut plat', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Budi Santoso');

    $dom = HttpScenario::dom($this->get('/pengingat')->getContent());

    $terkirim = $dom->query('//form[@method="POST"][@action="'.route('pengingat.terkirim', $pengingat).'"]');
    $lewati = $dom->query('//form[@method="POST"][@action="'.route('pengingat.lewati', $pengingat).'"]');

    expect($terkirim->length)->toBe(1)
        ->and($lewati->length)->toBe(1)
        ->and($dom->query('.//input[@type="hidden"][@name="_token"]', $terkirim->item(0))->length)->toBe(1)
        ->and($dom->query('.//input[@type="hidden"][@name="_token"]', $lewati->item(0))->length)->toBe(1)
        ->and(preg_replace('/\s+/', ' ', trim($dom->query('.//span[@data-btn-label]', $terkirim->item(0))->item(0)->textContent)))->toBe('Tandai terkirim D 4444 DD')
        ->and(preg_replace('/\s+/', ' ', trim($dom->query('.//span[@data-btn-label]', $lewati->item(0))->item(0)->textContent)))->toBe('Lewati pengingat D 4444 DD');
});

it('pelanggan bernomor tidak valid tampil tanpa tombol kirim; hanya Lewati yang tersisa, dengan alasannya', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Nomor Salah', whatsapp: '08123');

    $page = $this->get('/pengingat')
        ->assertOk()
        ->assertSee('Nomor Salah')
        ->assertSeeText('Nomor WhatsApp pelanggan tidak valid, jadi pengingat ini tidak bisa dikirim. Lewati untuk menghapusnya dari daftar.')
        ->assertDontSee('https://wa.me/')
        ->assertSee(route('pengingat.lewati', $pengingat), false)
        ->assertDontSee(route('pengingat.terkirim', $pengingat), false);

    expect(HttpScenario::dom($page->getContent())->query('//a[@target="_blank"]')->length)->toBe(0);
});

it('Tandai terkirim mencatat pengingat Terkirim oleh Kasir, mencatat pesan, dan mengosongkan barisnya dari daftar', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Budi Santoso', whatsapp: '6281234567890');
    pengingatBaru('D 5555 EE', 'Tetap Tampil');

    $this->from('/pengingat')
        ->post(route('pengingat.terkirim', $pengingat, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('ok', 'Pengingat untuk D 4444 DD ditandai terkirim.');

    $pengingat->refresh();
    expect($pengingat->status)->toBe(ReminderStatus::Terkirim)
        ->and($pengingat->sent_by)->toBe($this->kasir->id)
        ->and($pengingat->sent_at)->not->toBeNull();

    $log = MessageLog::query()->where('type', MessageType::Pengingat->value)->sole();
    expect($log->status)->toBe(MessageStatus::Terkirim)
        ->and($log->booking_id)->toBe($pengingat->booking_id);

    $this->get('/pengingat')
        ->assertSee('Pengingat untuk D 4444 DD ditandai terkirim.')
        ->assertSeeText('1 pengingat siap dikirim')
        ->assertDontSee('Budi Santoso')
        ->assertSee('Tetap Tampil');
});

it('Tandai terkirim dua kali tidak menggandakan catatan pesan', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Budi Santoso');

    $this->post(route('pengingat.terkirim', $pengingat, false))->assertSessionHas('ok');
    $this->post(route('pengingat.terkirim', $pengingat, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('ok');

    expect(MessageLog::query()->where('type', MessageType::Pengingat->value)->count())->toBe(1)
        ->and($pengingat->refresh()->status)->toBe(ReminderStatus::Terkirim);
});

it('Lewati mengubah pengingat menjadi Dilewati tanpa mencatat pesan terkirim', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Budi Santoso');

    $this->post(route('pengingat.lewati', $pengingat, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('ok', 'Pengingat untuk D 4444 DD dilewati.');

    expect($pengingat->refresh()->status)->toBe(ReminderStatus::Dilewati)
        ->and($pengingat->sent_at)->toBeNull()
        ->and(MessageLog::query()->where('status', MessageStatus::Terkirim->value)->count())->toBe(0);

    $this->get('/pengingat')
        ->assertSee('Pengingat untuk D 4444 DD dilewati.')
        ->assertSee('Tidak ada pengingat yang siap dikirim')
        ->assertDontSee('Budi Santoso');
});

it('Lewati dua kali tetap berhasil dan tidak mengubah apa pun', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Budi Santoso');

    $this->post(route('pengingat.lewati', $pengingat, false))->assertSessionHas('ok');
    $this->post(route('pengingat.lewati', $pengingat, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('ok');

    expect($pengingat->refresh()->status)->toBe(ReminderStatus::Dilewati);
});

it('pengingat yang sudah dilewati tidak dapat ditandai terkirim, dan yang sudah terkirim tidak dapat dilewati', function () {
    $dilewati = pengingatBaru('D 1000 AA', 'Sudah Dilewati', status: ReminderStatus::Dilewati);
    $terkirim = pengingatBaru('D 2000 BB', 'Sudah Dikirim', status: ReminderStatus::Terkirim);

    $this->post(route('pengingat.terkirim', $dilewati, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('error', 'Pengingat ini sudah dilewati dan tidak dapat dikirim.');
    $this->post(route('pengingat.lewati', $terkirim, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('error', 'Pengingat ini sudah dikirim dan tidak dapat dilewati.');

    expect($dilewati->refresh()->status)->toBe(ReminderStatus::Dilewati)
        ->and($terkirim->refresh()->status)->toBe(ReminderStatus::Terkirim);

    $this->get('/pengingat')->assertSee('Pengingat ini sudah dikirim dan tidak dapat dilewati.');
});

it('nomor tidak valid ditolak saat ditandai terkirim: pengingat tetap menunggu dan alasannya tampil', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Nomor Salah', whatsapp: '08123');

    $this->post(route('pengingat.terkirim', $pengingat, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('error', 'Pengingat tidak dapat dikirim: nomor WhatsApp pelanggan tidak valid.');

    expect($pengingat->refresh()->status)->toBe(ReminderStatus::Menunggu)
        ->and(MessageLog::query()->count())->toBe(0);

    $this->get('/pengingat')->assertSee('Pengingat tidak dapat dikirim: nomor WhatsApp pelanggan tidak valid.')->assertSee('Nomor Salah');
});

it('pelanggan tanpa persetujuan tidak dapat dikirimi pengingat walau alamatnya ditebak langsung (TC-12)', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Tanpa Persetujuan', consent: false);

    $this->post(route('pengingat.terkirim', $pengingat, false))
        ->assertRedirect(route('pengingat.index', [], false))
        ->assertSessionHas('error', 'Pelanggan ini tidak menyetujui pengingat WhatsApp atau datanya sudah dihapus.');

    expect($pengingat->refresh()->status)->toBe(ReminderStatus::Menunggu)
        ->and(MessageLog::query()->count())->toBe(0);
});

it('pengingat yang tidak ada dijawab 404 untuk kedua tindakan', function () {
    $this->post('/pengingat/9999/terkirim')->assertNotFound();
    $this->post('/pengingat/9999/lewati')->assertNotFound();
});

it('tindakan pengingat hanya menerima POST', function () {
    $pengingat = pengingatBaru('D 4444 DD', 'Budi Santoso');

    $this->get(route('pengingat.terkirim', $pengingat, false))->assertMethodNotAllowed();
    $this->get(route('pengingat.lewati', $pengingat, false))->assertMethodNotAllowed();
});

it('nama pelanggan yang memuat HTML ditulis sebagai teks', function () {
    pengingatBaru('D 4444 DD', '<script>alert(1)</script>');

    $this->get('/pengingat')
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

it('tidak menambah query per pengingat: pelanggan, kendaraan, dan layanan dimuat sekaligus', function () {
    $measure = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get('/pengingat')->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    pengingatBaru('D 1000 AA', 'Pelanggan Satu');
    $this->get('/pengingat')->assertOk(); // pemanasan: pengaturan usaha dimuat sekali per proses
    $sedikit = $measure();

    foreach (range(1, 5) as $i) {
        pengingatBaru(sprintf('D %d000 BB', $i), 'Pelanggan '.$i, '2026-12-0'.$i);
    }

    expect($measure())->toBe($sedikit);
});
