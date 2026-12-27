<?php

namespace App\Services\Azioni;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\Corsi\Corso;
use App\Services\ClasseVirtuale;
use Illuminate\Http\Request;

/** Classe virtuale: corsi, bacheca e valutazioni. Vale per le pagine e per le API. */
class Corsi extends Azione
{
    public function __construct(private ClasseVirtuale $servizio) {}

    /** Figlio scelto dal genitore, o lo studente stesso. */
    private function alunno(Request $request): ?Alunno
    {
        $seguiti = $request->user()->alunniSeguiti();

        return $seguiti->firstWhere('id', $request->integer('alunno')) ?? $seguiti->first(fn ($a) => $a->classe) ?? $seguiti->first();
    }

    public function index(Request $request): array
    {
        $u = $request->user();
        $this->consenti(! $u->segreteria());
        $anno = $request->integer('anno') ? AnnoScolastico::findOrFail($request->integer('anno')) : anno_corrente();
        if ($u->famiglia()) {
            $a = $this->alunno($request);
            $corsi = $a ? $this->servizio->dellAlunno($a, $anno) : collect();

            return ['corsi' => $corsi, 'anno' => $anno, 'alunno' => $a, 'daFare' => $a && $anno?->is(anno_corrente()) ? $this->servizio->daFare($a) : null, 'anni' => $this->servizio->anniPassati($u)];
        }
        $classe = $u->dirigenza() ? Classe::correnti()->find($request->integer('classe')) : null;
        $corsi = $classe ? $this->servizio->dellaClasse($classe->id) : $this->servizio->delDocente($u, $anno);

        return [
            'corsi' => $corsi, 'anno' => $anno, 'alunno' => null, 'classe' => $classe, 'attese' => $this->servizio->attesePerCorso($corsi),
            'classi' => $u->dirigenza() ? Classe::correnti()->get() : collect(), 'liberi' => $u->dirigenza() && ! $classe ? $this->servizio->liberi()->whereNotIn('id', $corsi->pluck('id')) : collect(),
            'anni' => $this->servizio->anniPassati($u),
        ];
    }

    public function daFare(Request $request): array
    {
        $this->consenti($request->user()->famiglia());
        $a = $this->alunno($request);

        return ['alunno' => $a, 'gruppi' => $a ? $this->servizio->daFare($a) : []];
    }

    public function daCorreggere(Request $request): array
    {
        return ['elementi' => $this->servizio->daCorreggere($request->user())];
    }

    public function show(Request $request, Corso $corso): array
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));

        return [
            'corso' => $corso, 'gestisce' => $corso->gestisce($u), 'commenta' => $corso->commenta($u),
            'annunci' => $corso->annunci()->with(['autore', 'allegati', ...($u->genitore ? [] : ['messaggi.autore'])])->orderByDesc('in_alto')->orderByDesc('id')->paginate(15),
            'prossimi' => $corso->elementi()->reorder('scadenza')->whereIn('tipo', ['compito', 'quiz'])->where('scadenza', '>=', now())
                ->when(! $corso->insegna($u), fn ($q) => $q->pubblicati())->with('destinatari')->limit(20)->get()->filter(fn ($e) => $e->setRelation('corso', $corso)->vede($u))->take(5),
        ];
    }

    public function valutazioni(Request $request, Corso $corso): array
    {
        $u = $request->user();
        $this->consenti($corso->vede($u));
        $docente = ! $u->famiglia();
        $alunni = $docente ? $corso->alunni() : $corso->alunniDi($u);
        $elementi = $corso->elementi()->pubblicati()->daConsegnare()->with(['destinatari', 'consegne' => fn ($q) => $q->with('votoRegistro.classe')->whereIn('alunno_id', $alunni->pluck('id'))])->reorder('pubblicato_il')->get()
            ->each(fn ($e) => $e->setRelation('corso', $corso)->consegne->each->setRelation('elemento', $e));

        return ['corso' => $corso, 'alunni' => $alunni, 'elementi' => $elementi, 'gestisce' => $corso->gestisce($u)];
    }
}
