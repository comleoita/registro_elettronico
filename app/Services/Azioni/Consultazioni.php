<?php

namespace App\Services\Azioni;

use App\Models\Consultazione;
use App\Support\Campi;
use Illuminate\Http\Request;

/** Consultazioni ricevute e risposte. Vale per le pagine e per le API. */
class Consultazioni extends Azione
{
    public function index(Request $request): array
    {
        $u = $request->user();
        $oggi = today()->format('Y-m-d');
        $ricevute = Consultazione::ricevuteDa($u)->where('anno_scolastico_id', anno_corrente()?->id)->orderByDesc('chiude')->orderByDesc('id')->get();

        return [
            'ricevute' => $ricevute, 'daFare' => Consultazione::daCompilare($u)->pluck('id'), 'oggi' => $oggi,
            'gestite' => $u->gestione() ? Consultazione::where('anno_scolastico_id', anno_corrente()?->id)->orderByDesc('id')->paginate(20) : null,
        ];
    }

    public function show(Request $request, Consultazione $consultazione): array
    {
        $u = $request->user();
        $c = $consultazione;
        $mia = $c->destinatari()->where('user_id', $u->id)->first();
        $destinatario = $mia && $c->pubblicata_il && $c->apre <= today();
        $this->consenti($u->gestione() || $destinatario);
        $esiti = $u->gestione() ? $c->pubblicata_il && $c->esitiLeggibili() : $c->esiti_pubblici && $c->chiusa() && $c->partecipazione()[0] >= $c->soglia;

        return [
            'c' => $c, 'gestione' => $u->gestione(), 'puoRispondere' => $destinatario && $c->aperta() && ! $mia->risposto, 'risposto' => (bool) $mia?->risposto,
            'esiti' => $esiti ? $c->esiti($u->gestione()) : null, 'partecipazione' => $c->partecipazione(), 'perRuolo' => $u->gestione() ? $c->partecipazionePerRuolo() : [],
        ];
    }

    public function rispondi(Request $request, Consultazione $consultazione): Esito
    {
        $u = $request->user();
        $this->consenti($consultazione->destinatari()->where('user_id', $u->id)->exists());
        if (! $consultazione->aperta()) {
            $this->rifiuta('La consultazione non è aperta.');
        }
        [$regole, $nomi] = Campi::validazione($consultazione->domande);
        $dati = $request->validate($regole, [], $nomi);
        $risposte = Campi::risposte($consultazione->domande, $dati['risposte'] ?? []);
        if (! $risposte) {
            $this->rifiuta('Rispondi ad almeno una domanda.');
        }

        return $consultazione->rispondi($u, $risposte) ? $this->fatto('Grazie, le tue risposte sono state registrate.', 'moduli.consultazioni.show', $consultazione) : $this->rifiuta('Hai già risposto: le risposte non si possono cambiare.');
    }
}
