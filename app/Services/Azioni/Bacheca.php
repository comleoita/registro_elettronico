<?php

namespace App\Services\Azioni;

use App\Models\Corsi\Annuncio;
use App\Models\Corsi\Commento;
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
        $u = $request->user();
        $corso = $annuncio->corso;
        $this->consenti($annuncio->commentabile($u));
        $dati = $request->validate(['testo' => 'required|string|max:2000', 'risposta_a' => 'nullable|integer']);
        $padre = null;
        if (! empty($dati['risposta_a'])) {
            $padre = $annuncio->commentiPer($u, $corso->gestisce($u))->firstWhere('id', (int) $dati['risposta_a']);
            if (! $padre || $padre->eliminato_il) {
                $this->rifiuta('Il commento a cui rispondi non c\'è più.');
            }
        }
        $citati = Commento::citati($dati['testo'], $corso->nominabili($u));
        $c = $annuncio->messaggi()->create(['testo' => $dati['testo'], 'autore_id' => $u->id, 'risposta_a' => $padre?->id, 'menzioni' => $citati->pluck('nome')->unique()->values()->all() ?: null]);
        $url = route('corsi.show', $corso)."#commento-$c->id";
        $nominati = $citati->pluck('user')->filter()->unique();
        $this->servizio->avvisa($nominati, $u->nominativo.' ti ha nominato - '.$corso->nome, $c->testo, $url);
        if ($padre?->autore_id && ! $nominati->contains($padre->autore_id)) {
            $this->servizio->avvisa([$padre->autore_id], $u->nominativo.' ti ha risposto - '.$corso->nome, $c->testo, $url);
        }

        return $this->fatto('', 'corsi.show', ['corso' => $corso, '#' => "commento-$c->id"]);
    }

    /** Se sotto ci sono risposte resta il posto vuoto, così la conversazione si legge ancora. */
    public function eliminaCommento(Commento $c): void
    {
        if ($c->risposte()->exists()) {
            $c->update(['testo' => '', 'menzioni' => null, 'eliminato_il' => now()]);

            return;
        }
        $padre = $c->risposta_a ? Commento::find($c->risposta_a) : null;
        $c->delete();
        if ($padre?->eliminato_il) {
            $this->eliminaCommento($padre);
        }
    }
}
