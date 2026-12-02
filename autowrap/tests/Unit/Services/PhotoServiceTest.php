<?php

use App\Enums\PhotoType;
use App\Enums\Stage;
use App\Exceptions\BookingRuleViolation;
use App\Models\Booking;
use App\Models\BookingPhoto;
use App\Models\User;
use App\Services\PhotoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Feature\Services\Support\Scenario;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->photos = app(PhotoService::class);
    $this->kasir = Scenario::kasir();
    $this->teknisi = Scenario::teknisi();
    $this->booking = Scenario::rawBooking(['technician_id' => $this->teknisi->id]);
});

// pembantu berkas --------------------------------------------------------------------------------

/**
 * Gambar GD berisi gradasi dan bentuk acak (deterministik) dikodekan sebagai jpeg, png, atau webp.
 */
function photoBinary(int $width, int $height, string $format = 'jpeg', int $quality = 90): string
{
    mt_srand(7);
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 160));

    for ($i = 0; $i < 60; $i++) {
        imagefilledellipse(
            $image,
            mt_rand(0, $width),
            mt_rand(0, $height),
            mt_rand(20, max(21, intdiv($width, 3))),
            mt_rand(20, max(21, intdiv($height, 3))),
            imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)),
        );
    }

    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'webp' => imagewebp($image, null, $quality),
        default => imagejpeg($image, null, $quality),
    };

    return (string) ob_get_clean();
}

/**
 * Berkas unggahan sungguhan (jenis dikenali dari ISI berkas, bukan dari nama atau kiriman klien).
 */
function photoUpload(string $binary, string $name = 'foto.jpg', ?int $error = null): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'autowrap-foto-');
    file_put_contents($path, $binary);
    register_shutdown_function(static fn () => @unlink($path));

    return new UploadedFile($path, $name, null, $error, true);
}

/**
 * Sisipkan metadata ke JPEG: EXIF (orientasi, dan koordinat GPS bila diminta) dan komentar teks.
 */
function jpegWithMetadata(string $jpeg, int $orientation = 1, bool $gps = true): string
{
    $ifd0Entries = $gps ? 2 : 1;
    $gpsIfdOffset = 8 + 2 + $ifd0Entries * 12 + 4;

    $tiff = 'II'.pack('v', 42).pack('V', 8);
    $tiff .= pack('v', $ifd0Entries);
    $tiff .= pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0);
    if ($gps) {
        $tiff .= pack('vvV', 0x8825, 4, 1).pack('V', $gpsIfdOffset);
    }
    $tiff .= pack('V', 0);

    if ($gps) {
        $dataOffset = $gpsIfdOffset + 2 + 4 * 12 + 4;
        $tiff .= pack('v', 4);
        $tiff .= pack('vvV', 1, 2, 2)."S\0\0\0";
        $tiff .= pack('vvV', 2, 5, 3).pack('V', $dataOffset);
        $tiff .= pack('vvV', 3, 2, 2)."E\0\0\0";
        $tiff .= pack('vvV', 4, 5, 3).pack('V', $dataOffset + 24);
        $tiff .= pack('V', 0);
        $tiff .= pack('VVVVVV', 6, 1, 54, 1, 0, 1);     // 6 derajat 54 menit 0 detik LS
        $tiff .= pack('VVVVVV', 107, 1, 36, 1, 0, 1);   // 107 derajat 36 menit 0 detik BT
    }

    $payload = "Exif\0\0".$tiff;
    $exif = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
    $comment = "\xFF\xFE".pack('n', 2 + strlen('LOKASI-RAHASIA')).'LOKASI-RAHASIA';

    return substr($jpeg, 0, 2).$exif.$comment.substr($jpeg, 2);
}

/**
 * Hanya tanda tangan dan blok IHDR PNG: getimagesize() membaca dimensi 20000 x 20000 tanpa dekode.
 */
function pngHeaderOnly(int $width, int $height): string
{
    $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);

    return "\x89PNG\r\n\x1a\n"
        .pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr))
        .pack('N', 0).'IEND'.pack('N', crc32('IEND'));
}

/**
 * Isi semua segmen komentar (COM) JPEG. Pengodean GD sendiri menulis satu komentar "CREATOR: gd-jpeg ...";
 * itu bukan data pengguna.
 *
 * @return list<string>
 */
