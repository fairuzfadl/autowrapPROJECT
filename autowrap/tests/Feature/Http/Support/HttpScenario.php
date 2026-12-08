<?php

namespace Tests\Feature\Http\Support;

use App\Enums\ClaimStatus;
use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\PhotoService;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Services\Support\Scenario;

/**
 * Pembantu tes lapisan HTTP sprint S2 (papan, walk-in, detail, tugas teknisi, foto, status publik) dan S3 (nota,
 * garansi, pengingat, pelanggan).
 * Dasarnya Scenario (tests/Feature/Services/Support); di sini hanya yang khas HTTP: berkas unggahan,
 * pesanan dengan plat yang bisa dicari di HTML, dan tabel rute berperan.
 */
final class HttpScenario
{
    /** Senin 7 Des 2026, 08.30 WIB: hari kerja, bengkel buka 08.00-21.00. */
    public const NOW = '2026-12-07 08:30:00';

    /** Pilihan peran untuk tes akses. */
    public const ROLES = ['kasir', 'teknisi', 'pemilik'];

    /**
     * Rute berperan: nama => [metode HTTP, peran yang diizinkan oleh middleware `role:`].
     * Tes RouteAccessTest memastikan tabel ini sama dengan rute yang benar-benar terdaftar.
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function staffRoutes(): array
    {
        return [
            'kasir.antrean' => ['get', ['kasir']],
            'kasir.antrean.data' => ['get', ['kasir']],
            'kasir.walkin.store' => ['post', ['kasir']],
            'kasir.jam-kosong' => ['get', ['kasir']],
            'kasir.pesanan.show' => ['get', ['kasir']],
            'bookings.technician' => ['patch', ['kasir']],
            'bookings.schedule' => ['patch', ['kasir']],
            'bookings.area' => ['patch', ['kasir']],
            'bookings.cancel' => ['patch', ['kasir']],
            'teknisi.tugas' => ['get', ['teknisi']],
            'teknisi.tugas.data' => ['get', ['teknisi']],
            'bookings.stage' => ['patch', ['kasir', 'teknisi']],
            'bookings.photos.store' => ['post', ['kasir', 'teknisi']],
            'photos.destroy' => ['delete', ['kasir', 'teknisi']],
            'photos.show' => ['get', ['kasir', 'teknisi', 'pemilik']],
            'pemilik.laporan' => ['get', ['pemilik']],
            // Sprint S3
            'kasir.nota.show' => ['get', ['kasir']],
            'bookings.invoice.store' => ['post', ['kasir']],
            'invoices.payments.store' => ['post', ['kasir']],
            'bookings.whatsapp' => ['post', ['kasir']],
            'garansi.index' => ['get', ['kasir']],
            'garansi.keluhan.store' => ['post', ['kasir']],
            'garansi.keluhan.update' => ['patch', ['kasir']],
            'pengingat.index' => ['get', ['kasir']],
            'pengingat.terkirim' => ['post', ['kasir']],
            'pengingat.lewati' => ['post', ['kasir']],
            'pelanggan.index' => ['get', ['kasir', 'pemilik']],
            'pelanggan.show' => ['get', ['kasir', 'pemilik']],
            'pelanggan.anonimkan' => ['post', ['pemilik']],
            // Sprint S4: kalender (S9), laporan, stok, layanan, pengguna, dan pengaturan (S8, S16 s.d. S19)
            'kalender' => ['get', ['kasir', 'pemilik']],
            'stok.peringatan' => ['get', ['kasir', 'pemilik']],
            'pemilik.laporan.unduh' => ['get', ['pemilik']],
            'pemilik.stok' => ['get', ['pemilik']],
            'pemilik.stok.store' => ['post', ['pemilik']],
            'pemilik.stok.show' => ['get', ['pemilik']],
            'pemilik.stok.update' => ['patch', ['pemilik']],
            'pemilik.stok.destroy' => ['delete', ['pemilik']],
            'pemilik.stok.masuk' => ['post', ['pemilik']],
            'pemilik.layanan' => ['get', ['pemilik']],
            'pemilik.layanan.create' => ['get', ['pemilik']],
            'pemilik.layanan.store' => ['post', ['pemilik']],
            'pemilik.layanan.edit' => ['get', ['pemilik']],
            'pemilik.layanan.update' => ['patch', ['pemilik']],
            'pemilik.layanan.aktif' => ['patch', ['pemilik']],
            'pemilik.pengguna' => ['get', ['pemilik']],
            'pemilik.pengguna.store' => ['post', ['pemilik']],
            'pemilik.pengguna.show' => ['get', ['pemilik']],
            'pemilik.pengguna.update' => ['patch', ['pemilik']],
            'pemilik.pengguna.peran' => ['patch', ['pemilik']],
            'pemilik.pengguna.nonaktif' => ['patch', ['pemilik']],
            'pemilik.pengguna.aktif' => ['patch', ['pemilik']],
            'pemilik.pengguna.sandi' => ['patch', ['pemilik']],
            'pemilik.pengaturan' => ['get', ['pemilik']],
            'pemilik.pengaturan.profil' => ['patch', ['pemilik']],
            'pemilik.pengaturan.jam' => ['patch', ['pemilik']],
            'pemilik.libur.store' => ['post', ['pemilik']],
            'pemilik.libur.destroy' => ['delete', ['pemilik']],
            'pemilik.area.store' => ['post', ['pemilik']],
            'pemilik.area.update' => ['patch', ['pemilik']],
            'pemilik.area.aktif' => ['patch', ['pemilik']],
        ];
    }

    /**
     * URL (relatif) rute bernama, dengan hanya parameter yang memang dipakai rute itu.
     *
     * @param  array<string, Model|int|string>  $params  parameter lain (invoice, customer, warranty, claim, reminder,
     *                                                   material, service, user, holiday, area); model dipakai id-nya
     */
    public static function url(string $name, ?Booking $booking = null, ?BookingPhoto $photo = null, array $params = []): string
    {
        $needed = Route::getRoutes()->getByName($name)->parameterNames();
        $values = array_filter([
            'booking' => $booking?->id,
            'photo' => $photo?->id,
            'trackingToken' => $booking?->tracking_token,
            ...array_map(static fn (Model|int|string $value): int|string => $value instanceof Model ? $value->getKey() : $value, $params),
        ], static fn (mixed $value): bool => $value !== null);

        return route($name, array_intersect_key($values, array_flip($needed)), false);
    }

