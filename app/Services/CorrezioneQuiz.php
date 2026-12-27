<?php

namespace App\Services;

use App\Models\Alunno;
use App\Models\Corsi\Consegna;
use App\Models\Corsi\Domanda;
use App\Models\Corsi\Elemento;
use App\Models\Corsi\Tentativo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Svolgimento e correzione dei quiz: tempo, tentativi e risposte giuste si decidono sempre qui, mai nel browser. */
class CorrezioneQuiz
{
    /** Domande nell'ordine del tentativo. */
    public function domande(Tentativo $t): Collection
    {
        $domande = $t->elemento->domande;

        return $t->elemento->regola('casuale') ? collect($this->mescola($domande->all(), $t->seme)) : $domande->values()->toBase();
    }

    private function mescola(array $voci, int $seme): array
    {
        return (new Randomizer(new Mt19937($seme)))->shuffleArray($voci);
    }

    /**
     * Ciò che lo studente può vedere della domanda: le opzioni senza dire quali sono giuste.
     * Le voci di destra degli abbinamenti sono sempre mescolate, altrimenti l'ordine sarebbe la soluzione.
     */
    public function perStudente(Domanda $d, Tentativo $t): array
    {
        $seme = $t->seme + $d->id;

        return match ($d->tipo) {
            'scelta', 'multipla' => ['opzioni' => $t->elemento->regola('casuale') ? $this->mescola($d->dati['opzioni'], $seme) : $d->dati['opzioni']],
            'abbina' => ['sinistra' => $d->dati['sinistra'], 'destra' => $this->mescola($d->dati['destra'], $seme)],
            default => [],
        };
    }

    /** Tiene solo risposte possibili per la domanda; null se non c'è risposta. */
    public function pulisci(Domanda $d, mixed $r): mixed
    {
        $testo = fn (int $max) => is_string($r) && trim($r) !== '' ? mb_substr(trim($r), 0, $max) : null;

        return match ($d->tipo) {
            'scelta' => is_string($r) && in_array($r, array_column($d->dati['opzioni'], 'id'), true) ? $r : null,
            'multipla' => array_values(array_intersect(array_column($d->dati['opzioni'], 'id'), array_filter((array) $r, is_string(...)))) ?: null,
            'vf' => in_array($r, ['v', 'f'], true) ? $r : null,
            'breve' => $testo(200),
            'numerica' => $testo(30),
            'abbina' => array_filter(array_intersect_key(is_array($r) ? $r : [], array_flip(array_column($d->dati['sinistra'], 'id'))), fn ($x) => in_array($x, array_column($d->dati['destra'], 'id'), true)) ?: null,
            default => $testo(10000),
        };
    }

    /** Punti di una risposta; null se la deve leggere il docente. Una risposta mancante vale zero. */
    public function punteggio(Domanda $d, mixed $r): ?float
    {
        if ($r === null) {
            return 0.0;
        }
        $parte = match ($d->tipo) {
            'scelta' => (float) in_array($r, $d->dati['giuste'], true),
            // Ogni scelta sbagliata toglie quanto vale una giusta, senza scendere sotto zero.
            'multipla' => max(0, (count(array_intersect($r, $d->dati['giuste'])) - count(array_diff($r, $d->dati['giuste']))) / count($d->dati['giuste'])),
            'vf' => (float) ($r === $d->dati['giusta']),
            'breve' => (float) in_array(self::semplice($r), array_map(self::semplice(...), $d->dati['accettate']), true),
            'numerica' => ($n = self::numero($r)) === null ? 0.0 : (float) (abs($n - $d->dati['valore']) <= $d->dati['tolleranza'] + 1e-9),
            'abbina' => count(array_intersect_assoc($r, $d->dati['giuste'])) / count($d->dati['giuste']),
            default => null,
        };

        return $parte === null ? null : round($parte * $d->punti, 2);
    }