function jpegComments(string $jpeg): array
{
    $comments = [];
    $offset = 2; // setelah SOI
    $length = strlen($jpeg);

    while ($offset + 4 <= $length && $jpeg[$offset] === "\xFF") {
        $marker = ord($jpeg[$offset + 1]);

        if ($marker === 0xDA) { // SOS: sisanya data piksel
            break;
        }

        $size = unpack('n', substr($jpeg, $offset + 2, 2))[1];

        if ($marker === 0xFE) {
            $comments[] = substr($jpeg, $offset + 4, $size - 2);
        }

        $offset += 2 + $size;
    }

    return $comments;
}

/**
 * Nilai pertama tabel kuantisasi luminans (DC); 8 untuk kualitas JPEG 75 (skala IJG).
 */
function jpegLuminanceQuantDc(string $jpeg): int
{
    $position = strpos($jpeg, "\xFF\xDB");

    return ord($jpeg[$position + 5]);
}

/**
 * Berkas hasil di disk privat.
 *
 * @return array{width: int, height: int, type: int, bytes: int, binary: string}
 */
function storedPhoto(BookingPhoto $photo): array
{
    $binary = (string) Storage::disk('local')->get($photo->file_path);
    $info = getimagesizefromstring($binary);

    return [
        'width' => $info[0],
        'height' => $info[1],
        'type' => $info[2],
        'bytes' => strlen($binary),
        'binary' => $binary,
    ];
}

function expectNoPhotoStored(): void
{
    expect(BookingPhoto::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
}

// upload: penyimpanan dan otorisasi ---------------------------------------------------------------

it('Kasir mengunggah foto sebelum: tersimpan di disk privat dengan nama acak, bukan nama dari klien (T-211, UC-13)', function () {
    $file = photoUpload(photoBinary(800, 600), '../../evil.php.jpg');

    $photo = $this->photos->upload($this->booking, $file, PhotoType::Sebelum, $this->kasir);

    expect($photo)->toBeInstanceOf(BookingPhoto::class)
        ->and($photo->booking_id)->toBe($this->booking->id)
        ->and($photo->type)->toBe(PhotoType::Sebelum)
        ->and($photo->uploaded_by)->toBe($this->kasir->id)
        ->and($photo->created_at)->not->toBeNull()
        ->and($photo->file_path)->toMatch('#^booking-photos/'.$this->booking->id.'/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg$#')
        ->and($photo->file_path)->not->toContain('evil');

    Storage::disk('local')->assertExists($photo->file_path);
    Storage::disk('public')->assertMissing($photo->file_path); // tidak pernah di disk publik
    expect(PhotoService::DISK)->toBe('local')
        ->and($photo->fresh()->file_path)->toBe($photo->file_path);
});

it('Teknisi yang ditugaskan boleh mengunggah, dan satu pesanan boleh punya beberapa foto per jenis', function () {
    $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->teknisi);
    $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->teknisi);
    $after = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sesudah, $this->teknisi);

    expect($after->uploaded_by)->toBe($this->teknisi->id)
        ->and(BookingPhoto::query()->where('booking_id', $this->booking->id)->count())->toBe(3)
        ->and(count(Storage::disk('local')->allFiles('booking-photos/'.$this->booking->id)))->toBe(3);
});

it('unggah foto oleh pihak yang tidak berwenang ditolak dan tidak meninggalkan berkas atau baris', function (string $actorKind) {
    $actor = match ($actorKind) {
        'teknisi lain' => Scenario::teknisi(),
        'pemilik' => Scenario::pemilik(),
        'teknisi pada pesanan tanpa teknisi' => $this->teknisi,
    };

    $booking = $actorKind === 'teknisi pada pesanan tanpa teknisi'
        ? Scenario::rawBooking(['technician_id' => null])
        : $this->booking;

    expect(fn () => $this->photos->upload($booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $actor))
        ->toThrow(AuthorizationException::class, 'Hanya teknisi yang ditugaskan');

    expectNoPhotoStored();
})->with(['teknisi lain', 'pemilik', 'teknisi pada pesanan tanpa teknisi']);

it('pesanan yang dibatalkan tidak menerima foto', function () {
    $booking = Scenario::rawBooking(['technician_id' => $this->teknisi->id], Stage::Batal);

    expect(fn () => $this->photos->upload($booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir))
        ->toThrow(BookingRuleViolation::class, 'Pesanan sudah dibatalkan');

    expectNoPhotoStored();
});

