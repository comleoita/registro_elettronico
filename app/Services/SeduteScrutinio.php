<?php

namespace App\Services;

use App\Models\Allegato;
use App\Models\Docente;
use App\Models\Riunione;
use App\Models\Scrutinio;
use App\Support\TestoFormattato;
use App\Support\Valutazione;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Tiene uniti lo scrutinio e la riunione del Consiglio: la convocazione lo apre, i dati della seduta passano da soli. */
class SeduteScrutinio
{
    public function __construct(private GestoreScrutinio $gestore) {}

    /** Dalla convocazione i docenti possono proporre i voti. Lo scrutinio differito usa quello finale, già aperto. */
    public function apri(Riunione $r): void
    {
        if ($r->tipo->scrutinio && $r->classe && $r->periodo) {
            if (! $r->integrativo) {
                $this->gestore->apri($r->classe, $r->periodo);
            }
            $this->allinea($r);
        }
    }

    /** Riporta nello scrutinio data, luogo, presidente, segretario, presenze e discussione della riunione. */
    public function allinea(Riunione $r): void
    {
        $s = $r->scrutinio();
        if (! $s || in_array($r->stato, ['calendarizzata', 'annullata'], true)) {
            return;
        }
        if ($r->integrativo) {
            if (! $s->integrativo_chiuso_il) {
                $s->update(['data_integrativo' => $r->data]);
            }

            return;
        }
        if ($s->chiuso()) {
            return;
        }
        $r->load(['partecipanti', 'punti', 'aula']);
        $segretario = $r->partecipanti->firstWhere('ruolo', 'segretario')?->user_id;
        $dati = [
            'data' => $r->data, 'ora_inizio' => substr($r->aperta_alle ?? $r->inizio, 0, 5), 'ora_fine' => substr($r->chiusa_alle ?? $r->fine, 0, 5), 'luogo' => mb_substr($r->sede_riunione, 0, 80),
            'presidente' => $r->partecipanti->firstWhere('ruolo', 'presidente')?->nome ?? $s->presidente,
            'segretario_id' => ($segretario ? Docente::where('user_id', $segretario)->value('id') : null) ?? $s->segretario_id,
        ];
        if ($testo = $this->discussione($r)) {
            $dati['verbale'] = $testo;
        }
        $s->update($dati);
        $this->presenze($r, $s);
    }

    private function presenze(Riunione $r, Scrutinio $s): void
    {
        $registrate = $r->partecipanti->filter(fn ($p) => $p->user_id && $p->presenza !== null)->keyBy('user_id');
        if ($registrate->isEmpty()) {
            return;
        }
        $vecchie = $s->presenze()->get()->keyBy('docente_id');
        foreach ($this->gestore->consiglio($s) as $riga) {
            $d = $riga['docente'];
            if ($p = $registrate[$d->user_id] ?? null) {
                $s->presenze()->updateOrCreate(['docente_id' => $d->id], ['presente' => $p->presente(), 'sostituito_da_id' => $p->presente() ? null : $vecchie->get($d->id)?->sostituito_da_id]);
            }
        }
    }

    /** Presenze e sostituti salvati nella seduta: valgono anche per la riunione. */
    public function versoRiunione(Scrutinio $s, Riunione $r): void
    {
        foreach ($s->presenze()->with(['docente', 'sostitutoDa.user'])->get() as $p) {
            // Prima dell'apertura l'appello resta da fare: si segnano solo gli assenti già noti e si aggiunge chi li sostituisce.
            $aperta = $r->stato === 'in_corso';
            if ($aperta || ! $p->presente) {
                $r->partecipanti()->reorder()->where('user_id', $p->docente->user_id)->update(['presenza' => $p->presente ? 'presente' : 'giustificato']);
            }
            if (! $p->presente && $p->sostitutoDa?->user) {
                $sostituto = app(Riunioni::class)->aggiungi($r, $p->sostitutoDa->user, 'membro');
                if ($aperta) {
                    $sostituto->update(['presenza' => 'presente']);
                }
            }
        }
    }

    /** Segna presente o assente un docente del Consiglio e indica chi lo sostituisce, anche nella riunione. */
    public function sostituisci(Scrutinio $s, Docente $d, bool $presente, ?Docente $sostituto): void
    {
        $prima = $s->presenze()->with('sostitutoDa')->firstWhere('docente_id', $d->id);
        $s->presenze()->updateOrCreate(['docente_id' => $d->id], ['presente' => $presente, 'sostituito_da_id' => $presente ? null : $sostituto?->id]);
        $r = $s->riunione();
        if (! $r || ! in_array($r->stato, ['convocata', 'in_corso'], true)) {
            return;
        }
        if ($prima?->sostitutoDa && $prima->sostituito_da_id !== $sostituto?->id) {
            $r->partecipanti()->reorder()->where(['user_id' => $prima->sostitutoDa->user_id, 'ruolo' => 'membro'])->delete();
        }
        if ($presente && $r->stato === 'convocata') {
            $r->partecipanti()->reorder()->where('user_id', $d->user_id)->update(['presenza' => null]);
        }
        $this->versoRiunione($s, $r);
    }

