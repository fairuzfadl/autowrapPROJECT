<?php

namespace App\Services;

use App\Enums\PhotoType;
use App\Enums\Role;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Exceptions\RuntimeException as ImageException;
use Intervention\Image\ImageManager;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * M4 Foto pengerjaan (FR-10.1, UC-13): validasi, kompres, dan simpan foto sebelum/sesudah.
 *
 * Penyimpanan: disk `local` (PRIVAT, bukan `public`) di `booking-photos/{booking_id}/{uuid}.jpg`.
 * Berkas tidak punya URL langsung; tampilkan lewat rute terotorisasi (canView + streamResponse).
 * Nama berkas dari klien tidak pernah dipakai.
 *
 * Setiap foto diproses ulang di server: diputar sesuai EXIF, diperkecil agar sisi terpanjang
 * <= 1600 px (tidak pernah diperbesar), lalu dikodekan ulang sebagai JPEG kualitas 75.
 * Pengodean ulang MEMBUANG seluruh metadata (EXIF, termasuk koordinat GPS lokasi bengkel/rumah
 * pelanggan), sehingga foto yang tampil ke pelanggan di tautan khusus tidak membocorkan lokasi.
 *
 * Kegagalan yang perlu ditangani pemanggil (controller):
 *  - ValidationException    berkas ditolak (kunci: photo); pesan siap tampil
 *  - AuthorizationException bukan teknisi yang ditugaskan atau Kasir
 *  - BookingRuleViolation   pesanan Batal
 */
class PhotoService
{
    /** Disk privat tempat foto disimpan. */
    public const DISK = 'local';

    public const DIRECTORY = 'booking-photos';

    /** Batas ukuran berkas unggahan (10 MB). */
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Sisi terpanjang hasil, dalam piksel. */
    public const MAX_DIMENSION = 1600;

    public const JPEG_QUALITY = 75;

    /** Perkiraan memori tetap di luar bitmap (salinan kecil, hasil enkode, penyangga). */
    private const MEMORY_OVERHEAD_BYTES = 24 * 1024 * 1024;

    /** Format yang bisa dibaca driver GD. */
    private const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** HEIC/HEIF (kamera iPhone) tidak bisa dibaca GD. */
    private const HEIC_MIME_TYPES = [
        'image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence', 'image/x-heic', 'image/x-heif',
    ];

    private ?ImageManager $images;

    public function __construct(?ImageManager $images = null)
    {
        $this->images = $images;
    }

    private function imageManager(): ImageManager
    {
        // autoOrientation dimatikan di sini: foto diperkecil lebih dulu baru diputar (orient()),
        // supaya bitmap resolusi penuh tidak diputar (memori dua kali lipat).
        return $this->images ??= new ImageManager(new GdDriver, autoOrientation: false, strip: true);
    }

    /**
     * Unggah foto pengerjaan. Hanya teknisi yang ditugaskan pada pesanan atau Kasir. Beberapa foto
     * per jenis diperbolehkan. Pesanan Batal ditolak; tahap lain boleh (foto sebelum biasanya
     * diambil saat Menunggu).
     *
     * @throws AuthorizationException bukan teknisi yang ditugaskan atau Kasir
     * @throws BookingRuleViolation pesanan Batal
     * @throws ValidationException berkas > 10 MB, bukan JPEG/PNG/WebP (HEIC ditolak dengan petunjuk),
     *                             rusak, atau resolusinya terlalu besar untuk memori server
     */
    public function upload(Booking $booking, UploadedFile $file, PhotoType $type, User $actor): BookingPhoto
    {
        $this->assertCanManage($booking, $actor);

        if ($booking->stage === Stage::Batal) {
            throw new BookingRuleViolation('Pesanan sudah dibatalkan, foto tidak dapat diunggah.');
        }

        $this->assertAcceptable($file);
        $jpeg = $this->compress($file);

        $path = sprintf('%s/%d/%s.jpg', self::DIRECTORY, $booking->id, Str::uuid());
        $disk = Storage::disk(self::DISK);

        if (! $disk->put($path, $jpeg)) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal diunggah. Coba lagi.']);
        }