it('foto boleh diunggah pada semua tahap selain Batal', function (string $stage) {
    $booking = Scenario::rawBooking(['technician_id' => $this->teknisi->id], Stage::from($stage));

    $photo = $this->photos->upload($booking, photoUpload(photoBinary(300, 200)), PhotoType::Sesudah, $this->kasir);

    expect($photo->booking_id)->toBe($booking->id);
})->with(['menunggu', 'dikerjakan', 'qc', 'selesai', 'diambil']);

// upload: pemrosesan gambar -------------------------------------------------------------------------

it('foto besar diperkecil: sisi terpanjang menjadi 1600 px dengan rasio tetap dan dikodekan ulang sebagai JPEG kualitas 75', function (int $width, int $height, int $expectedWidth, int $expectedHeight) {
    $photo = $this->photos->upload(
        $this->booking,
        photoUpload(photoBinary($width, $height, 'jpeg', 95)),
        PhotoType::Sebelum,
        $this->kasir,
    );

    $stored = storedPhoto($photo);

    expect($stored['width'])->toBe($expectedWidth)
        ->and($stored['height'])->toBe($expectedHeight)
        ->and($stored['type'])->toBe(IMAGETYPE_JPEG)
        ->and(jpegLuminanceQuantDc($stored['binary']))->toBe(8); // tabel kuantisasi kualitas 75
})->with([
    'lanskap 3200x2400' => [3200, 2400, 1600, 1200],
    'potret 1200x3000' => [1200, 3000, 640, 1600],
    'persegi 2000x2000' => [2000, 2000, 1600, 1600],
]);

it('foto yang sudah kecil tidak diperbesar', function (int $width, int $height) {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary($width, $height)), PhotoType::Sebelum, $this->kasir);

    $stored = storedPhoto($photo);

    expect($stored['width'])->toBe($width)
        ->and($stored['height'])->toBe($height);
})->with([
    'di bawah batas' => [800, 600],
    'tepat 1600 px' => [1600, 900],
]);

it('hasil kompresi lebih kecil dari JPEG asli berkualitas tinggi', function () {
    $original = photoBinary(1600, 1200, 'jpeg', 98);

    $photo = $this->photos->upload($this->booking, photoUpload($original), PhotoType::Sebelum, $this->kasir);

    expect(storedPhoto($photo)['bytes'])->toBeLessThan(strlen($original));
});

it('PNG dan WebP diterima dan disimpan sebagai JPEG berekstensi .jpg', function (string $format, string $name) {
    $photo = $this->photos->upload(
        $this->booking,
        photoUpload(photoBinary(500, 400, $format), $name),
        PhotoType::Sebelum,
        $this->kasir,
    );

    $stored = storedPhoto($photo);

    expect($photo->file_path)->toEndWith('.jpg')
        ->and($stored['type'])->toBe(IMAGETYPE_JPEG)
        ->and([$stored['width'], $stored['height']])->toBe([500, 400]);
})->with([
    'png' => ['png', 'foto.png'],
    'webp' => ['webp', 'foto.webp'],
]);

it('PNG transparan diberi latar putih saat menjadi JPEG', function () {
    $image = imagecreatetruecolor(60, 60);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $photo = $this->photos->upload($this->booking, photoUpload($png, 'logo.png'), PhotoType::Sebelum, $this->kasir);

    $decoded = imagecreatefromstring(storedPhoto($photo)['binary']);
    $rgb = imagecolorat($decoded, 30, 30);

    expect(($rgb >> 16) & 0xFF)->toBeGreaterThan(240)
        ->and(($rgb >> 8) & 0xFF)->toBeGreaterThan(240)
        ->and($rgb & 0xFF)->toBeGreaterThan(240);
});

it('orientasi EXIF diterapkan: foto kamera yang tersimpan miring menjadi tegak', function (int $orientation, int $width, int $height, int $expectedWidth, int $expectedHeight) {
    $source = jpegWithMetadata(photoBinary($width, $height), $orientation, gps: false);

    $photo = $this->photos->upload($this->booking, photoUpload($source), PhotoType::Sebelum, $this->kasir);

    $stored = storedPhoto($photo);

    expect([$stored['width'], $stored['height']])->toBe([$expectedWidth, $expectedHeight]);
})->with([
    'normal (1)' => [1, 400, 200, 400, 200],
    'diputar 180 derajat (3)' => [3, 400, 200, 400, 200],
    'diputar 90 searah jarum jam (6)' => [6, 400, 200, 200, 400],
    'diputar 90 berlawanan jarum jam (8)' => [8, 400, 200, 200, 400],
    'besar dan diputar (6): diperkecil dulu, lalu diputar' => [6, 3200, 1600, 800, 1600],
]);

