<?php

namespace Tests\Feature\Http\Support;

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\PhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Services\Support\Scenario;

/**
 * Pembantu tes lapisan HTTP sprint S2 (papan, walk-in, detail, tugas teknisi, foto, status publik).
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
        ];
    }

    /**
     * URL (relatif) rute bernama, dengan hanya parameter yang memang dipakai rute itu.
     */
    public static function url(string $name, ?Booking $booking = null, ?BookingPhoto $photo = null): string
    {
        $needed = Route::getRoutes()->getByName($name)->parameterNames();
        $values = array_filter([
            'booking' => $booking?->id,
            'photo' => $photo?->id,
            'trackingToken' => $booking?->tracking_token,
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
     * Foto sungguhan lewat PhotoService (berkas ada di disk lokal palsu), diunggah Kasir.
     */
    public static function photo(Booking $booking, PhotoType $type = PhotoType::Sebelum): BookingPhoto
    {
        return app(PhotoService::class)->upload($booking, self::upload(), $type, Scenario::kasir());
    }
}
