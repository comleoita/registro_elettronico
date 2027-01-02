<?php

namespace App\Providers;

use App\Services\ArchivioProtocollo;
use App\Services\EducazioneCivica;
use App\Services\FirmaConvenzioni;
use App\Services\FirmeProtocollo;
use App\Services\GestoreTemi;
use App\Services\Google\Directory;
use App\Services\ImmaginiTesto;
use App\Support\TrasportoGmail;
use FirmaTessera\Contratti\Archivio;
use Illuminate\Pagination\Paginator;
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
        // I documenti da firmare restano nello stesso archivio cifrato del protocollo.
        $this->app->bind(Archivio::class, ArchivioProtocollo::class);
    }

    public function boot(): void
    {
        Paginator::defaultView('pagine');
        Paginator::defaultSimpleView('pagine');
        config(['dompdf.options.enable_font_subsetting' => true]); // PDF leggeri
        foreach (['dirigente', 'dirigenza', 'gestione', 'insegnante', 'personale', 'famiglia'] as $permesso) {
            Gate::define($permesso, fn ($u) => $u->$permesso());
        }
        Gate::define('conduce-corsi', fn ($u) => $u->conduceCorsi());
        Gate::define('sito', fn ($u) => $u->gestisceSito());
        Gate::define('protocollo', fn ($u) => $u->gestisceProtocollo());
        Gate::define('accesso-atti', fn ($u) => $u->gestisceAccessoAtti());
        Gate::define('magazzino', fn ($u) => $u->usaMagazzino());
        Gate::define('gestisce-magazzino', fn ($u) => $u->gestisceMagazzino());
        Gate::define('scioperi', fn ($u) => modulo('scioperi') && ($u->personale() || $u->ata()));
        Gate::define('gestisce-scioperi', fn ($u) => $u->gestisceScioperi());
        Gate::define('mensa', fn ($u) => $u->usaMensa());
        Gate::define('gestisce-mensa', fn ($u) => $u->gestisceMensa());
        Gate::define('gestisce-erasmus', fn ($u) => $u->gestisceErasmus());
        Gate::define('vede-erasmus', fn ($u) => $u->vedeErasmus());
        Gate::define('ufficio-dsga', fn ($u) => $u->vedeUfficioDsga());
        Gate::define('vede-inventario', fn ($u) => $u->vedeInventario());
        Gate::define('tiene-inventario', fn ($u) => $u->tieneInventario());
        Mail::extend('gmail_registro', fn (array $c) => new TrasportoGmail($this->app->make(Directory::class), $c['indirizzo']));
        ImmaginiTesto::osserva();
        EducazioneCivica::osserva();
        FirmeProtocollo::osserva();
        FirmaConvenzioni::osserva();
        $this->app->make(GestoreTemi::class)->registra(GestoreTemi::PREDEFINITO);
        View::share('temi', $this->app->make(GestoreTemi::class));
        Blade::directive('giorno', fn ($e) => "<?php echo e(($e)?->format('d/m/Y')); ?>");
    }
}
