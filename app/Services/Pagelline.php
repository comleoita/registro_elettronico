<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Pagellina;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Pagelline da consegnare alle famiglie: in bozza seguono il registro, alla pubblicazione voti e presenze si fermano. */
class Pagelline
{
    public function __construct(private ProspettiClasse $prospetti, private LettureScrutinio $letture) {}

    public function alunni(Pagellina $p): Collection
    {
        return $p->pubblicata_il
            ? Alunno::whereIn('id', $p->studenti()->whereNotNull('dati')->select('alunno_id'))->orderBy('cognome')->orderBy('nome')->get()
            : $p->classe->alunniIl($this->prospetti->nellAnno($p->classe, $p->al));
    }

    /** @return Collection<int, array{alunno: Alunno, nota: ?string, dati: array}> */
    public function schede(Pagellina $p, Collection $alunni): Collection
    {
        $righe = $p->studenti()->whereIn('alunno_id', $alunni->pluck('id'))->get()->keyBy('alunno_id');
        $dati = $p->pubblicata_il ? $righe->map->dati : $this->calcola($p, $alunni);

        return $alunni->map(fn ($a) => ['alunno' => $a, 'nota' => ($righe[$a->id] ?? null)?->nota, 'dati' => $dati[$a->id]])->values();
    }

    /** @return Collection<int, array> per alunno, solo testi e numeri: così si può conservare */
    private function calcola(Pagellina $p, Collection $alunni): Collection
    {
        return $this->prospetti->pagelline($p->classe, $alunni, $p->periodo->inizio, $p->al)->mapWithKeys(fn ($s) => [$s['alunno']->id => [
            'materie' => $s['materie']->map(fn ($m) => ['nome' => $m['materia']->nome, 'media' => $m['media'], 'insufficiente' => (bool) $m['insufficiente'],
                'voti' => $m['voti']->map(fn ($v) => $v->data->format('d/m').' '.etichetta('tipi_voto', $v->tipo).': '.$v->testo.($v->recuperato ? ' (recuperato)' : ''))->values()->all()])->all(),
            'presenze' => collect(ProspettiClasse::conteggi())->mapWithKeys(fn ($n, $k) => [$k === 'uscite' ? 'Uscite anticipate' : $n => $s['frequenza'][$k] ?? 0])->all()
                + ['Ore di lezione perse' => $s['frequenza']['ore'], 'Da giustificare' => $s['frequenza']['da_giustificare']],
        ]]);
    }

    public function pubblica(Pagellina $p): void
    {
        $alunni = $this->alunni($p);
        abort_if($alunni->isEmpty(), 422, 'Nessuno studente nella classe.');
        $dati = $this->calcola($p, $alunni);
        DB::transaction(function () use ($p, $dati) {
            $p->studenti()->update(['dati' => null]);
            foreach ($dati as $id => $d) {
                $p->studenti()->updateOrCreate(['alunno_id' => $id], ['dati' => $d]);
            }
            $p->update(['pubblicata_il' => now()]);
        });
        $this->letture->avvisa($alunni, $p->titolo);
    }
}
