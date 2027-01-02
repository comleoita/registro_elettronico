<?php

namespace FirmaTessera;

use FirmaTessera\Contratti\Archivio;
use FirmaTessera\Contratti\Firmatario;
use FirmaTessera\Servizi\ArchivioDisco;
use FirmaTessera\Servizi\FirmeDigitali;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class FirmaTesseraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/firma-tessera.php', 'firma-tessera');
        $this->app->bindIf(Archivio::class, ArchivioDisco::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'firma-tessera');
        if (config('firma-tessera.rotte.attive')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/firma-tessera.php');
        }
        Event::listen(fn (Logout $e) => $e->user instanceof Firmatario && $e->user instanceof Model ? app(FirmeDigitali::class)->chiudiCollegamenti($e->user) : null);
        if ($this->app->runningInConsole()) {
            $this->commands([Console\AggiornaCertificatori::class, Console\CertificatoDiProva::class]);
            $this->publishes([__DIR__.'/../config/firma-tessera.php' => config_path('firma-tessera.php')], 'firma-tessera-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/firma-tessera')], 'firma-tessera-viste');
        }
    }
}
