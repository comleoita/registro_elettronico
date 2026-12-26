<?php

namespace App\Services;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\GruppoClasse;
use App\Models\Indirizzo;
use App\Models\Materia;
use App\Models\OrarioLezione;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Classi articolate: creazione dei gruppi dagli indirizzi scelti, posti da coprire e assegnazione delle cattedre. */
class Articolazione
{
    /** Un gruppo per ogni indirizzo non ancora presente, con nome e ore ricavati dal quadro orario. */
    public function crea(Classe $classe, array $indirizzi): void
    {
        DB::transaction(function () use ($classe, $indirizzi) {
            $presenti = $classe->gruppi()->get();
            foreach (Indirizzo::findMany($indirizzi)->sortBy(fn ($i) => array_search($i->id, $indirizzi)) as $i) {
                if ($presenti->contains('indirizzo_id', $i->id)) {
                    continue;
                }
                $nome = $i->nome_breve;
                for ($n = 2; $presenti->contains(fn ($g) => mb_strtolower($g->nome) === mb_strtolower($nome)); $n++) {
                    $nome = mb_substr($i->nome_breve, 0, 37)." $n";
                }
                $presenti->push($classe->gruppi()->create(['nome' => $nome, 'indirizzo_id' => $i->id, 'ore_settimanali' => $i->oreAnno($classe->anno)]));
            }
        });
        $classe->unsetRelation('gruppi');
    }

    /**
     * Posti da coprire: le materie comuni una volta sola per tutta la classe, le altre per ogni gruppo.
     * Una cattedra non coerente con la scelta (di tutta la classe per una materia separata, o viceversa) copre comunque
     * le ore dei suoi studenti e viene segnalata in $fuori().
     *
     * @return Collection<int, object{chiave: string, materia: string, materia_id: ?int, gruppo: ?GruppoClasse, ore: int, scoperte: int, codici: list<string>, scelta: bool, cattedre: Collection}>
     */
    public function posti(Classe $classe): Collection
    {
        $materie = Materia::pluck('id', 'nome');
        $tutte = $classe->cattedre->reject(fn ($c) => $c->sostegno() || in_array($c->tipo, ['compresenza', 'potenziamento'], true))->groupBy('materia_id');
        $posti = collect();
        foreach ($classe->quadroArticolato() as $m) {
            $id = $materie[$m->materia] ?? null;
            $qui = $tutte[$id] ?? collect();
            $perTutti = (int) $qui->whereNull('gruppo_id')->sum('ore_settimanali');
            $diGruppo = $m->righe->map(fn ($r, $g) => (int) $qui->where('gruppo_id', $g)->sum('ore_settimanali'));
            $aggiungi = function (?GruppoClasse $g, int $ore, int $coperte, $riga) use ($posti, $m, $id, $qui, $classe) {
                $posti->push((object) ['chiave' => $id.'-'.($g->id ?? 0), 'materia' => $m->materia, 'materia_id' => $id, 'gruppo' => $g, 'ore' => $ore, 'scoperte' => max(0, $ore - $coperte),
                    'codici' => $riga->codici(), 'scelta' => str_starts_with($riga->ore($classe->anno), '0-'), 'cattedre' => $qui->filter(fn ($c) => $c->gruppo_id === $g?->id)]);
            };
            $comuni = 0;
            if ($m->insieme) {
                $comuni = $m->comune->oreProposte($classe->anno);
                // Se la materia era assegnata ai singoli gruppi, le ore presenti in tutti sono già coperte.
                $spostate = min(max(0, $comuni - $perTutti), $diGruppo->min());
                $aggiungi(null, $comuni, $perTutti + $spostate, $m->comune);
                $diGruppo = $diGruppo->map(fn ($n) => $n - $spostate);
            }
            foreach ($m->righe as $g => $riga) {
                $ore = $riga->oreProposte($classe->anno) - $comuni;
                if ($ore > 0) {
                    $aggiungi($classe->gruppi->firstWhere('id', $g), $ore, $diGruppo[$g] + ($m->insieme ? max(0, $perTutti - $comuni) : $perTutti), $riga);
                }
            }
        }

        return $posti->sortBy(fn ($p) => $p->gruppo ? 1 + $classe->gruppi->search(fn ($g) => $g->is($p->gruppo)) : 0)->values();
    }

