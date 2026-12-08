<?php

namespace App\Services\Backup;

use App\Enums\Role;
use App\Models\User;
use App\Support\Backup\BackupFile;
use App\Support\Backup\BackupResult;
use App\Support\IndonesianDate;
use App\Support\TimeHelper;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Memberi tahu Pemilik lewat email bila cadangan harian gagal atau hanya sebagian berhasil (SDD 3.10.11:
 * "IF gagal THEN alert(email pemilik)"). Penerima: semua Pemilik aktif. Memakai pengaturan MAIL_* aplikasi
 * (di produksi wajib diisi SMTP sungguhan; MAIL_MAILER=log hanya menulis ke log).
 *
 * Tidak pernah melempar: gagal mengirim email tidak boleh menutupi galat cadangan yang sebenarnya, jadi
 * kegagalan kirim dicatat di log dan hasilnya jumlah email yang benar-benar terkirim.
 */
class BackupAlerter
{
    /**
     * Cadangan gagal total. $lastGood = cadangan terakhir yang ada di disk utama (null bila belum ada atau
     * disk tidak dapat dibaca), supaya Pemilik tahu seberapa lama data belum terlindungi.
     *
     * @return int jumlah email terkirim
     */
    public function failed(string $reason, ?BackupFile $lastGood = null, ?CarbonInterface $at = null): int
    {
        $at = $this->localTime($at);

        $body = implode("\n", [
            'Cadangan basis data harian GAGAL dibuat.',
            '',
            'Waktu     : '.$this->stamp($at),
            'Penyebab  : '.$reason,
            'Terakhir berhasil : '.($lastGood === null ? 'tidak ada cadangan yang dapat ditemukan.' : $this->describe($lastGood)),
            '',
            'Yang perlu dilakukan:',
            '1. Periksa ruang disk dan izin tulis pada folder cadangan, serta isian BACKUP_ENCRYPTION_KEY di file .env.',
            '2. Jalankan cadangan manual dari server: php artisan backup:run',
            '3. Rincian teknis ada di storage/logs/laravel.log.',
            '',
            'Selama cadangan gagal, data terbaru belum terlindungi bila server rusak.',
            '',
            'Pesan ini dikirim otomatis oleh '.config('app.name').'.',
        ]);

        return $this->deliver('Cadangan basis data GAGAL, '.IndonesianDate::date($at), $body);
    }

    /**
     * Cadangan utama berhasil tetapi ada masalah lain (salinan offsite gagal, pembersihan gagal).
     *
     * @return int jumlah email terkirim
     */
    public function incomplete(BackupResult $result): int
    {
        $lines = [
            'Cadangan basis data harian selesai dibuat di server, tetapi ada masalah yang perlu ditangani.',
            '',
            'Waktu     : '.$this->stamp($result->startedAt),
            'Berkas    : '.$result->file->name.' ('.$result->file->sizeLabel().')',
            'Offsite   : '.($result->offsite === null ? 'TIDAK ADA salinan offsite' : 'tersimpan di disk "'.$result->offsite->disk.'"'),
            '',
            'Masalah:',
        ];

        foreach ($result->warnings as $warning) {
            $lines[] = '- '.$warning;
        }

        array_push(
            $lines,
            '',
            'Perbaiki penyebabnya, lalu jalankan: php artisan backup:run',
            'Rincian teknis ada di storage/logs/laravel.log.',
            '',
            'Pesan ini dikirim otomatis oleh '.config('app.name').'.',
        );

        return $this->deliver('Cadangan basis data TIDAK LENGKAP, '.IndonesianDate::date($result->startedAt), implode("\n", $lines));
    }

    /**
     * Alamat email Pemilik aktif.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        return User::query()
            ->where('role', Role::Pemilik->value)
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('id')
            ->pluck('email')
            ->all();
    }

    private function deliver(string $subject, string $body): int
    {
        if (! config('backup.alert_owner', true)) {
            return 0;
        }

        $subject = '['.config('app.name').'] '.$subject;
        $sent = 0;

        try {
            $recipients = $this->recipients();
        } catch (Throwable $e) {
            Log::error('Peringatan cadangan tidak dapat dikirim: daftar Pemilik gagal dibaca ('.$e->getMessage().').');

            return 0;
        }

        if ($recipients === []) {
            Log::warning('Peringatan cadangan tidak dikirim: tidak ada Pemilik aktif dengan alamat email.');

            return 0;
        }

        foreach ($recipients as $email) {
            try {
                Mail::raw($body, function (Message $message) use ($email, $subject): void {
                    $message->to($email)->subject($subject);
                });

                $sent++;
            } catch (Throwable $e) {
                Log::error("Peringatan cadangan gagal dikirim ke {$email}: ".$e->getMessage());
            }
        }

        return $sent;
    }

    private function localTime(?CarbonInterface $at): CarbonImmutable
    {
        return $at === null
            ? CarbonImmutable::now(TimeHelper::TIMEZONE)
            : CarbonImmutable::instance($at)->setTimezone(TimeHelper::TIMEZONE);
    }

    private function stamp(CarbonInterface $at): string
    {
        return IndonesianDate::dateWithWeekday($at).' pukul '.$at->format('H.i').' WIB';
    }

    private function describe(BackupFile $file): string
    {
        return $file->name.' ('.IndonesianDate::date($file->createdAt).' pukul '.$file->createdAt->format('H.i').', '.$file->sizeLabel().')';
    }
}
