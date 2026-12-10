<?php

namespace App\Providers;

use App\Contracts\DatabaseDumper;
use App\Contracts\WhatsAppGateway;
use App\Services\Backup\MysqldumpDumper;
use App\Services\WhatsApp\CloudApiWhatsApp;
use App\Services\WhatsApp\ManualWhatsApp;
use App\Support\BusinessSettings;
use Illuminate\Support\ServiceProvider;

/**
 * Mendaftarkan layanan M0 Core. TimeHelper, BookingCodeGenerator, dan TokenGenerator berupa
 * kelas statis sehingga tidak perlu didaftarkan.
 */
class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BusinessSettings::class);

        // Saluran WhatsApp (FR-09.1, FR-09.2, T-504):
        //  - WA_MODE=manual (bawaan R1-R2): ManualWhatsApp (tombol wa.me untuk Kasir).
        //  - WA_MODE=api (R3): CloudApiWhatsApp (pengiriman otomatis lewat Meta Cloud API).
        $this->app->bind(WhatsAppGateway::class, function (): WhatsAppGateway {
            return config('whatsapp.mode') === 'api'
                ? CloudApiWhatsApp::fromConfig()
                : new ManualWhatsApp;
        });

        // Cadangan harian (T-411): BackupService hanya mengenal DatabaseDumper. Di produksi dan lokal memakai
        // mysqldump/mysql sungguhan dengan kredensial koneksi bawaan; tes mengganti dengan dumper palsu.
        $this->app->bind(DatabaseDumper::class, fn (): DatabaseDumper => MysqldumpDumper::fromConfig());
    }
}
