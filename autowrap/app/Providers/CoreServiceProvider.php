<?php

namespace App\Providers;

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
    }
}
