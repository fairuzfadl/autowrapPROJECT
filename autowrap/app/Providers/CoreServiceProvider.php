<?php

namespace App\Providers;

use App\Contracts\DatabaseDumper;
use App\Contracts\WhatsAppGateway;
use App\Services\Backup\MysqldumpDumper;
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

        // Saluran WhatsApp (FR-14.1, temuan SDD #4): R1-R2 memakai tautan wa.me yang diklik Kasir
        // (ManualWhatsApp). Pada R3 (T-504) ganti kelas ini dengan CloudApiWhatsApp; NotificationService
        // hanya mengenal antarmuka WhatsAppGateway sehingga tidak perlu diubah.
        $this->app->bind(WhatsAppGateway::class, ManualWhatsApp::class);

        // Cadangan harian (T-411): BackupService hanya mengenal DatabaseDumper. Di produksi dan lokal memakai
        // mysqldump/mysql sungguhan dengan kredensial koneksi bawaan; tes mengganti dengan dumper palsu.
        $this->app->bind(DatabaseDumper::class, fn (): DatabaseDumper => MysqldumpDumper::fromConfig());
    }
}
