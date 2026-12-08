<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupCipher;
use Illuminate\Console\Command;

/**
 * Membuat kunci enkripsi cadangan baru (T-411). Hanya MENAMPILKAN kunci; tidak menulis .env agar kunci
 * tidak tersimpan di tempat yang tidak disadari operator, dan agar kunci lama tidak tertimpa tanpa sengaja.
 */
class BackupKey extends Command
{
    protected $signature = 'backup:key';

    protected $description = 'Buat kunci enkripsi cadangan baru (ditampilkan saja, tidak ditulis ke .env)';

    public function handle(): int
    {
        $this->line('BACKUP_ENCRYPTION_KEY='.BackupCipher::generateKey());
        $this->newLine();
        $this->components->warn('Salin baris di atas ke .env di server, dan simpan salinannya di TEMPAT LAIN (pengelola kata sandi atau catatan cetak).');
        $this->components->warn('Tanpa kunci ini cadangan tidak dapat dibuka. Jangan mengganti kunci tanpa menyimpan yang lama: cadangan lama hanya terbuka dengan kunci lamanya.');

        return self::SUCCESS;
    }
}
