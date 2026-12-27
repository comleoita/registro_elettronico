<?php

namespace App\Services;

use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\DocumentoDidattico;
use App\Models\Lezione;
use App\Models\Modello;
use App\Support\Segnaposto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/** Testi di partenza e quadro delle consegne dei documenti didattici. */
class Documenti
{
    /** Lezioni della materia; per un gruppo di una classe articolata anche quelle fatte con tutta la classe, mai quelle degli altri. */
    private function lezioni(Classe $classe, ?int $materiaId, ?int $gruppoId): Builder
    {
        return Lezione::where('classe_id', $classe->id)->where('materia_id', $materiaId)->where(fn ($q) => $q->whereNull('gruppo_id')->when($gruppoId, fn ($w) => $w->orWhere('gruppo_id', $gruppoId)));
    }

    /** Argomenti firmati nel registro, divisi per periodo e senza ripetizioni. */
    public function argomenti(Classe $classe, ?int $materiaId, ?int $gruppoId = null): HtmlString
    {
        $lezioni = $this->lezioni($classe, $materiaId, $gruppoId)->where('tipo', '!=', 'sostituzione')
            ->whereNotNull('argomento')->orderBy('data')->orderBy('ora')->get(['data', 'argomento']);
        $periodi = $classe->annoScolastico->periodi->sortBy('inizio');
        $html = '';
        $visti = [];
        foreach ($periodi as $p) {
            $voci = [];
            foreach ($lezioni->filter(fn ($l) => $l->data >= $p->inizio && $l->data <= $p->fine) as $l) {
                $testo = trim(preg_replace('/\s+/u', ' ', $l->argomento));
                $chiave = mb_strtolower($testo);
                if ($testo !== '' && ! isset($visti[$chiave])) {
                    $visti[$chiave] = true;
                    $voci[] = '<li>'.e($testo).'</li>';
                }
            }
            if ($voci) {
                $html .= '<h4>'.e($p->nome).'</h4><ul>'.implode('', $voci).'</ul>';
            }
        }

        return new HtmlString($html ?: '<p>Nessun argomento firmato nel registro.</p>');
    }

    private function consiglio(Classe $classe): HtmlString
    {
        $righe = $classe->cattedre()->valideIl()->with(['docente', 'materia'])->get()->sortBy('materia.ordine')
            ->map(fn ($c) => '<tr><td>'.e($c->materia_gruppo).'</td><td>'.e($c->docente->nominativo).'</td></tr>')->join('');

        return new HtmlString("<table><tbody><tr><th>Materia</th><th>Docente</th></tr>$righe</tbody></table>");
    }

    private function contributi(DocumentoDidattico $d): HtmlString
    {
        $html = $d->contributi()->with(['cattedra.materia', 'cattedra.docente'])->get()->sortBy('cattedra.materia.ordine')
            ->map(fn ($c) => '<h3>'.e($c->cattedra->materia_gruppo).'</h3><p><em>'.e($c->cattedra->docente->nominativo).'</em></p>'.$c->testo)->join('');

        return new HtmlString($html ?: '<p>Nessun contributo dei docenti.</p>');
    }

    /** Testo del documento preparato dal modello con i dati della classe. */
    public function componi(DocumentoDidattico $d, ?Modello $modello = null): string
    {
        $classe = $d->classe;
        $gruppo = $d->cattedra?->gruppo;
        $valori = ['classe' => $gruppo ? $gruppo->nome_completo.' - '.$gruppo->denominazione : $classe->nome_completo, 'materia' => $d->materia?->nome, 'docente' => $d->cattedra?->docente->nominativo, 'coordinatore' => $classe->coordinatore?->nominativo ?? '________________',
            'alunni' => (string) ($gruppo ? $d->cattedra->alunniIl() : $classe->alunniIl())->count(), 'ore_settimanali' => (string) ($d->cattedra?->ore_settimanali ?? $classe->ore_settimanali), 'anno_scolastico' => $classe->annoScolastico->nome];
        if ($d->diClasse()) {
            $valori += ['consiglio' => $this->consiglio($classe), 'contributi' => $this->contributi($d)];
            if ($d->tipo === 'documento_maggio') {
                $valori['formazione_lavoro'] = modulo('fsl') ? app(ScuolaLavoro::class)->perDocumento($classe) : '[Percorsi di formazione scuola-lavoro: da scrivere]';
            }
        } else {
            $valori += ['argomenti' => $this->argomenti($classe, $d->materia_id, $gruppo?->id), 'ore_svolte' => (string) $this->lezioni($classe, $d->materia_id, $gruppo?->id)->where('tipo', 'ordinaria')->count()];
        }

        return Segnaposto::applica(($modello ?? Modello::predefinito($d->tipo))->testo, $valori);
    }