    /** Cattedre che non rispettano la scelta fatta per la materia, con i gruppi a cui si possono passare (vuoto: tutta la classe). */
    public function fuori(Classe $classe): Collection
    {
        $quadro = $classe->quadroArticolato();

        return $classe->cattedre->map(function ($c) use ($quadro, $classe) {
            $m = $quadro[$c->materia->nome] ?? null;
            if (! $m || $c->sostegno() || $c->tipo === 'potenziamento') {
                return null;
            }
            $extra = $m->insieme && $c->gruppo_id && $m->righe->get($c->gruppo_id)?->oreProposte($classe->anno) > $m->comune->oreProposte($classe->anno);

            return match (true) {
                ! $m->insieme && ! $c->gruppo_id => (object) ['cattedra' => $c, 'gruppi' => $classe->gruppi->whereIn('id', $m->righe->keys())],
                $m->insieme && $c->gruppo_id && ! $extra => (object) ['cattedra' => $c, 'gruppi' => collect()],
                default => null,
            };
        })->filter()->values();
    }

    /** Assegna un docente alle ore scoperte di ogni posto indicato. @param array<string, int|string|null> $scelte chiave del posto => docente */
    public function assegna(Classe $classe, array $scelte): int
    {
        return DB::transaction(function () use ($classe, $scelte) {
            $n = 0;
            foreach ($this->posti($classe) as $p) {
                $docente = empty($scelte[$p->chiave]) ? null : Docente::where('attivo', true)->find($scelte[$p->chiave]);
                if (! $docente || ! $p->materia_id || (! $p->scoperte && ! $p->scelta)) {
                    continue;
                }
                $chiave = ['docente_id' => $docente->id, 'classe_id' => $classe->id, 'materia_id' => $p->materia_id, 'gruppo_id' => $p->gruppo?->id];
                $c = Cattedra::firstOrNew($chiave, ['tipo' => 'titolare', 'ore_settimanali' => 0, 'classe_concorso_id' => $docente->classe_concorso_id]);
                $c->ore_settimanali += $p->scoperte ?: $p->ore;
                $c->save();
                $n++;
            }
            $classe->unsetRelation('cattedre');

            return $n;
        });
    }

    /** Passa una cattedra a un gruppo o a tutta la classe. @return string|null il motivo per cui non si può */
    public function sposta(Cattedra $cattedra, ?GruppoClasse $gruppo): ?string
    {
        $uguale = Cattedra::where($cattedra->only(['docente_id', 'classe_id', 'materia_id']))->where('gruppo_id', $gruppo?->id)->whereKeyNot($cattedra->id)->exists();
        if ($uguale) {
            return 'Il docente ha già questa materia '.($gruppo ? "nel gruppo {$gruppo->nome}" : 'per tutta la classe').': rimuovi la cattedra che non serve.';
        }
        $nuova = $cattedra->replicate()->setRelation('gruppo', $gruppo)->setRelation('materia', $cattedra->materia);
        $nuova->gruppo_id = $gruppo?->id;
        foreach ($cattedra->orario as $o) {
            if ($urto = $this->sovrapposta($nuova, $o->giorno, $o->ora, $cattedra->id)) {
                return config('registro.giorni')[$o->giorno]." alla {$o->ora}ª ora {$urto->materia_gruppo} ha gli stessi studenti: togli prima quell'ora dall'orario.";
            }
        }
        $cattedra->update(['gruppo_id' => $gruppo?->id]);

        return null;
    }

    /** Lezione già in orario con gli stessi studenti. Compresenze, sostegno e gruppi in parallelo possono coincidere. */
    public function sovrapposta(Cattedra $c, int $giorno, int $ora, ?int $esclusa = null): ?Cattedra
    {
        $affianca = fn (Cattedra $x) => $x->sostegno() || in_array($x->tipo, ['compresenza', 'potenziamento'], true);
        if ($affianca($c)) {
            return null;
        }

        return OrarioLezione::where(['giorno' => $giorno, 'ora' => $ora])->with('cattedra.materia')
            ->whereHas('cattedra', fn ($q) => $q->where('classe_id', $c->classe_id)->whereNotIn('id', array_filter([$c->id, $esclusa])))->get()->pluck('cattedra')
            ->first(fn ($x) => ! $affianca($x) && ($x->gruppo_id !== null || $c->gruppo_id !== null) && ! $x->separataDa($c) && ! ($c->gruppo_parallelo && $c->gruppo_parallelo === $x->gruppo_parallelo));
    }
}
