<?php

namespace App\Services;

use App\Models\AssenzaDocente;
use App\Models\Autorizzazione;
use App\Models\Docente;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Richiesta;
use App\Models\Sostituzione;
use App\Models\SupplenzaOraria;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Collega richieste dei docenti (ferie, permessi, gite, scambi) e uscite didattiche ad assenze e supplenze. */
class AssenzeDocenti
{
    public function __construct(private ControlliUscita $uscite) {}

    /** Lezioni di un giorno; "in_cattedra" è il docente effettivo, cioè il supplente se il titolare è sostituito. */
    public function lezioni(Carbon $data): Collection
    {
        $supplenti = Sostituzione::valideIl($data)->pluck('supplente_id', 'cattedra_id');

        return OrarioLezione::correnti()->with(['cattedra.classe', 'cattedra.materia', 'cattedra.docente', 'aulaAssegnata'])->where('giorno', $data->dayOfWeekIso)->get()
            ->each(fn ($o) => $o->setAttribute('in_cattedra', $supplenti[$o->cattedra_id] ?? $o->cattedra->docente_id));
    }

    private function lezione(int $docente, Carbon $data, int $ora): ?OrarioLezione
    {
        return $this->lezioni($data)->first(fn ($o) => $o->in_cattedra === $docente && $o->ora === $ora);
    }

    /** Motivo per cui il docente non può prendere un'ora, oppure null. */
    private function occupato(Docente $d, Carbon $data, int $ora): ?string
    {
        $quando = "alla {$ora}ª ora del {$data->format('d/m/Y')}";

        return match (true) {
            ! $d->inServizio($data) => "{$d->nominativo} non è in servizio il {$data->format('d/m/Y')}.",
            (bool) $this->lezione($d->id, $data, $ora) => "{$d->nominativo} ha già lezione $quando.",
            SupplenzaOraria::where(['supplente_id' => $d->id, 'data' => $data->format('Y-m-d'), 'ora' => $ora])->exists() => "{$d->nominativo} ha già una supplenza $quando.",
            AssenzaDocente::valideIl($data)->where('docente_id', $d->id)->get()->contains->copre($ora) => "{$d->nominativo} è assente $quando.",
            default => null,
        };
    }

    /** Motivo per cui la richiesta non si può inviare o accogliere, oppure null. */
    public function impedimento(Richiesta $r): ?string
    {
        $io = $r->autore->docente;
        if (! $io) {
            return 'La richiesta non è collegata a un docente.';
        }
        if ($r->codice !== 'scambio') {
            $gia = $this->assenza($r, $io)->doppione();

            return $gia ? "{$io->nominativo} risulta già assente {$gia->descrizione}." : $this->uscite->richiesta($r, $io);
        }
        $collega = $r->collega;
        if (! $collega) {
            return 'Il collega dello scambio non è più presente.';
        }
        if (! $this->lezione($io->id, $r->dal, $r->ora)) {
            return "{$io->nominativo} non ha lezione alla {$r->ora}ª ora del {$r->dal->format('d/m/Y')}.";
        }
        if ($errore = $this->occupato($collega, $r->dal, $r->ora)) {
            return $errore;
        }
        if (! $r->rende_il) {
            return null;
        }

        return $this->lezione($collega->id, $r->rende_il, $r->rende_ora) ? $this->occupato($io, $r->rende_il, $r->rende_ora)
            : "{$collega->nominativo} non ha lezione alla {$r->rende_ora}ª ora del {$r->rende_il->format('d/m/Y')}.";
    }

    /** Dopo l'accoglimento il docente risulta assente: le sue ore compaiono fra quelle da coprire. */
    public function registra(Richiesta $r): void
    {
        $this->ritira($r);
        $io = $r->autore->docente;
        if ($r->codice === 'scambio') {
            $this->cede($r, $io, $r->collega, $r->dal, $r->ora);
            if ($r->rende_il) {
                $this->cede($r, $r->collega, $io, $r->rende_il, $r->rende_ora);
            }

            return;
        }
        $this->assenza($r, $io)->save();
    }

    private function assenza(Richiesta $r, Docente $io): AssenzaDocente
    {
        return new AssenzaDocente(['docente_id' => $io->id, 'dal' => $r->dal, 'al' => $r->al, 'ora_da' => $r->ora, 'ora_a' => $r->ora_fine, 'motivo' => $r->codice, 'richiesta_id' => $r->id]);
    }

    /** L'ora risulta già coperta dal collega; se la supplenza viene annullata torna fra quelle da coprire. */
    private function cede(Richiesta $r, Docente $da, Docente $a, Carbon $data, int $ora): void
    {
        $lezione = $this->lezione($da->id, $data, $ora);
        AssenzaDocente::create(['docente_id' => $da->id, 'dal' => $data, 'al' => $data, 'ora_da' => $ora, 'ora_a' => $ora, 'motivo' => 'scambio', 'richiesta_id' => $r->id]);
        SupplenzaOraria::create(['data' => $data, 'ora' => $ora, 'classe_id' => $lezione->cattedra->classe_id, 'cattedra_id' => $lezione->cattedra_id, 'docente_assente_id' => $da->id, 'supplente_id' => $a->id, 'tipo' => 'scambio', 'richiesta_id' => $r->id]);
    }

    public function ritira(Richiesta $r): void
    {
        AssenzaDocente::where('richiesta_id', $r->id)->get()->each->delete();
        SupplenzaOraria::where('richiesta_id', $r->id)->get()->each->delete();
        if ($r->codice === 'gita') {
            // L'assenza può servire ancora per un'uscita approvata nello stesso periodo.
            Autorizzazione::whereNotNull('approvata_il')->whereNull('annullata_il')->where('dal', '<=', $r->al->format('Y-m-d'))->where('al', '>=', $r->dal->format('Y-m-d'))
                ->whereHas('accompagnatori', fn ($q) => $q->where('docenti.id', $r->autore->docente?->id))->get()->each(fn ($a) => $this->accompagnatori($a));
        }
    }

    /** Gli accompagnatori di un'uscita approvata sono assenti dalle altre classi: le loro ore vanno coperte. */
    public function accompagnatori(Autorizzazione $a): void
    {
        $a->load('accompagnatori');
        $attuali = AssenzaDocente::where('autorizzazione_id', $a->id)->get();
        $servono = $a->approvata_il && ! $a->annullata_il ? $a->accompagnatori->pluck('id') : collect();
        $attuali->reject(fn ($x) => $servono->contains($x->docente_id))->each->delete();
        $ore = OraLezione::orderBy('numero')->pluck('numero')->filter(fn ($n) => $a->copreOra($n));
        if ($ore->isEmpty()) {
            return; // Tutto fuori dall'orario delle lezioni.
        }
        $parziale = $ore->count() < OraLezione::count();
        foreach ($servono->diff($attuali->pluck('docente_id')) as $id) {
            $gia = AssenzaDocente::where(['docente_id' => $id, 'motivo' => 'gita'])->whereNull('ora_da')->where('dal', '<=', $a->dal->format('Y-m-d'))->where('al', '>=', $a->al->format('Y-m-d'))->exists();
            if (! $gia) {
                AssenzaDocente::create(['docente_id' => $id, 'dal' => $a->dal, 'al' => $a->al, 'motivo' => 'gita', 'autorizzazione_id' => $a->id] + ($parziale ? ['ora_da' => $ore->first(), 'ora_a' => $ore->last()] : []));
            }
        }
    }
}
