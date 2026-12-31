<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Sito\Contatto;
use App\Services\MessaggiSito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Pagina pubblica di un modulo di contatto. */
class ContattoController extends Controller
{
    /** Messaggi accettati in un'ora da un modulo: oltre è quasi certamente un abuso. */
    private const ALL_ORA = 60;

    public function mostra(string $slug)
    {
        return view('sito.contatti.pagina', ['m' => Contatto::visibili()->where('slug', $slug)->firstOrFail()]);
    }

    public function invia(Request $request, string $slug, MessaggiSito $messaggi)
    {
        $c = Contatto::visibili()->where('slug', $slug)->firstOrFail();
        $grazie = redirect()->route('sito.contatto', $c->slug)->with('inviato', true);
        // Campo nascosto alle persone: lo compilano solo i programmi, a cui non si dice che sono stati scoperti.
        if (filled($request->input('sito_web'))) {
            return $grazie;
        }
        try {
            $d = $request->validate([
                'nome' => 'required|string|max:120', 'email' => 'required|string|email:rfc|max:190',
                'telefono' => [$c->telefono === 'obbligatorio' ? 'required' : 'nullable', 'string', 'max:30', 'regex:#^[0-9+()./ -]{5,30}$#'],
                'argomento' => $c->argomenti ? ['required', 'string', Rule::in($c->argomenti)] : 'exclude',
                'testo' => 'required|string|min:5|max:5000', 'informativa' => 'accepted',
            ], [
                'testo.required' => 'Scrivi il messaggio.', 'testo.min' => 'Il messaggio è troppo breve.', 'telefono.regex' => 'Il numero di telefono non è valido.',
                'informativa.accepted' => 'Per inviare il messaggio conferma di aver letto l\'informativa sulla privacy.',
            ], ['testo' => 'messaggio', 'nome' => 'nome e cognome']);
        } catch (ValidationException $e) {
            // Il modulo può stare in fondo a un'altra pagina: gli errori si vedono sempre nella sua.
            throw $e->redirectTo($c->indirizzo());
        }
        if (RateLimiter::tooManyAttempts("contatto:$c->id", self::ALL_ORA)) {
            return redirect()->route('sito.contatto', $c->slug)->withInput()->withErrors('Sono arrivati troppi messaggi: riprova più tardi.');
        }
        RateLimiter::hit("contatto:$c->id", 3600);
        unset($d['informativa']);
        if ($c->telefono === 'no') {
            unset($d['telefono']);
        }
        $messaggi->ricevi($c, $d);

        return $grazie;
    }
}
