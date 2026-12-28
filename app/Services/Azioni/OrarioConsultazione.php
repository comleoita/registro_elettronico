<?php

namespace App\Services\Azioni;

use App\Models\Aula;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\GruppoClasse;
use App\Models\OrarioLezione;
use App\Services\Orario\Problema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Orario delle lezioni come lo può vedere ciascuno. Vale per le pagine e per le API. */
class OrarioConsultazione extends Azione
{
    /** Solo il personale vede le ore di sostegno: per tutti gli altri rivelerebbero la presenza di alunni seguiti. */
    private function interno(): bool
    {
        return (bool) auth()->user()?->personale();
    }

    public function lezioni(): Builder
    {
        return OrarioLezione::correnti()->when(! $this->interno(), fn ($q) => $q->whereHas('cattedra', fn ($c) => $c->senzaSostegno()));
    }

    /** @return array{classe: Collection, docente: Collection, aula: Collection} */
    public function soggetti(): array
    {
        $cattedre = Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->select('id'))->when(! $this->interno(), fn ($q) => $q->senzaSostegno());

        return [
            'classe' => Classe::correnti()->get()->mapWithKeys(fn ($c) => [$c->id => $c->nome]),
            'docente' => Docente::where(fn ($q) => $q->whereIn('id', (clone $cattedre)->select('docente_id'))->orWhereHas('disposizioni'))->orderBy('cognome')->orderBy('nome')->get()->mapWithKeys(fn ($d) => [$d->id => $d->nominativo]),
            'aula' => Aula::where('attiva', true)->orderBy('nome')->pluck('nome', 'id'),
        ];
    }

    public function filtra(Builder $q, string $tipo, int $id): Builder
    {
        return match ($tipo) {
            'classe' => $q->whereRelation('cattedra', 'classe_id', $id),
            'docente' => $q->whereRelation('cattedra', 'docente_id', $id),
            default => $q->where('aula_id', $id),
        };
    }

    /** Ore a disposizione per docente, come "giorno-ora". */
    public function disposizioni(?int $docente = null): Collection
    {
        return ! modulo('sostituzioni') ? collect() : Disposizione::when($docente, fn ($q) => $q->where('docente_id', $docente))->get()->groupBy('docente_id')->map(fn ($x) => $x->map(fn ($d) => "$d->giorno-$d->ora")->flip());
    }

    public function proprioGruppo(Request $request, Classe $classe): ?int
    {
        $alunno = $request->user()?->famiglia() && $classe->articolata() ? $request->user()->alunniSeguiti()->first(fn ($a) => $a->classe?->is($classe)) : null;

        return $alunno ? $classe->gruppoDi($alunno)?->id : null;
    }

    /** Lezioni di tutta la classe e del gruppo indicato, senza quelle degli altri gruppi. */
    public function delGruppo(Collection $lezioni, ?GruppoClasse $gruppo): Collection
    {
        return $gruppo ? $lezioni->filter(fn ($l) => in_array($l->cattedra->gruppo_id, [null, $gruppo->id], true))->values() : $lezioni;
    }

    public function giorni(Collection $lezioni): array
    {
        $attivi = array_unique([...array_map('intval', Problema::regole()['giorni']), ...$lezioni->pluck('giorno')->all()]);

        return array_intersect_key(config('registro.giorni'), array_flip($attivi));
    }
}
