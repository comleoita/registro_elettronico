<?php

namespace App\Providers;

use App\Services\EducazioneCivica;
use App\Services\GestoreTemi;
use App\Services\Google\Directory;
use App\Services\ImmaginiTesto;
use App\Support\TrasportoGmail;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(GestoreTemi::class);
    }

    public function boot(): void
    {
        config(['dompdf.options.enable_font_subsetting' => true]); // PDF leggeri
        foreach (['dirigente', 'dirigenza', 'gestione', 'insegnante', 'personale', 'famiglia'] as $permesso) {
            Gate::define($permesso, fn ($u) => $u->$permesso());
        }
        Gate::define('sito', fn ($u) => $u->gestisceSito());
        Gate::define('protocollo', fn ($u) => $u->gestisceProtocollo());
        Mail::extend('gmail_registro', fn (array $c) => new TrasportoGmail($this->app->make(Directory::class), $c['indirizzo']));
        ImmaginiTesto::osserva();
        EducazioneCivica::osserva();
        $this->app->make(GestoreTemi::class)->registra(GestoreTemi::PREDEFINITO);
        View::share('temi', $this->app->make(GestoreTemi::class));
        Blade::directive('giorno', fn ($e) => "<?php echo e(($e)?->format('d/m/Y')); ?>");
    }
}