    /** Maiuscole, spazi in più e tipo di apostrofo non contano. */
    private static function semplice(string $t): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(['’', '‘'], "'", $t))));
    }

    /** Accetta "3,5", "3.5" e "1.200,50". */
    public static function numero(string $t): ?float
    {
        $t = str_replace([' ', "\u{A0}"], '', trim($t));
        if (str_contains($t, ',')) {
            $t = str_replace(',', '.', str_replace('.', '', $t));
        }

        return is_numeric($t) ? (float) $t : null;
    }

    // --- Tentativi

    /** Tentativi ancora disponibili, compresi quelli concessi al singolo studente; null se non c'è un limite. */
    public function tentativiRimasti(Elemento $e, int $fatti, ?Consegna $c = null): ?int
    {
        return $e->regola('tentativi') ? max(0, $e->regola('tentativi') + ($c->tentativi_extra ?? 0) - $fatti) : null;
    }

    /** Riprende il tentativo aperto oppure ne inizia uno nuovo, se è ancora permesso. */
    public function inizia(Elemento $e, Alunno $a): Tentativo
    {
        return DB::transaction(function () use ($e, $a) {
            // Il blocco sulla consegna impedisce che due clic aprano due tentativi.
            Consegna::insertOrIgnore(['elemento_id' => $e->id, 'alunno_id' => $a->id, 'stato' => 'bozza', 'invii' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $consegna = Consegna::where(['elemento_id' => $e->id, 'alunno_id' => $a->id])->lockForUpdate()->first();
            $tentativi = $e->tentativi()->where('alunno_id', $a->id)->get();
            $aperto = $tentativi->first->aperto();
            if ($aperto && $aperto->tempoFinito()) {
                $this->chiudi($aperto);
                $aperto = null;
            }
            if ($aperto) {
                return $aperto;
            }
            $errore = match (true) {
                ! $e->aperto() => 'Il quiz è chiuso.',
                $consegna->stato === 'restituita' => 'Il quiz è già stato valutato.',
                $this->tentativiRimasti($e, $tentativi->count(), $consegna) === 0 => 'Hai già usato tutti i tentativi.',
                $e->domande->isEmpty() => 'Il quiz non ha ancora domande.',
                default => null,
            };
            if ($errore) {
                throw ValidationException::withMessages(['quiz' => $errore]);
            }
            $fine = $e->regola('durata') ? now()->addMinutes($e->regola('durata')) : null;
            // Senza consegne in ritardo il tempo finisce comunque alla scadenza.
            if ($e->scadenza && ! $e->ritardi) {
                $fine = $fine ? $fine->min($e->scadenza) : $e->scadenza;
            }

            return $e->tentativi()->create(['alunno_id' => $a->id, 'numero' => 1 + (int) $tentativi->max('numero'), 'seme' => random_int(1, 2_000_000_000), 'iniziato_il' => now(), 'scade_il' => $fine]);
        });
    }

    /** Salva le risposte arrivate dal browser. Falso se il tentativo è già chiuso o il tempo è finito. */
    public function salva(Tentativo $t, array $risposte): bool
    {
        return DB::transaction(function () use ($t, $risposte) {
            $t = Tentativo::with('elemento.domande')->lockForUpdate()->find($t->id);
            if (! $t->aperto() || $t->tempoFinito()) {
                return false;
            }
            $t->update(['risposte' => $t->elemento->domande->mapWithKeys(fn ($d) => [$d->id => $this->pulisci($d, $risposte[$d->id] ?? null)])->reject(fn ($r) => $r === null)->all()]);

            return true;
        });
    }

    /** Chiude il tentativo con le ultime risposte salvate e corregge tutto ciò che si può correggere da solo. */
    public function chiudi(Tentativo $t): Tentativo
    {
        return DB::transaction(function () use ($t) {
            $t = Tentativo::with('elemento.domande')->lockForUpdate()->find($t->id);
            if (! $t->aperto()) {
                return $t;
            }
            $t->update([
                'consegnato_il' => $t->scade_il ? now()->min($t->scade_il) : now(),
                'punteggi' => $t->elemento->domande->mapWithKeys(fn ($d) => [$d->id => $this->punteggio($d, $t->risposte[$d->id] ?? null)])->all(),
            ]);
            $c = Consegna::firstOrNew(['elemento_id' => $t->elemento_id, 'alunno_id' => $t->alunno_id]);
            $c->fill(['consegnata_il' => $t->consegnato_il, 'invii' => $c->invii + 1, 'in_ritardo' => $t->elemento->scadenza !== null && $t->consegnato_il > $t->elemento->scadenza] + ($c->stato === 'restituita' ? [] : ['stato' => 'consegnata']))->save();

            return $t;
        });
    }

    /** Tentativo che conta: il migliore fra quelli consegnati. */
    public function migliore(Collection $tentativi): ?Tentativo
    {
        return $tentativi->reject->aperto()->sortBy([fn ($a, $b) => $b->punti <=> $a->punti, fn ($a, $b) => $a->numero <=> $b->numero])->first();
    }

    public function massimo(Elemento $e): float
    {
        return round($e->domande->sum('punti'), 2);
    }

    /** Voto proposto dal punteggio; null se manca la correzione di una risposta aperta. */
    public function proposta(Elemento $e, ?Tentativo $t): ?string
    {
        return $t?->corretto() && ($m = $this->massimo($e)) > 0 ? $e->corso->votoPer($t->punti / $m) : null;
    }

    /** Lo studente può vedere punteggio e correzione. */
    public function risultatiVisibili(Elemento $e, ?Consegna $c): bool
    {
        return $c?->stato === 'restituita' || match ($e->regola('risultati')) {
            'subito' => $c?->consegnata_il !== null,
            'scadenza' => $e->scaduto() && $c?->consegnata_il !== null,
            default => false,
        };
    }

    /** Le risposte giuste si mostrano solo quando lo studente non può più rispondere. */
    public function correttoVisibile(Elemento $e, ?Consegna $c, Collection $tentativi): bool
    {
        return $e->regola('corrette') && $this->risultatiVisibili($e, $c) && ! $tentativi->contains->aperto()
            && ($c->stato === 'restituita' || ! $e->aperto() || $this->tentativiRimasti($e, $tentativi->count(), $c) === 0);
    }

    /** Testo leggibile di una risposta, per la correzione. */
    public function leggibile(Domanda $d, mixed $r): string
    {
        if ($r === null || $r === []) {
            return '';
        }
        $opzioni = fn (string $k) => array_column($d->dati[$k], 'testo', 'id');

        return match ($d->tipo) {
            'scelta' => $opzioni('opzioni')[$r] ?? '',
            'multipla' => implode('; ', array_intersect_key($opzioni('opzioni'), array_flip($r))),
            'vf' => $r === 'v' ? 'Vero' : 'Falso',
            'abbina' => implode('; ', array_map(fn ($s, $x) => ($opzioni('sinistra')[$s] ?? '').' - '.($opzioni('destra')[$x] ?? ''), array_keys($r), $r)),
            default => (string) $r,
        };
    }

    public function soluzione(Domanda $d): string
    {
        return match ($d->tipo) {
            'scelta' => $this->leggibile($d, $d->dati['giuste'][0]),
            'multipla', 'abbina' => $this->leggibile($d, $d->dati['giuste']),
            'vf' => $this->leggibile($d, $d->dati['giusta']),
            'breve' => implode(' oppure ', $d->dati['accettate']),
            'numerica' => self::cifre($d->dati['valore']).($d->dati['tolleranza'] > 0 ? ' (tolleranza '.self::cifre($d->dati['tolleranza']).')' : ''),
            default => '',
        };
    }

    public static function cifre(float|int|null $n): string
    {
        return $n === null ? '-' : str_replace('.', ',', (string) round($n, 6));
    }
}
