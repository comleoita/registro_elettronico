<?php

namespace App\Services\Azioni;

use App\Models\Corsi\Corso;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Griglia;
use App\Models\User;
use App\Services\CorrezioneQuiz;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/** Classe virtuale: materiali, compiti e quiz. Vale per le pagine e per le API. */
class ElementiCorso extends Azione
{
    public function __construct(private CorrezioneQuiz $quiz) {}

    /** Elementi che l'utente può vedere, senza una richiesta per riga. */
    private function visibili(Corso $corso, User $u, array $con = []): Collection
    {
        $q = $corso->elementi()->with($con + ['destinatari', 'argomento']);
        if ($u->famiglia()) {
            $alunni = $corso->alunniDi($u);
            $q->with(['consegne' => fn ($c) => $c->whereIn('alunno_id', $alunni->pluck('id'))])
                ->whereIn('id', $alunni->flatMap(fn ($a) => Elemento::where('corso_id', $corso->id)->assegnatiA($a)->pluck('id'))->unique());
        } else {
            $q->withCount(['consegne as consegnati' => fn ($c) => $c->whereIn('stato', ['consegnata', 'restituita'])->whereNotNull('consegnata_il'), 'consegne as attesa' => fn ($c) => $c->where('stato', 'consegnata')])
                ->when(! $corso->insegna($u), fn ($w) => $w->pubblicati());
        }

        return $q->get()->each(fn ($e) => $e->setRelation('corso', $corso));
    }

    public function lezioni(Request $request, Corso $corso): array
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));

        return ['corso' => $corso, 'gestisce' => $corso->gestisce($u), 'argomenti' => $corso->argomenti, 'elementi' => $this->visibili($corso, $u, ['materiale.allegati', 'allegati'])->groupBy(fn ($e) => $e->argomento_id ?? 0)];
    }

    public function compiti(Request $request, Corso $corso): array
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));
        $elementi = $this->visibili($corso, $u)->whereIn('tipo', ['compito', 'quiz'])->sortBy(fn ($e) => $e->scadenza?->timestamp ?? PHP_INT_MAX);
        // Prima ciò che è ancora aperto, dal più vicino; poi i passati, dal più recente.
        [$passati, $attivi] = $elementi->partition(fn ($e) => $e->pubblicato() && $e->scaduto());

        return ['corso' => $corso, 'gestisce' => $corso->gestisce($u), 'attivi' => $attivi->values(), 'passati' => $passati->reverse()->values(), 'totale' => $u->famiglia() ? 0 : $corso->alunni()->count()];
    }

    public function show(Request $request, Elemento $elemento): array
    {
        $u = $request->user();
        $corso = $elemento->corso;
        $this->consenti($elemento->vede($u));
        $dati = ['elemento' => $elemento->load(['allegati', 'materiale.allegati', 'argomento', 'autore', 'domande']), 'corso' => $corso, 'gestisce' => $corso->gestisce($u), 'quiz' => $this->quiz];
        if ($u->famiglia()) {
            $suoi = $u->alunniSeguiti()->filter(fn ($a) => $elemento->assegnatoA($a))->values();
            $a = $suoi->firstWhere('id', $request->integer('alunno')) ?? $suoi->first();
            $c = $elemento->consegne()->with(['allegati', 'votoRegistro'])->where('alunno_id', $a->id)->first();
            $c?->setRelation('elemento', $elemento);

            return $dati + ['alunno' => $a, 'figli' => $suoi, 'consegna' => $c, 'studente' => $u->alunno?->is($a) ?? false,
                'messaggi' => $u->alunno && $c ? $c->messaggi()->with('autore')->get() : collect(),
                'tentativi' => $elemento->tipo === 'quiz' ? $elemento->tentativi()->where('alunno_id', $a->id)->get()->each(fn ($t) => $t->setRelation('elemento', $elemento)) : collect()];
        }
        $alunni = $elemento->alunni();
        $consegne = $elemento->consegne()->with('votoRegistro')->get()->each(fn ($c) => $c->setRelation('elemento', $elemento))->keyBy('alunno_id');

        return $dati + [
            'alunni' => $alunni, 'consegne' => $consegne, 'cattedra' => $corso->gestisce($u) ? $corso->cattedraVoti($u) : null, 'griglie' => Griglia::where('user_id', $u->id)->orderBy('nome')->get(),
            'tentativi' => $elemento->tipo === 'quiz' ? $elemento->tentativi()->get()->groupBy('alunno_id') : collect(),
        ];
    }
}