        try {
            return BookingPhoto::query()->create([
                'booking_id' => $booking->id,
                'type' => $type,
                'file_path' => $path,
                'uploaded_by' => $actor->id,
            ]);
        } catch (Throwable $e) {
            $disk->delete($path); // jangan tinggalkan berkas yatim bila baris gagal disimpan

            throw $e;
        }
    }

    /**
     * Hapus foto (baris dulu, lalu berkas). Hanya teknisi yang ditugaskan pada pesanannya atau Kasir.
     *
     * @throws AuthorizationException
     */
    public function delete(BookingPhoto $photo, User $actor): void
    {
        $this->assertCanManage($photo->booking()->firstOrFail(), $actor);

        $path = $photo->file_path;
        $photo->delete();

        Storage::disk(self::DISK)->delete($path);
    }

    /**
     * Apakah $actor boleh MELIHAT foto ini lewat rute staf: Kasir dan Pemilik semua foto, Teknisi hanya
     * foto pesanan yang ditugaskan kepadanya (tutup IDOR antar teknisi, T-505). Akses publik pelanggan
     * ditentukan oleh token pesanan di rutenya sendiri.
     */
    public function canView(BookingPhoto $photo, User $actor): bool
    {
        return match ($actor->role) {
            Role::Kasir, Role::Pemilik => true,
            Role::Teknisi => $this->isAssignedTechnician($photo->booking()->firstOrFail(), $actor),
        };
    }

    /**
     * Respons stream untuk rute terotorisasi (staf maupun tautan khusus). Panggil HANYA setelah
     * otorisasi. 404 bila berkas hilang.
     */
    public function streamResponse(BookingPhoto $photo): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);

        abort_unless($disk->exists($photo->file_path), 404, 'Foto tidak ditemukan.');

        return $disk->response($photo->file_path, 'foto-'.$photo->id.'.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Jalur absolut berkas di disk lokal (mis. untuk disematkan ke PDF).
     */
    public function absolutePath(BookingPhoto $photo): string
    {
        return Storage::disk(self::DISK)->path($photo->file_path);
    }

    /**
     * Apakah pesanan sudah punya foto dengan jenis itu (peringatan "foto sesudah belum diunggah", UC-13).
     */
    public function hasPhoto(Booking $booking, PhotoType $type): bool
    {
        return BookingPhoto::query()
            ->where('booking_id', $booking->id)
            ->where('type', $type->value)
            ->exists();
    }

    /**
     * Foto pesanan, urut waktu unggah; opsional hanya satu jenis.
     *
     * @return Collection<int, BookingPhoto>
     */
    public function photosFor(Booking $booking, ?PhotoType $type = null): Collection
    {
        return BookingPhoto::query()
            ->where('booking_id', $booking->id)
            ->when($type !== null, fn ($query) => $query->where('type', $type->value))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @throws AuthorizationException
     */
    private function assertCanManage(Booking $booking, User $actor): void
    {
        $allowed = $actor->role === Role::Kasir
            || ($actor->role === Role::Teknisi && $this->isAssignedTechnician($booking, $actor));

        if (! $allowed) {
            throw new AuthorizationException('Hanya teknisi yang ditugaskan pada pesanan ini atau Kasir yang dapat mengelola foto.');
        }
    }

    private function isAssignedTechnician(Booking $booking, User $user): bool
    {
        return $booking->technician_id !== null && (int) $booking->technician_id === $user->id;
    }

    /**
     * Periksa berkas sebelum diproses: unggahan sukses, <= 10 MB, JENIS ISI berkas (bukan nama atau
     * MIME kiriman klien) JPEG/PNG/WebP, dapat dibaca, dan resolusinya muat di memori PHP.
     *
     * @throws ValidationException
     */
    private function assertAcceptable(UploadedFile $file): void
    {
        $tooLarge = ['photo' => 'Ukuran foto maksimal 10 MB.'];

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw ValidationException::withMessages($tooLarge);
        }

        if (! $file->isValid()) {
            throw ValidationException::withMessages(['photo' => 'Foto gagal diunggah. Coba lagi.']);
        }

        $size = $file->getSize();
        if ($size === false || $size < 1) {
            throw ValidationException::withMessages(['photo' => 'Berkas foto kosong. Ambil ulang fotonya.']);
        }

        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages($tooLarge);
        }

        $mime = strtolower((string) $file->getMimeType());
        $extension = strtolower($file->getClientOriginalExtension());

        if (in_array($mime, self::HEIC_MIME_TYPES, true) || in_array($extension, ['heic', 'heif'], true)) {
            throw ValidationException::withMessages([
                'photo' => 'Format HEIC belum didukung. Ubah pengaturan kamera ke "Paling kompatibel" (JPEG) atau pilih foto JPEG, PNG, atau WebP.',
            ]);
        }

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw ValidationException::withMessages(['photo' => 'Berkas harus berupa foto JPEG, PNG, atau WebP.']);
        }

        $dimensions = @getimagesize((string) $file->getRealPath());
        if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw ValidationException::withMessages(['photo' => 'Foto tidak dapat dibaca. Coba foto lain.']);
        }

        $this->assertFitsInMemory((int) $dimensions[0], (int) $dimensions[1]);
    }

    /**
     * GD menyimpan 4 byte per piksel. Tolak foto yang akan melampaui memory_limit alih-alih
     * membiarkan PHP mati dengan galat fatal yang tidak bisa ditangkap.
     *
     * @throws ValidationException
     */
    private function assertFitsInMemory(int $width, int $height): void
    {
        $limit = $this->memoryLimitBytes();

        if ($limit < 0) {
            return;
        }

        $needed = $width * $height * 4 + self::MEMORY_OVERHEAD_BYTES;

        if (memory_get_usage(true) + $needed > $limit) {
            throw ValidationException::withMessages([
                'photo' => 'Resolusi foto terlalu besar untuk diproses. Turunkan resolusi kamera atau pilih foto lain.',
            ]);
        }
    }

    private function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));

        if ($raw === '' || $raw === '-1') {
            return -1;
        }

        $value = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
    }

    /**
     * Baca, perkecil (sisi terpanjang <= 1600 px, tanpa memperbesar), putar sesuai EXIF, dan kodekan
     * ulang sebagai JPEG kualitas 75 tanpa metadata. Mengembalikan isi JPEG.
     *
     * @throws ValidationException
     */
    private function compress(UploadedFile $file): string
    {
        try {
            return $this->imageManager()
                ->read((string) $file->getRealPath())
                ->scaleDown(width: self::MAX_DIMENSION, height: self::MAX_DIMENSION)
                ->orient()
                ->toJpeg(quality: self::JPEG_QUALITY, strip: true)
                ->toString();
        } catch (ImageException) {
            throw ValidationException::withMessages(['photo' => 'Foto tidak dapat dibaca. Coba foto lain.']);
        }
    }
}
