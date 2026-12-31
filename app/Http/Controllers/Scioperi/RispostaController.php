<?php

namespace App\Http\Controllers\Scioperi;

use App\Http\Controllers\Controller;
use App\Models\Scioperi\Risposta;
use App\Models\Scioperi\Sciopero;
use App\Services\Scioperi;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pagina di chi lavora a scuola: vede e scrive solo la propria scelta. */
class RispostaController extends Controller
{
    public function __construct(private Scioperi $scioperi) {}

    private function consentita(Request $request, Sciopero $s): void
    {
        $this->consenti($s->riguarda($request->user()) && ($s->invitati_il !== null || $s->servizi()->where('user_id', $request->user()->id)->exists()));
    }

    public function show(Request $request, Sciopero $sciopero)
    {
        $this->consentita($request, $sciopero);
        $scelta = $sciopero->risposte()->where('user_id', $request->user()->id)->first()?->scelta;
        $servizio = $sciopero->servizi()->where('user_id', $request->user()->id)->first();

        return view('scioperi.risposta', ['s' => $sciopero, 'scelta' => $scelta, 'servizio' => $servizio, 'chiede' => $this->scioperi->puoChiedereSostituzione($sciopero, $servizio, $scelta)]);
    }

    public function store(Request $request, Sciopero $sciopero)
    {
        $this->consentita($request, $sciopero);
        abort_unless($sciopero->siRisponde(), 422, 'Non si può più rispondere.');
        $scelta = $request->validate(['scelta' => ['required', Rule::in(array_keys(Risposta::SCELTE))]])['scelta'];
        if ($errore = $this->scioperi->rispondi($sciopero, $request->user(), $scelta)) {
            return back()->withErrors($errore);
        }

        return $this->fatto('Risposta registrata.');
    }

    public function sostituzione(Request $request, Sciopero $sciopero)
    {
        $this->consentita($request, $sciopero);
        $x = $sciopero->servizi()->where('user_id', $request->user()->id)->first();
        abort_unless($this->scioperi->puoChiedereSostituzione($sciopero, $x, $sciopero->risposte()->where('user_id', $request->user()->id)->first()?->scelta), 422, 'La sostituzione non si può più chiedere.');
        $this->scioperi->chiediSostituzione($sciopero, $x);

        return $this->fatto('Richiesta inviata: avrai risposta entro 24 ore.');
    }
}
