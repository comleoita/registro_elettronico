<?php

namespace App\Services;

use App\Http\Middleware\ControllaUtente;
use App\Models\LogAttivita;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Passaggi comuni a tutti gli accessi: controllo dell'utenza, codice temporaneo, apertura della sessione. */
class Accesso
{
    private const ATTESA = 'accesso.attesa';

    private const MINUTI = 10;

    public function __construct(private DueFattori $dueFattori) {}

    /** L'identità è verificata (password, Google o SPID/CIE); la sessione si apre solo dopo l'eventuale codice. */
    public function identificato(Request $request, User $u, string $metodo): RedirectResponse
    {
        if ($motivo = ControllaUtente::bloccato($u)) {
            throw ValidationException::withMessages(['username' => $motivo])->redirectTo(route('login'));
        }
        if (! DueFattori::sostituito($metodo) && $this->dueFattori->attivo($u)) {
            $request->session()->regenerate();
            $request->session()->put(self::ATTESA, ['utente' => $u->id, 'metodo' => $metodo, 'versione' => self::versione($u), 'dal' => now()->getTimestamp()]);

            return redirect()->route('accesso.codice');
        }

        return $this->entra($request, $u, $metodo);
    }

    /** La persona è identificata ma ha più utenze: ne sceglie una. */
    public function proponi(Request $request, Collection $utenti, string $metodo): void
    {
        $request->session()->regenerate();
        $request->session()->put('accesso.proposte', ['utenti' => $utenti->pluck('id')->all(), 'metodo' => $metodo, 'dal' => now()->getTimestamp()]);
    }

    /** @return Collection<int, User> */
    public function proposti(Request $request): Collection
    {
        $p = $request->session()->get('accesso.proposte');

        return $p && $p['dal'] >= now()->subMinutes(self::MINUTI)->getTimestamp() ? User::whereIn('id', $p['utenti'])->where('attivo', true)->orderBy('id')->get() : collect();
    }

    /** Utente che ha superato il primo passaggio e deve ancora indicare il codice. */
    public function inAttesa(Request $request): ?User
    {
        $a = $request->session()->get(self::ATTESA);
        if (! $a || $a['dal'] < now()->subMinutes(self::MINUTI)->getTimestamp()) {
            return null;
        }
        $u = User::find($a['utente']);

        return $u && hash_equals($a['versione'], self::versione($u)) && ! ControllaUtente::bloccato($u) ? $u : null;
    }

    public function completa(Request $request, User $u): RedirectResponse
    {
        return $this->entra($request, $u, $request->session()->get(self::ATTESA)['metodo']);
    }

    public function dimentica(Request $request): void
    {
        $request->session()->forget(self::ATTESA);
    }

    private function entra(Request $request, User $u, string $metodo): RedirectResponse
    {
        $this->dimentica($request);
        Auth::login($u);
        $request->session()->regenerate();
        $request->session()->put('accesso.metodo', $metodo);
        self::fissaVersione($request, $u);
        $u->forceFill(['ultimo_accesso' => now()])->saveQuietly();
        LogAttivita::scrivi('login', $u, $metodo === 'password' ? [] : ['con' => $metodo]);
        app(CambioDirigente::class)->entrato($u);

        return redirect()->intended(route('home'));
    }

    /** Cambia con la password: chiude le sessioni aperte prima, qualunque sia il modo in cui sono conservate. */
    public static function versione(User $u): string
    {
        return hash_hmac('sha256', $u->id.'|'.$u->getAuthPassword(), config('app.key'));
    }

    public static function fissaVersione(Request $request, User $u): void
    {
        $request->session()->put('accesso.versione', ['utente' => $u->id, 'valore' => self::versione($u)]);
    }

    public static function versioneValida(Request $request, User $u): bool
    {
        $v = $request->session()->get('accesso.versione');
        if (($v['utente'] ?? null) !== $u->id) {
            self::fissaVersione($request, $u); // Sessione aperta prima dell'introduzione del controllo.

            return true;
        }

        return hash_equals($v['valore'], self::versione($u));
    }
}
