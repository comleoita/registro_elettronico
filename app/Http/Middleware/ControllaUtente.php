<?php

namespace App\Http\Middleware;

use App\Enums\Ruolo;
use App\Services\Accesso;
use App\Services\DueFattori;
use App\Support\CodiceFiscale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Blocca le utenze disattivate o fuori servizio e le sessioni precedenti al cambio password; impone password personale, codice fiscale valido e codice temporaneo. */
class ControllaUtente
{
    /** Pagine aperte a collaboratori scolastici e tecnici: ciò che non è qui resta chiuso, anche se nuovo. Ognuna controlla comunque i suoi permessi. */
    private const PAGINE_ATA = ['home', 'logout', 'password.*', 'profilo.*', 'accesso.*', 'avvisi.*', 'sso.*', 'circolari.index', 'circolari.show', 'circolari.pdf', 'circolari.rispondi', 'allegati.scarica', 'ritiro.index',
        'riunioni.*', 'elezioni.*', 'incarichi.decreto', 'certificati.pdf', 'protocollo.documento*', 'protocollo.ricevuta', 'gestione-minisiti.*', 'immagini-testo.*', 'magazzino.*', 'mensa.*', 'dsga.*', 'erasmus.index', 'erasmus.mie*', 'erasmus.avvisi.show', 'erasmus.avvisi.pdf', 'erasmus.avvisi.graduatoria', 'erasmus.avvisi.candida', 'erasmus.candidature.*', 'erasmus.mobilita.show', 'erasmus.partecipanti.*', 'erasmus.atti.pdf', 'erasmus.documenti.*', 'erasmus.progetti.show'];

    /** Lo stesso elenco per le API, dalla prima parte dell'indirizzo. */
    private const API_ATA = ['io', 'istituto', 'avvisi', 'circolari', 'riunioni', 'delibere', 'elezioni', 'allegati', 'certificati', 'orario'];

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if ($u && ($motivo = self::bloccato($u))) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['username' => $motivo]);
        }
        if ($u && ! Accesso::versioneValida($request, $u)) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['username' => 'La password è cambiata: accedi di nuovo.']);
        }
        if ($u && self::daCompletare($u) && $request->routeIs('sso.autorizza')) {
            $request->session()->put('url.intended', $request->fullUrl()); // Si riprende da qui appena completati i passaggi.
        }
        if ($u && self::passwordDaCambiare($u) && ! $request->routeIs('password.*', 'logout')) {
            return redirect()->route('password.modifica');
        }
        if ($u && ! self::passwordDaCambiare($u) && self::fiscaleDaIndicare($u) && ! $request->routeIs('profilo.fiscale*', 'password.*', 'logout')) {
            return redirect()->route('profilo.fiscale');
        }
        if ($u && ! self::passwordDaCambiare($u) && ! self::fiscaleDaIndicare($u) && self::codiceDaAttivare($u) && ! $request->routeIs('profilo.codice*', 'password.*', 'logout')) {
            return redirect()->route('profilo.codice');
        }
        // Le pagine che si aprono anche senza accesso restano aperte.
        abort_if($u?->ata() && in_array('auth', $request->route()->gatherMiddleware(), true) && ! $request->routeIs(...self::PAGINE_ATA), 403);

        return $next($request);
    }

    /** Per le API: true se la rotta non è fra quelle aperte al ruolo dell'utente. */
    public static function apiChiusa($u, Request $request): bool
    {
        return $u->ata() && ! in_array(explode('/', Str::after($request->path(), 'api/v1/'))[0], self::API_ATA, true);
    }

    /** Chi entra con Google, SPID o CIE non usa la password temporanea e può non conoscerla. Le API, senza sessione, indicano il metodo. */
    public static function passwordDaCambiare($u, ?string $metodo = null): bool
    {
        return $u->cambio_password && ($metodo ?? session('accesso.metodo', 'password')) === 'password';
    }

    /** Nessuno usa il registro senza un codice fiscale valido, nemmeno chi arriva da un altro registro. */
    public static function fiscaleDaIndicare($u): bool
    {
        return ! CodiceFiscale::valido($u->fiscale());
    }

    public static function codiceDaAttivare($u, ?string $metodo = null): bool
    {
        return DueFattori::obbligatorio($u) && ! DueFattori::sostituito($metodo ?? session('accesso.metodo')) && ! app(DueFattori::class)->attivo($u);
    }

    /** Finché mancano questi passaggi le altre pagine non si aprono e il menu resta nascosto. */
    public static function daCompletare($u, ?string $metodo = null): bool
    {
        return self::passwordDaCambiare($u, $metodo) || self::fiscaleDaIndicare($u) || self::codiceDaAttivare($u, $metodo);
    }

    public static function bloccato($u): ?string
    {
        if (! $u->attivo) {
            return 'Utenza disattivata: rivolgiti alla segreteria.';
        }
        if ($u->ruolo === Ruolo::Docente && ! $u->docente?->inServizio()) {
            return 'Non risulta un contratto in corso: rivolgiti alla segreteria.';
        }

        return null;
    }
}