    public function crea(string $tipo, Classe $classe, ?Cattedra $cattedra, int $autore): DocumentoDidattico
    {
        $chiave = DocumentoDidattico::chiave($tipo, $cattedra?->id ?? $classe->id);
        $d = DocumentoDidattico::firstOrCreate(['chiave' => $chiave], ['tipo' => $tipo, 'anno_scolastico_id' => $classe->anno_scolastico_id, 'classe_id' => $classe->id, 'cattedra_id' => $cattedra?->id, 'materia_id' => $cattedra?->materia_id, 'autore_id' => $autore, 'stato' => 'bozza']);
        if ($d->wasRecentlyCreated) {
            $d->update(['testo' => $this->componi($d)]);
        }

        return $d;
    }

    /**
     * Situazione delle consegne, calcolata con poche interrogazioni per tutta la scuola.
     *
     * @return Collection<int, array{classe: Classe, righe: Collection, maggio: ?DocumentoDidattico, chiede_maggio: bool, conteggi: array<string, array{0:int,1:int}>}>
     */
    public function quadro(Collection $classi): Collection
    {
        $ids = $classi->pluck('id');
        $cattedre = Cattedra::with(['docente', 'materia'])->whereIn('classe_id', $ids)->valideIl()->get()->filter(fn ($c) => DocumentoDidattico::dovutoDa($c))->groupBy('classe_id');
        $documenti = DocumentoDidattico::whereIn('classe_id', $ids)->get(['id', 'tipo', 'chiave', 'classe_id', 'stato', 'consegnato_il', 'pubblicato_il'])->keyBy('chiave');
        $fatto = fn (?DocumentoDidattico $d) => in_array($d?->stato, ['consegnato', 'approvato'], true);

        return $classi->map(function (Classe $c) use ($cattedre, $documenti, $fatto) {
            $righe = ($cattedre[$c->id] ?? collect())->sortBy('materia.ordine')->map(fn ($k) => ['cattedra' => $k,
                'documenti' => array_map(fn ($t) => $documenti[DocumentoDidattico::chiave($t, $k->id)] ?? null, array_combine($t = array_keys(DocumentoDidattico::perCattedra()), $t))])->values();
            $conteggi = [];
            foreach (array_keys(DocumentoDidattico::perCattedra()) as $t) {
                $conteggi[$t] = [$righe->filter(fn ($r) => $fatto($r['documenti'][$t]))->count(), $righe->count()];
            }
            $chiede = DocumentoDidattico::richiestoAllaClasse($c);
            $maggio = $documenti[DocumentoDidattico::chiave('documento_maggio', $c->id)] ?? null;
            $conteggi['documento_maggio'] = [$chiede && $fatto($maggio) ? 1 : 0, $chiede ? 1 : 0];

            return ['classe' => $c, 'righe' => $righe, 'maggio' => $maggio, 'chiede_maggio' => $chiede, 'conteggi' => $conteggi];
        })->values();
    }

    /** Chi deve ancora consegnare un tipo di documento: righe con classe, materia e docente. */
    public function mancanti(Collection $quadro, string $tipo): Collection
    {
        $fatto = fn (?DocumentoDidattico $d) => in_array($d?->stato, ['consegnato', 'approvato'], true);
        if ($tipo === 'documento_maggio') {
            return $quadro->filter(fn ($q) => $q['chiede_maggio'] && ! $fatto($q['maggio']))->map(fn ($q) => ['classe' => $q['classe'], 'materia' => null, 'docente' => $q['classe']->coordinatore, 'documento' => $q['maggio']])->values();
        }

        return $quadro->flatMap(fn ($q) => $q['righe']->filter(fn ($r) => ! $fatto($r['documenti'][$tipo]))->map(fn ($r) => ['classe' => $q['classe'], 'materia' => $r['cattedra']->materia, 'docente' => $r['cattedra']->docente, 'documento' => $r['documenti'][$tipo]]))->values();
    }
}