    /**
     * JPEG sungguhan kecil (GD): lolos pemeriksaan jenis berkas PhotoService yang membaca ISI berkas.
     */
    public static function jpeg(int $width = 96, int $height = 72): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 160));
        imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), intdiv($width, 2), intdiv($height, 2), imagecolorallocate($image, 240, 200, 40));

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * Berkas unggahan sungguhan di folder sementara (dihapus saat tes selesai).
     */
    public static function upload(string $name = 'foto.jpg', ?string $binary = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'autowrap-http-');
        file_put_contents($path, $binary ?? self::jpeg());
        register_shutdown_function(static fn () => @unlink($path));

        return new UploadedFile($path, $name, null, null, true);
    }

    /**
     * Pesanan mentah (tanpa slot dan log) dengan plat tetap supaya mudah dicari di HTML.
     * Layanan dan area dibuat sendiri oleh pabrik kecuali diberikan lewat $attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function booking(
        string $start,
        ?Stage $stage = null,
        ?User $technician = null,
        string $plate = 'D 1234 AB',
        int $minutes = 60,
        array $attributes = [],
    ): Booking {
        $customer = Customer::factory()->create();
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate_number' => $plate]);

        return Scenario::rawBookingAt($start, $minutes, [
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'technician_id' => $technician?->id,
            ...$attributes,
        ], $stage);
    }

    /**
     * Garansi pesanan dengan tanggal tetap (bawaan masih berlaku pada NOW: 1 s.d. 31 Des 2026).
     */
    public static function warranty(Booking $booking, string $start = '2026-12-01', string $end = '2026-12-31'): Warranty
    {
        return Warranty::query()->create(['booking_id' => $booking->id, 'start_date' => $start, 'end_date' => $end]);
    }

    public static function claim(Warranty $warranty, string $complaint = 'Cat mengelupas di pintu kiri', ClaimStatus $status = ClaimStatus::Baru, ?string $note = null): WarrantyClaim
    {
        return WarrantyClaim::query()->create([
            'warranty_id' => $warranty->id,
            'complaint' => $complaint,
            'status' => $status,
            'handling_note' => $note,
        ]);
    }

    /**
     * Isi halaman sebagai pohon DOM untuk pemeriksaan per bagian (mis. satu baris di antara banyak formulir bernama sama).
     */
    public static function dom(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * Foto sungguhan lewat PhotoService (berkas ada di disk lokal palsu), diunggah Kasir.
     */
    public static function photo(Booking $booking, PhotoType $type = PhotoType::Sebelum): BookingPhoto
    {
        return app(PhotoService::class)->upload($booking, self::upload(), $type, Scenario::kasir());
    }
}
