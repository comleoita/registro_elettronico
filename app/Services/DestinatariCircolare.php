<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Alunno;
use App\Models\Cattedra;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Docente;
use App\Models\GruppoClasse;
use App\Models\Incarico;
use App\Models\Materia;
use App\Models\Plesso;
use App\Models\RegolaDestinatari;
use App\Models\User;
use Illuminate\Support\Collection;

/** Traduce i gruppi scelti nell'editor nell'elenco degli utenti che ricevono la circolare. */
class DestinatariCircolare
{
    /** @param iterable<object{gruppo:string,riferimento_id:?int}> $regole */
    public function utenti(iterable $regole): Collection
    {
        $ids = collect($regole)->flatMap(fn ($r) => $this->regola($r->gruppo, $r->riferimento_id));

        return User::whereIn('id', $ids->filter()->unique())->where('attivo', true)->pluck('id');
    }

    public function aggiorna(Circolare $c): int
    {
        // syncWithoutDetaching conserva le prese visione già registrate.
        $esito = $c->destinatari()->syncWithoutDetaching($this->utenti($c->regole()->get()));

        return count($esito['attached']);
    }

    private function regola(string $gruppo, ?int $id): Collection
    {
        return match ($gruppo) {
            'sito_web' => collect(),
            'tutti' => User::pluck('id'),
            'docenti' => $this->docenti(Docente::query()),
            'docenti_determinato' => $this->docenti(Docente::where('tempo_determinato', true)),
            'coordinatori' => $this->docenti(Docente::whereIn('id', Classe::correnti()->reorder()->whereNotNull('coordinatore_id')->select('coordinatore_id'))),
            'segreteria' => User::where('ruolo', Ruolo::Segreteria)->pluck('id'),
            'ata' => User::whereIn('ruolo', [Ruolo::Segreteria, Ruolo::Ata])->pluck('id'),
            'collaboratori' => User::where('ruolo', Ruolo::Ata)->pluck('id'),
            'dirigenza' => User::whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])->pluck('id'),
            'studenti' => $this->iscritti()->pluck('user_id'),
            'genitori' => $this->genitori($this->iscritti()),
            'plesso_docenti' => $this->docentiDi($this->cattedreIn('sede', Plesso::find($id)?->nome)),
            'plesso_studenti' => $this->iscrittiIn('sede', Plesso::find($id)?->nome)->pluck('user_id'),
            'plesso_genitori' => $this->genitori($this->iscrittiIn('sede', Plesso::find($id)?->nome)),
            'ordine_docenti' => $this->docentiDi($this->cattedreIn('ordine', RegolaDestinatari::ordine($id))),
            'ordine_studenti' => $this->iscrittiIn('ordine', RegolaDestinatari::ordine($id))->pluck('user_id'),
            'ordine_genitori' => $this->genitori($this->iscrittiIn('ordine', RegolaDestinatari::ordine($id))),
            'classe_docenti' => $this->docentiDi(Cattedra::where('classe_id', $id)),
            'classe_studenti' => $this->iscritti($id)->pluck('user_id'),
            'classe_genitori' => $this->genitori($this->iscritti($id)),
            'gruppo_docenti' => $this->docentiDi(Cattedra::where('classe_id', GruppoClasse::find($id)?->classe_id)->where(fn ($q) => $q->whereNull('gruppo_id')->orWhere('gruppo_id', $id))),
            'gruppo_studenti' => $this->iscritti(gruppoId: $id)->pluck('user_id'),
            'gruppo_genitori' => $this->genitori($this->iscritti(gruppoId: $id)),
            'classe_rappresentanti' => $this->rappresentanti(['rappresentante_genitori', 'rappresentante_studenti'], $id ?? 0),
            'classe_rappresentanti_genitori' => $this->rappresentanti(['rappresentante_genitori'], $id ?? 0),
            'classe_rappresentanti_studenti' => $this->rappresentanti(['rappresentante_studenti'], $id ?? 0),
            'rappresentanti_genitori' => $this->rappresentanti(['rappresentante_genitori']),
            'rappresentanti_studenti' => $this->rappresentanti(['rappresentante_studenti']),
            'rappresentanti_istituto', 'consulta', 'consiglio_istituto', 'rsu' => Incarico::attivi()->where('tipo', $gruppo === 'rappresentanti_istituto' ? 'rappresentante_istituto' : $gruppo)->pluck('user_id'),
            'materia_docenti' => $this->docentiDi(Cattedra::when(Materia::tipoDi((int) $id) !== 'civica', fn ($q) => $q->where('materia_id', $id))->whereIn('classe_id', Classe::correnti()->reorder()->select('id'))),
            'docente' => $this->docenti(Docente::where('id', $id)),
            'alunno' => Alunno::where('id', $id)->pluck('user_id'),
            'alunno_genitori' => $this->genitori(Alunno::where('id', $id)),
            default => collect(),
        };
    }

    /** Cattedre e studenti delle classi di un plesso o di un ordine di scuola. */
    private function cattedreIn(string $campo, ?string $valore)
    {
        return Cattedra::whereIn('classe_id', Classe::correnti()->reorder()->where($campo, $valore ?? '')->select('id'));
    }

    private function iscrittiIn(string $campo, ?string $valore)
    {
        return $this->iscritti()->whereHas('iscrizioni', fn ($q) => $q->whereIn('classe_id', Classe::correnti()->reorder()->where($campo, $valore ?? '')->select('id'))
            ->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', today()->format('Y-m-d'))));
    }

    /** Rappresentanti in carica, solo se loro o i loro figli frequentano ancora la classe. */
    private function rappresentanti(array $tipi, ?int $classeId = null): Collection
    {
        $incarichi = Incarico::attivi()->whereIn('tipo', $tipi)->when($classeId !== null, fn ($q) => $q->where('classe_id', $classeId))->get();
        $presenti = $incarichi->pluck('classe_id')->unique()->mapWithKeys(function ($id) {
            $alunni = $this->iscritti($id)->with('genitori')->get();

            return [$id => $alunni->pluck('user_id')->concat($alunni->flatMap->genitori->pluck('user_id'))->filter()];
        });

        return $incarichi->filter(fn ($i) => $presenti[$i->classe_id]->contains($i->user_id))->pluck('user_id')->values();
    }

    private function docenti($query): Collection
    {
        return $query->where('attivo', true)->with('contratti')->get()->filter->inServizio()->pluck('user_id');
    }

    /** Titolari e supplenti in servizio oggi sulle cattedre indicate. */
    private function docentiDi($cattedre): Collection
    {
        $lista = $cattedre->valideIl()->with(['sostituzioni' => fn ($q) => $q->valideIl()])->get();
        $ids = $lista->pluck('docente_id')->merge($lista->flatMap->sostituzioni->pluck('supplente_id'))->unique();

        return $this->docenti(Docente::whereIn('id', $ids));
    }

    private function iscritti(?int $classeId = null, ?int $gruppoId = null)
    {
        $oggi = today()->format('Y-m-d');

        return Alunno::whereHas('iscrizioni', fn ($q) => $q
            ->when($gruppoId, fn ($w) => $w->where('gruppo_id', $gruppoId))
            ->when($classeId, fn ($w) => $w->where('classe_id', $classeId), fn ($w) => $w->whereIn('classe_id', Classe::correnti()->reorder()->select('id')))
            ->where(fn ($w) => $w->whereNull('al')->orWhere('al', '>=', $oggi)));
    }

    private function genitori($alunni): Collection
    {
        return $alunni->with('genitori')->get()->flatMap->genitori->pluck('user_id');
    }
}
