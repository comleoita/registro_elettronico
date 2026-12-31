<?php

namespace App\Http\Controllers\Scioperi;

use App\Http\Controllers\Controller;
use App\Models\Scioperi\ClasseSciopero;
use App\Models\Scioperi\Presenza;
use App\Models\Scioperi\Sciopero;
use App\Models\Scioperi\Servizio;
use App\Models\User;
use App\Services\Scioperi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Il giorno dello sciopero: classi, foglio delle firme, presenze e dati finali. */
class GiornataController extends Controller
{
    public function __construct(private Scioperi $scioperi) {}

    private function aperto(Sciopero $s): void
    {
        abort_unless($s->attivo(), 422, 'Lo sciopero è chiuso o revocato.');
    }

    public function classi(Request $request, Sciopero $sciopero)
    {
        $this->aperto($sciopero);
        $dati = $request->validate(['classi' => 'required|array', 'classi.*.decisione' => ['nullable', Rule::in(array_keys(ClasseSciopero::DECISIONI))], 'classi.*.ora' => 'nullable|required_if:classi.*.decisione,entrata,uscita|integer|min:1|max:20'],
            ['classi.*.ora.required_if' => 'Per le classi che entrano più tardi o escono prima indica l\'ora.']);
        if ($errore = $this->scioperi->decidi($sciopero, $dati['classi'])) {
            return back()->withInput()->withErrors($errore);
        }

        return $this->fatto('Decisioni salvate. Le famiglie le vedono solo dopo "Scrivi in agenda".');
    }

    public function comunica(Request $request, Sciopero $sciopero)
    {
        $this->aperto($sciopero);
        $n = $this->scioperi->comunica($sciopero, $request->user());

        return $this->fatto($n ? "Classi avvisate in agenda: $n." : 'Nessuna nuova comunicazione da scrivere in agenda.');
    }

    public function foglio(Sciopero $sciopero)
    {
        return Pdf::loadView('pdf.sciopero_firme', ['s' => $sciopero, 'fogli' => $this->scioperi->foglio($sciopero), 'ata' => $this->scioperi->foglioAta($sciopero)])
            ->setPaper('a3', 'portrait')->download('firme-'.$sciopero->data->format('Ymd').'.pdf');
    }

    public function presenze(Request $request, Sciopero $sciopero)
    {
        $this->aperto($sciopero);
        abort_if($sciopero->data->isFuture(), 422, 'Le presenze si segnano dal giorno dello sciopero.');
        $dati = $request->validate(['persone' => 'required|array|max:2000', 'persone.*' => 'string|max:20', 'stato' => ['required', Rule::in([...array_keys(Presenza::STATI), 'togli'])]], ['persone.required' => 'Scegli almeno una persona.']);
        $n = $this->scioperi->segna($sciopero, $dati['persone'], $dati['stato'] === 'togli' ? null : $dati['stato'], $request->user());

        return $this->fatto("Persone aggiornate: $n.");
    }

    public function servizio(Request $request, Sciopero $sciopero)
    {
        $this->aperto($sciopero);
        $dati = $request->validate(['user_id' => 'required|integer', 'servizio' => 'required|string|max:150']);
        $u = User::where('attivo', true)->find($dati['user_id']);
        abort_unless($u && $sciopero->riguarda($u), 422, 'Lo sciopero non riguarda questa persona.');
        $this->scioperi->assegnaServizio($sciopero, $u, $dati['servizio']);

        return $this->fatto("Avviso inviato a {$u->nominativo}.");
    }

    public function decidi(Request $request, Sciopero $sciopero, Servizio $servizio)
    {
        $this->aperto($sciopero);
        abort_unless($servizio->sciopero_id === $sciopero->id, 404);
        abort_unless($servizio->sostituzione_chiesta_il && ! $servizio->esito, 422, 'Non c\'è una richiesta da decidere.');
        $this->scioperi->decidiSostituzione($sciopero, $servizio, $request->boolean('si'));

        return $this->fatto('Risposta inviata.');
    }

    public function togli(Sciopero $sciopero, Servizio $servizio)
    {
        $this->aperto($sciopero);
        abort_unless($servizio->sciopero_id === $sciopero->id, 404);
        $servizio->delete();

        return $this->fatto('Persona tolta dai servizi da garantire.');
    }

    public function chiudi(Request $request, Sciopero $sciopero)
    {
        $this->aperto($sciopero);
        abort_if($sciopero->data->isFuture(), 422, 'Si chiude dal giorno dello sciopero.');
        $dati = $request->validate(['trattenute' => 'nullable|numeric|min:0|max:99999999']);
        $dubbi = $this->scioperi->persone($sciopero)->where('stato', 'verificare')->count();
        if ($dubbi) {
            return back()->withErrors("Persone ancora da verificare: $dubbi. Segna per ciascuna se era presente, in sciopero o assente per altro motivo.");
        }
        $this->scioperi->chiudi($sciopero, $request->user(), isset($dati['trattenute']) ? (float) $dati['trattenute'] : null);

        return $this->fatto('Sciopero chiuso: i numeri qui sotto sono quelli definitivi.');
    }

    public function nominativi(Sciopero $sciopero)
    {
        abort_unless($sciopero->stato === 'chiuso', 422, 'Prima chiudi lo sciopero.');
        $this->scioperi->eliminaNominativi($sciopero);

        return $this->fatto('Nominativi eliminati: restano solo i numeri.');
    }

    public function notizia(Request $request, Sciopero $sciopero)
    {
        abort_unless($sciopero->stato === 'chiuso' && modulo('sito'), 422, 'Prima chiudi lo sciopero.');
        $c = $this->scioperi->notizia($sciopero, $request->user());

        return $request->user()->gestisceSito() ? $this->fatto('Notizia in bozza: controllala e pubblicala.', 'gestione-sito.contenuti.modifica', $c) : $this->fatto('Notizia in bozza: la pubblica chi cura il sito.');
    }
}