it('metadata dibuang: EXIF, koordinat GPS, dan komentar tidak ikut tersimpan (privasi lokasi)', function () {
    $source = jpegWithMetadata(photoBinary(640, 480), orientation: 6, gps: true);

    // Prasyarat: foto sumber memang membawa EXIF dan GPS yang terbaca.
    $sourcePath = tempnam(sys_get_temp_dir(), 'autowrap-exif-');
    file_put_contents($sourcePath, $source);
    $sourceExif = @exif_read_data($sourcePath, 'ANY_TAG', true);
    @unlink($sourcePath);
    expect(jpegComments($source))->toContain('LOKASI-RAHASIA')
        ->and($sourceExif)->toBeArray()
        ->and($sourceExif['GPS']['GPSLatitudeRef'] ?? null)->toBe('S');

    $photo = $this->photos->upload($this->booking, photoUpload($source), PhotoType::Sebelum, $this->kasir);
    $stored = storedPhoto($photo);

    $storedPath = Storage::disk('local')->path($photo->file_path);
    $storedExif = @exif_read_data($storedPath, 'ANY_TAG', true);

    expect($stored['binary'])->not->toContain("Exif\0\0")
        ->and($stored['binary'])->not->toContain('LOKASI-RAHASIA')
        ->and(collect(jpegComments($stored['binary']))->every(fn (string $comment): bool => str_starts_with($comment, 'CREATOR: gd-jpeg')))->toBeTrue()
        ->and(is_array($storedExif) ? ($storedExif['GPS'] ?? null) : null)->toBeNull()
        ->and(is_array($storedExif) ? ($storedExif['IFD0']['Orientation'] ?? null) : null)->toBeNull();
});

// upload: penolakan ---------------------------------------------------------------------------------

