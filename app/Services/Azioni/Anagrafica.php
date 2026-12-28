<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Docente;
use App\Services\Frequenza;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Consultazione di studenti, docenti e classi. Vale per le pagine e per le API. */
class Anagrafica extends Azione
{
    public function alunni(Request $request): Builder
    {
        return Alunno::with(['iscrizioneCorrente.classe', 'iscrizioneCorrente.gruppo'])->cerca($request->query('q'))
            ->when(array_key_exists((string) $request->query('religione'), config('registro.religione')), fn ($q) => $q->where('religione', $request->query('religione')))
            ->when($request->integer('classe'), fn ($q, $id) => $q->whereHas('iscrizioneCorrente', fn ($w) => $w->where('classe_id', $id)->whereNull('al')))
            ->orderBy('cognome')->orderBy('nome');
    }

    public function alunno(Request $request, Alunno $alunno): Alunno
    {
        $this->consenti($request->user()->personale() && $request->user()->vedeAlunno($alunno));

        return $alunno->load('genitori.user');
    }

    public function docenti(Request $request): Builder
    {
        return Docente::with(['classeConcorso', 'contratti'])->cerca($request->query('q'))
            ->when($request->query('contratto') === 'determinato', fn ($q) => $q->where('tempo_determinato', true))
            ->when($request->query('contratto') === 'indeterminato', fn ($q) => $q->where('tempo_determinato', false))
            ->when($request->query('plesso'), fn ($q, $p) => $q->whereHas('cattedre', fn ($c) => $c->valideIl()->whereIn('classe_id', Classe::correnti()->reorder()->where('sede', $p)->select('id'))))
            ->orderBy('cognome')->orderBy('nome');
    }

    public function docente(Docente $docente): Docente
    {
        return $docente->load(['contratti.classeConcorso', 'contratti.docenteSostituito', 'assenze', 'user', 'classeConcorso',
            'cattedre' => fn ($q) => $q->whereHas('classe', fn ($w) => $w->where('anno_scolastico_id', anno_corrente()?->id))->with(['classe', 'materia', 'classeConcorso', 'sostituzioni.supplente'])]);
    }

    public function classi(Request $request): Collection
    {
        $u = $request->user();
        $classi = Classe::correnti()->when($request->query('plesso'), fn ($q, $p) => $q->where('sede', $p))->with(['coordinatore', 'gruppi'])->withCount(['iscrizioni' => fn ($q) => $q->whereNull('al')])->get();

        return $u->gestione() ? $classi : $classi->filter(fn ($c) => $u->insegnaIn($c) || $u->coordina($c));
    }

    public function classe(Request $request, Classe $classe): array
    {
        $u = $request->user();
        $this->consenti($u->gestione() || $u->insegnaIn($classe) || $u->coordina($classe));
        $alunni = $classe->alunniIl();

        return [
            'classe' => $classe->load(['indirizzoStudio.materie', 'gruppi.indirizzoStudio.materie', 'cattedre.docente', 'cattedre.materia', 'cattedre.classeConcorso', 'cattedre.sostituzioni.supplente', 'coordinatore', 'segretario']),
            'alunni' => $alunni, 'frequenza' => app(Frequenza::class)->riepilogo($classe, $alunni),
        ];
    }
}