    public function discussione(Riunione $r): ?string
    {
        $testo = $r->punti->filter(fn ($p) => ! TestoFormattato::vuoto($p->testo))->map(fn ($p) => '<p><strong>'.e($p->titolo).'</strong></p>'.$p->testo)->join('');

        return $testo !== '' ? $testo : null;
    }

    /** Annullata la convocazione, uno scrutinio ancora vuoto torna da aprire. */
    public function annulla(Riunione $r): void
    {
        $s = $r->integrativo ? null : $r->scrutinio();
        if ($s && ! $s->chiuso() && ! $s->voti()->exists() && ! $s->esiti()->exists()) {
            $s->delete();
        }
    }

    /** Alla chiusura dello scrutinio il tabellone va fra gli allegati della riunione, al posto di quello precedente. */
    public function allega(Riunione $r, string $pdf, string $nome): void
    {
        $r->allegati()->where('nome', $nome)->get()->each(function (Allegato $a) {
            Storage::delete($a->percorso);
            $a->delete();
        });
        $percorso = 'allegati/'.now()->format('Y').'/'.Str::uuid().'.pdf';
        Storage::put($percorso, $pdf);
        $r->allegati()->create(['nome' => $nome, 'percorso' => $percorso, 'mime' => 'application/pdf', 'dimensione' => strlen($pdf)]);
    }

    /** Esiti da riportare nel verbale della riunione. */
    public function esiti(Riunione $r): string
    {
        $s = $r->scrutinio();
        if (! $s) {
            return '';
        }
        $voti = $s->voti()->with('materia')->get()->groupBy('alunno_id');
        $esiti = $s->esiti()->with('alunno')->get()->keyBy('alunno_id');
        $elenco = fn ($v, $campo) => e($v->map(fn ($x) => $x->materia->nome.' ('.$x->$campo.')')->join(', ')) ?: '-';
        $righe = $this->gestore->alunni($s)->when($r->integrativo, fn ($a) => $a->filter(fn ($x) => ($esiti[$x->id] ?? null)?->esito === 'sospeso'))->map(function ($a) use ($voti, $esiti, $r, $s, $elenco) {
            $v = $voti[$a->id] ?? collect();
            $e = $esiti[$a->id] ?? null;
            $celle = $r->integrativo
                ? [$elenco($v->filter(fn ($x) => $x->voto_recupero !== null), 'voto_recupero'), e(etichetta('esiti_integrativi', $e?->esito_integrativo) ?: 'Da deliberare')]
                : [e(Valutazione::formatta($e?->comportamento, $s->classe->ordine)), $elenco($v->filter->insufficiente(), 'definitivo'), e($v->filter(fn ($x) => $x->asterisco() !== '')->map(fn ($x) => $x->materia->nome)->join(', ')) ?: '-', ...($s->periodo->finale ? [e($s->classe->nomeEsito($e?->esito) ?: 'Da deliberare')] : [])];

            return '<tr><td>'.e($a->nominativo).'</td>'.implode('', array_map(fn ($c) => "<td>$c</td>", $celle)).'</tr>';
        });
        $testata = $r->integrativo ? ['Studente', 'Voti dopo il recupero', 'Esito'] : ['Studente', 'Comportamento', 'Insufficienze', 'Sufficienze con lieve aiuto', ...($s->periodo->finale ? ['Esito'] : [])];

        $assenti = $r->integrativo ? collect() : $this->gestore->sostituzioni($s);

        return $righe->isEmpty() ? '' : ($assenti->isNotEmpty() ? '<p><strong>Docenti assenti</strong></p><ul>'.$assenti->map(fn ($a) => '<li>'.e($a).'</li>')->join('').'</ul>' : '').'<p><strong>Esiti dello scrutinio</strong></p><table border="1" style="width: 100%"><tbody><tr>'.implode('', array_map(fn ($t) => "<td><strong>$t</strong></td>", $testata)).'</tr>'.$righe->join('').'</tbody></table>'
            .(! $r->integrativo && ($civica = $this->gestore->dichiarazioneCivica($s)) ? '<p>'.e($civica).'</p>' : '')
            .(($crediti = $this->gestore->crediti($s))->isNotEmpty() ? '<p><strong>Credito scolastico</strong></p><ul>'.$crediti->map(fn ($c) => '<li>'.e($c).'</li>')->join('').'</ul>' : '');
    }
}