it('berkas lebih dari 10 MB ditolak, tepat 10 MB lolos pemeriksaan ukuran', function () {
    $tooLarge = UploadedFile::fake()->create('besar.jpg', 10 * 1024 + 1, 'image/jpeg');

    try {
        $this->photos->upload($this->booking, $tooLarge, PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toBe('Ukuran foto maksimal 10 MB.');
    }
    expectNoPhotoStored();

    // Tepat 10 MB tidak ditolak karena ukuran; isinya kosong sehingga gagal di tahap baca berikutnya.
    $atLimit = UploadedFile::fake()->create('batas.jpg', 10 * 1024, 'image/jpeg');

    try {
        $this->photos->upload($this->booking, $atLimit, PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toBe('Foto tidak dapat dibaca. Coba foto lain.');
    }
    expectNoPhotoStored();
});

it('galat unggah dari PHP dipetakan ke pesan yang bisa dibaca pengguna', function (int $error, string $message) {
    $file = photoUpload(photoBinary(100, 100), 'foto.jpg', $error);

    try {
        $this->photos->upload($this->booking, $file, PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toBe($message);
    }

    expectNoPhotoStored();
})->with([
    'melebihi upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 'Ukuran foto maksimal 10 MB.'],
    'melebihi MAX_FILE_SIZE formulir' => [UPLOAD_ERR_FORM_SIZE, 'Ukuran foto maksimal 10 MB.'],
    'terunggah sebagian' => [UPLOAD_ERR_PARTIAL, 'Foto gagal diunggah. Coba lagi.'],
    'tidak ada berkas' => [UPLOAD_ERR_NO_FILE, 'Foto gagal diunggah. Coba lagi.'],
]);

it('berkas kosong ditolak dengan pesan khusus', function () {
    expect(fn () => $this->photos->upload($this->booking, photoUpload('', 'kosong.jpg'), PhotoType::Sebelum, $this->kasir))
        ->toThrow(ValidationException::class, 'Berkas foto kosong');

    expectNoPhotoStored();
});

it('jenis berkas dinilai dari ISI, bukan nama atau MIME kiriman klien: skrip, SVG, GIF, dan PDF ditolak', function (string $name, string $content) {
    try {
        $this->photos->upload($this->booking, photoUpload($content, $name), PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toBe('Berkas harus berupa foto JPEG, PNG, atau WebP.');
    }

    expectNoPhotoStored();
})->with([
    'skrip PHP bernama .jpg' => ['foto.jpg', '<?php echo shell_exec($_GET["c"]);'],
    'SVG bernama .png' => ['foto.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'GIF' => ['foto.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7')],
    'PDF bernama .jpg' => ['foto.jpg', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF"],
]);

it('HEIC dari kamera iPhone ditolak dengan petunjuk mengubah format, berdasarkan MIME maupun ekstensi', function (string $name, string $mime) {
    $file = UploadedFile::fake()->create($name, 500, $mime);

    try {
        $this->photos->upload($this->booking, $file, PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toContain('Format HEIC belum didukung')
            ->and($e->errors()['photo'][0])->toContain('JPEG');
    }

    expectNoPhotoStored();
})->with([
    'MIME image/heic' => ['IMG_0001.HEIC', 'image/heic'],
    'MIME image/heif' => ['IMG_0002.heif', 'image/heif'],
    'hanya ekstensi .heic' => ['IMG_0003.heic', 'application/octet-stream'],
]);

it('berkas JPEG rusak yang tidak dapat dibaca ditolak, bukan galat sistem', function () {
    $corrupt = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00".random_bytes(64);

    try {
        $this->photos->upload($this->booking, photoUpload($corrupt, 'rusak.jpg'), PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toBe('Foto tidak dapat dibaca. Coba foto lain.');
    }

    expectNoPhotoStored();
});

it('foto yang terpotong di tengah jalan tidak menyebabkan galat sistem', function () {
    $truncated = substr(photoBinary(1200, 900, 'jpeg', 90), 0, 6000);

    try {
        $photo = $this->photos->upload($this->booking, photoUpload($truncated, 'terpotong.jpg'), PhotoType::Sebelum, $this->kasir);

        // GD memulihkan bagian yang terbaca: hasilnya tetap JPEG sah.
        expect(storedPhoto($photo)['type'])->toBe(IMAGETYPE_JPEG);
    } catch (ValidationException $e) {
        // Atau ditolak dengan pesan yang jelas; keduanya sah, galat sistem (500) yang tidak.
        expect($e->errors()['photo'][0])->toBe('Foto tidak dapat dibaca. Coba foto lain.');
    }
});

it('resolusi yang tidak muat di memori PHP ditolak sebelum diproses, bukan galat fatal', function () {
    $original = (string) ini_get('memory_limit');
    ini_set('memory_limit', '256M');

    try {
        $this->photos->upload($this->booking, photoUpload(pngHeaderOnly(20000, 20000), 'raksasa.png'), PhotoType::Sebelum, $this->kasir);
        $this->fail('Seharusnya ValidationException.');
    } catch (ValidationException $e) {
        expect($e->errors()['photo'][0])->toContain('Resolusi foto terlalu besar');
    } finally {
        ini_set('memory_limit', $original);
    }

    expectNoPhotoStored();
});

it('bila baris foto gagal disimpan, berkas yang sudah ditulis dihapus kembali (tanpa berkas yatim)', function () {
    $ghost = User::factory()->kasir()->make(['id' => 987654]); // tidak ada di tabel users: melanggar FK uploaded_by

    expect(fn () => $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $ghost))
        ->toThrow(QueryException::class);

    expectNoPhotoStored();
});

// delete ----------------------------------------------------------------------------------------------

it('Kasir dan Teknisi yang ditugaskan dapat menghapus foto: baris dan berkas hilang', function (string $who) {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);
    $actor = $who === 'kasir' ? $this->kasir : $this->teknisi;

    $this->photos->delete($photo, $actor);

    expectNoPhotoStored();
})->with(['kasir', 'teknisi']);

it('hapus foto oleh teknisi lain atau pemilik ditolak dan foto tetap ada', function (string $actorKind) {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);
    $actor = $actorKind === 'pemilik' ? Scenario::pemilik() : Scenario::teknisi();

    expect(fn () => $this->photos->delete($photo, $actor))->toThrow(AuthorizationException::class);

    expect(BookingPhoto::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($photo->file_path);
})->with(['pemilik', 'teknisi lain']);

it('menghapus foto yang berkasnya sudah hilang tetap menghapus barisnya tanpa galat', function () {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);
    Storage::disk('local')->delete($photo->file_path);

    $this->photos->delete($photo, $this->kasir);

    expect(BookingPhoto::query()->count())->toBe(0);
});

// canView, streamResponse, absolutePath -----------------------------------------------------------------

it('canView: Kasir dan Pemilik melihat semua foto, Teknisi hanya foto pesanan yang ditugaskan kepadanya', function () {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);

    expect($this->photos->canView($photo, $this->kasir))->toBeTrue()
        ->and($this->photos->canView($photo, Scenario::pemilik()))->toBeTrue()
        ->and($this->photos->canView($photo, $this->teknisi))->toBeTrue()
        ->and($this->photos->canView($photo, Scenario::teknisi()))->toBeFalse();
});

it('streamResponse mengirim JPEG dengan header privat dan nosniff, isinya sama dengan berkas tersimpan', function () {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);

    $response = $this->photos->streamResponse($photo);

    expect($response)->toBeInstanceOf(StreamedResponse::class)
        ->and($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline');

    ob_start();
    $response->sendContent();
    $body = (string) ob_get_clean();

    expect($body)->toBe(storedPhoto($photo)['binary']);
});

it('streamResponse memberi 404 bila berkas sudah hilang dari disk', function () {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);
    Storage::disk('local')->delete($photo->file_path);

    expect(fn () => $this->photos->streamResponse($photo))->toThrow(NotFoundHttpException::class);
});

it('absolutePath menunjuk berkas nyata di disk lokal', function () {
    $photo = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);

    $path = $this->photos->absolutePath($photo);

    expect($path)->toBe(Storage::disk('local')->path($photo->file_path))
        ->and(is_file($path))->toBeTrue()
        ->and(getimagesize($path)[2])->toBe(IMAGETYPE_JPEG);
});

// hasPhoto, photosFor -----------------------------------------------------------------------------------

it('hasPhoto membedakan jenis foto dan pesanan', function () {
    $other = Scenario::rawBooking();

    expect($this->photos->hasPhoto($this->booking, PhotoType::Sebelum))->toBeFalse()
        ->and($this->photos->hasPhoto($this->booking, PhotoType::Sesudah))->toBeFalse();

    $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);

    expect($this->photos->hasPhoto($this->booking, PhotoType::Sebelum))->toBeTrue()
        ->and($this->photos->hasPhoto($this->booking, PhotoType::Sesudah))->toBeFalse()
        ->and($this->photos->hasPhoto($other, PhotoType::Sebelum))->toBeFalse();
});

it('photosFor mengembalikan foto pesanan itu saja, urut waktu unggah, dan bisa disaring per jenis', function () {
    $other = Scenario::rawBooking();
    $this->photos->upload($other, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);

    $this->travelTo(jakarta('2026-12-07 09:00:00'));
    $first = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->kasir);
    $this->travelTo(jakarta('2026-12-07 10:00:00'));
    $second = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sesudah, $this->teknisi);
    $this->travelTo(jakarta('2026-12-07 11:00:00'));
    $third = $this->photos->upload($this->booking, photoUpload(photoBinary(300, 200)), PhotoType::Sebelum, $this->teknisi);

    expect($this->photos->photosFor($this->booking)->pluck('id')->all())->toBe([$first->id, $second->id, $third->id])
        ->and($this->photos->photosFor($this->booking, PhotoType::Sebelum)->pluck('id')->all())->toBe([$first->id, $third->id])
        ->and($this->photos->photosFor($this->booking, PhotoType::Sesudah)->pluck('id')->all())->toBe([$second->id])
        ->and($this->photos->photosFor(Scenario::rawBooking())->all())->toBe([]);
});

it('ImageManager dapat disuntikkan lewat konstruktor (untuk uji dan pergantian driver)', function () {
    $manager = new ImageManager(new Driver);
    $service = new PhotoService($manager);

    $photo = $service->upload($this->booking, photoUpload(photoBinary(2400, 1200)), PhotoType::Sebelum, $this->kasir);

    expect(storedPhoto($photo)['width'])->toBe(1600)
        ->and(storedPhoto($photo)['height'])->toBe(800)
        ->and($service)->toBeInstanceOf(PhotoService::class)
        ->and($this->booking)->toBeInstanceOf(Booking::class);
});
