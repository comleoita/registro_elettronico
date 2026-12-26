<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\AnnoScolastico;
use App\Models\Classe;
use App\Models\LogAttivita;
use App\Models\Protocollo\Fascicolo;
use App\Models\Protocollo\Registrazione;
use App\Models\Protocollo\Voce;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/** Fascicoli dell'archivio documentale: si aprono da soli la prima volta che servono. */
class Fascicoli
{
    /** Fascicolo personale dello studente: uno solo, lo stesso per tutti gli anni. */
    public function studente(Alunno $a): Fascicolo
    {
        return $this->unico("studente:{$a->id}", 'studente', mb_strtoupper($a->nominativo), 'V', $a, ['descrizione' => 'Fascicolo personale dello studente']);
    }

    /** Fascicolo di una persona della scuola. */
    public function personale(User $u): Fascicolo
    {
        return $this->unico("personale:{$u->id}", 'personale', mb_strtoupper($u->nominativo), 'VII', $u, ['descrizione' => 'Fascicolo personale']);
    }

    /** Fascicolo di una classe, uno per anno scolastico. */
    public function classe(Classe $c): Fascicolo
    {
        return $this->unico("classe:{$c->id}", 'classe', "Classe {$c->nome}, a.s. {$c->annoScolastico->nome}", 'II.2', $c);
    }

    /** Serie annuale di documenti dello stesso tipo, per esempio le circolari. */
    public function serie(string $nome, ?AnnoScolastico $anno = null, Voce|string|null $voce = null): Fascicolo
    {
        $anno ??= anno_corrente();

        return $this->unico('serie:'.Str::slug($nome).':'.($anno?->id ?? 0), 'serie', $nome.($anno ? ", a.s. {$anno->nome}" : ''), $voce);
    }

    /** Fascicolo di un'iniziativa o di un procedimento collegato a un dato del registro. */
    public function affare(Model $di, string $oggetto, Voce|string|null $voce = null): Fascicolo
    {
        return $this->unico('affare:'.Str::snake(class_basename($di)).":{$di->getKey()}", 'affare', $oggetto, $voce, $di);
    }

    /**
     * Apre un fascicolo o, con genitore_id, un sottofascicolo.
     *
     * @param  array{tipo: string, oggetto: string, voce_id?: int, genitore_id?: int, descrizione?: string, responsabile_id?: int, riservato?: bool, collocazione?: string, chiave?: string}  $dati
     */
    public function apri(array $dati, ?User $u = null): Fascicolo
    {
        return DB::transaction(function () use ($dati, $u) {
            $anno = now()->year;
            if ($p = ! empty($dati['genitore_id']) ? Fascicolo::findOrFail($dati['genitore_id']) : null) {
                if ($p->genitore_id) {
                    throw new LogicException('Un sottofascicolo non ne contiene altri.');
                }
                $codice = $p->codice.'.'.app(Protocollo::class)->successivo("fascicolo:{$p->id}", 0);
                $dati = ['tipo' => $p->tipo, 'voce_id' => $dati['voce_id'] ?? $p->voce_id, 'riservato' => $p->riservato || ($dati['riservato'] ?? false)] + $dati;
            } else {
                $voce = Voce::find($dati['voce_id'] ?? null)?->codice ?? 'S'; // le serie possono non avere titolario
                $codice = "$anno-$voce/".app(Protocollo::class)->successivo("fascicoli:$voce", $anno);
            }

            return Fascicolo::create($dati + ['codice' => $codice, 'aperto_il' => today(), 'autore_id' => ($u ?? auth()->user())?->id]);
        });
    }

    private function unico(string $chiave, string $tipo, string $oggetto, Voce|string|null $voce, ?Model $soggetto = null, array $altro = []): Fascicolo
    {
        if ($f = Fascicolo::firstWhere('chiave', $chiave)) {
            return $f;
        }
        try {
            return $this->apri($altro + ['chiave' => $chiave, 'tipo' => $tipo, 'oggetto' => mb_substr($oggetto, 0, 250), 'voce_id' => Voce::trova($voce)?->id, 'soggetto_type' => $soggetto?->getMorphClass(), 'soggetto_id' => $soggetto?->getKey()]);
        } catch (UniqueConstraintViolationException $e) {
            return Fascicolo::firstWhere('chiave', $chiave) ?? throw $e;
        }
    }

    /** Un documento può stare in più fascicoli. In uno chiuso non si aggiunge nulla, ma quelli delle persone si riaprono da soli. */
    public function inserisci(Fascicolo $f, Registrazione $r, ?User $u = null): void
    {
        if ($f->chiuso_il) {
            if (! in_array($f->tipo, ['studente', 'personale'], true) || $f->genitore_id) {
                throw new LogicException("Il fascicolo {$f->nome} è chiuso.");
            }
            $f->update(['chiuso_il' => null]);
        }
        if (! $f->registrazioni()->whereKey($r->id)->exists()) {
            $f->registrazioni()->attach($r->id, ['inserita_il' => now(), 'autore_id' => ($u ?? auth()->user())?->id]);
        }
    }

    public function togli(Fascicolo $f, Registrazione $r): void
    {
        DB::transaction(function () use ($f, $r) {
            if ($f->registrazioni()->detach($r->id)) {
                app(Protocollo::class)->annota($r, 'fascicolo', $f->nome, null);
            }
        });
    }

    /** La chiusura porta la data dell'ultimo documento. */
    public function chiudi(Fascicolo $f): void
    {
        DB::transaction(function () use ($f) {
            foreach ([$f, ...$f->sottofascicoli] as $x) {
                $x->update(['chiuso_il' => $x->registrazioni()->max('registrata_il') ?: today()]);
            }
        });
        LogAttivita::scrivi('chiusura', $f, ['codice' => $f->codice]);
    }

    public function riapri(Fascicolo $f): void
    {
        $f->update(['chiuso_il' => null]);
    }
}
