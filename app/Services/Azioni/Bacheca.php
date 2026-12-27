<?php

namespace App\Services\Azioni;

use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Corso;
use App\Services\ClasseVirtuale;
use Illuminate\Http\Request;

/** Classe virtuale: annunci e commenti. Vale per le pagine e per le API. */
class Bacheca extends Azione
{
    public function __construct(private ClasseVirtuale $servizio) {}

    public function valida(Request $request): array
    {
        $dati = $request->validate(['testo' => 'required|string|max:50000', 'allegati' => 'nullable|array|max:10', 'allegati.*' => self::REGOLE_FILE]);

        return ['testo' => $dati['testo'], 'commenti' => $request->boolean('commenti'), 'in_alto' => $request->boolean('in_alto')];
    }

    public function pubblica(Request $request, Corso $corso): Esito
    {
        $this->consenti($corso->gestisce($request->user()));
        $a = $corso->annunci()->make($this->valida($request) + ['autore_id' => $request->user()->id]);
        if ($a->testo === null) {
            $this->rifiuta('Scrivi il testo dell\'annuncio.');
        }
        $a->save();
        $this->allega($request, $a);
        $this->servizio->avvisa($corso->alunni()->pluck('user_id'), 'Nuovo annuncio - '.$corso->nome, trim(html_entity_decode(strip_tags(str_replace('</p>', ' ', $a->testo)))), route('corsi.show', $corso));

        return $this->fatto('Annuncio pubblicato.', 'corsi.show', $corso);
    }

    public function commenta(Request $request, Annuncio $annuncio): Esito
    {
        $this->consenti($annuncio->commentabile($request->user()));
        $annuncio->messaggi()->create($request->validate(['testo' => 'required|string|max:2000']) + ['autore_id' => $request->user()->id]);

        return $this->fatto('', 'corsi.show', ['corso' => $annuncio->corso, '#' => "annuncio-{$annuncio->id}"]);
    }
}
