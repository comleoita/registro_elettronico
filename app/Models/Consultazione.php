<?php

namespace App\Models;

use App\Casts\Formattato;
use App\Casts\Giorno;
use App\Models\Concerns\Tracciabile;
use App\Services\DestinatariCircolare;
use App\Support\Campi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Questionario per famiglie, studenti e docenti.
 *
 * Se è anonima si salvano solo i totali di ogni risposta e, a parte, chi ha già risposto (un sì o no senza data).
 * Gli esiti compaiono solo a consultazione chiusa, che non si può più riaprire: confrontandoli nel tempo
 * si potrebbe capire chi ha risposto che cosa.
 */
class Consultazione extends Model
{
    use Tracciabile;

    public const RUOLI = ['genitori' => 'Genitori', 'studenti' => 'Studenti', 'docenti' => 'Docenti'];

    /** Sotto tre risposte l'anonimato non avrebbe senso: la scuola può solo alzare la soglia. */
    public const SOGLIA_MINIMA = 3;

    protected $table = 'consultazioni';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['descrizione' => Formattato::class, 'domande' => 'array', 'ruoli' => 'array', 'classi' => 'array', 'anonima' => 'boolean', 'per_classe' => 'boolean', 'esiti_pubblici' => 'boolean', 'consolidata' => 'boolean', 'apre' => Giorno::class, 'chiude' => Giorno::class, 'promemoria_il' => Giorno::class, 'pubblicata_il' => 'datetime', 'chiusa_il' => 'datetime'];
    }

    public static function sogliaScuola(): int
    {
        return max(self::SOGLIA_MINIMA, (int) impostazione('consultazioni_soglia', '5'));
    }

    public function autore(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function destinatari()
    {
        return DB::table('consultazione_destinatari')->where('consultazione_id', $this->id);
    }

    private function conteggi()
    {
        return DB::table('consultazione_conteggi')->where('consultazione_id', $this->id);
    }

    public function chiusa(): bool
    {
        return $this->pubblicata_il !== null && ($this->chiusa_il !== null || $this->chiude < today());
    }

    public function aperta(): bool
    {
        return $this->pubblicata_il !== null && ! $this->chiusa() && $this->apre <= today();
    }

    public function getStatoAttribute(): string
    {
        return match (true) {
            ! $this->pubblicata_il => 'Bozza',
            $this->chiusa() => 'Chiusa',
            $this->apre > today() => 'Programmata',
            default => 'Aperta',
        };
    }

    /** Consultazioni aperte a cui l'utente non ha ancora risposto. */
    public function scopeDaCompilare(Builder $q, User $u): void
    {
        $g = today()->format('Y-m-d');
        $q->whereNotNull('pubblicata_il')->whereNull('chiusa_il')->where('apre', '<=', $g)->where('chiude', '>=', $g)
            ->whereExists(fn ($w) => $w->selectRaw('1')->from('consultazione_destinatari')->whereColumn('consultazione_id', 'consultazioni.id')->where(['user_id' => $u->id, 'risposto' => false]));
    }

    public function scopeRicevuteDa(Builder $q, User $u): void
    {
        $q->whereNotNull('pubblicata_il')->where('apre', '<=', today()->format('Y-m-d'))
            ->whereExists(fn ($w) => $w->selectRaw('1')->from('consultazione_destinatari')->whereColumn('consultazione_id', 'consultazioni.id')->where('user_id', $u->id));
    }

    /**
     * Utenti coinvolti, ciascuno una sola volta, con la classe di appartenenza.
     * Chi ha più figli conta nella classe del primo; i docenti non hanno classe.
     *
     * @return Collection<int, ?int> user_id => classe_id
     */
    public function calcolaDestinatari(): Collection
    {
        $elenco = [];
        $oggi = today()->format('Y-m-d');
        $iscrizioni = Iscrizione::with(['alunno.genitori'])->whereIn('classe_id', Classe::correnti()->reorder()->when($this->classi, fn ($q) => $q->whereIn('id', $this->classi))->select('id'))
            ->where('dal', '<=', $oggi)->where(fn ($q) => $q->whereNull('al')->orWhere('al', '>=', $oggi))->orderBy('alunno_id')->get();
        foreach ($iscrizioni as $i) {
            if (in_array('studenti', $this->ruoli, true) && $i->alunno->user_id) {
                $elenco[$i->alunno->user_id] ??= $i->classe_id;
            }
            if (in_array('genitori', $this->ruoli, true)) {
                foreach ($i->alunno->genitori->pluck('user_id')->filter() as $id) {
                    $elenco[$id] ??= $i->classe_id;
                }
            }
        }
        if (in_array('docenti', $this->ruoli, true)) {
            $regole = $this->classi ? array_map(fn ($c) => (object) ['gruppo' => 'classe_docenti', 'riferimento_id' => (int) $c], $this->classi) : [(object) ['gruppo' => 'docenti', 'riferimento_id' => null]];
            foreach (app(DestinatariCircolare::class)->utenti($regole) as $id) {
                $elenco += [$id => null];
            }
        }
        $attivi = User::whereIn('id', array_keys($elenco))->where('attivo', true)->pluck('id')->flip();

        return collect($elenco)->intersectByKeys($attivi);
    }

    public function pubblica(Collection $destinatari): void
    {
        DB::transaction(function () use ($destinatari) {
            $this->update(['pubblicata_il' => now()]);
            foreach ($destinatari->map(fn ($classe, $id) => ['consultazione_id' => $this->id, 'user_id' => $id, 'classe_id' => $classe, 'risposto' => false])->sortBy('user_id')->chunk(200) as $righe) {
                DB::table('consultazione_destinatari')->insert($righe->values()->all());
            }
            // Tutte le righe dei totali nascono ora, a zero: la loro presenza non dice nulla su chi risponde.
            $classi = $this->per_classe ? $destinatari->unique()->sort()->values()->all() : [null];
            $righe = [];
            foreach ($classi as $classe) {
                foreach ($this->domande as $d) {
                    foreach (['', ...array_map('strval', array_keys(Campi::valori($d)))] as $v) {
                        $righe[] = ['consultazione_id' => $this->id, 'domanda' => $d['id'], 'valore' => $v, 'classe_id' => $classe, 'numero' => 0];
                    }
                }
            }
            foreach (array_chunk($righe, 150) as $blocco) {
                DB::table('consultazione_conteggi')->insert($blocco);
            }
        });
    }

    /** Registra le risposte una sola volta; nelle anonime non resta alcun legame con la persona. */
    public function rispondi(User $u, array $risposte): bool
    {
        return DB::transaction(function () use ($u, $risposte) {
            $mia = $this->destinatari()->where('user_id', $u->id);
            $classe = $this->per_classe ? (clone $mia)->value('classe_id') : null;
            if (! (clone $mia)->where('risposto', false)->update(['risposto' => true])) {
                return false;
            }
            foreach ($this->domande as $d) {
                $v = $risposte[$d['id']] ?? null;
                if ($v === null) {
                    continue;
                }
                $chiavi = $d['tipo'] === 'area' ? [] : (str_starts_with($d['tipo'], 'scala') ? [(string) $v] : array_map(fn ($x) => (string) array_search($x, $d['opzioni'], true), (array) $v));
                $this->conteggi()->where('domanda', $d['id'])->whereIn('valore', ['', ...$chiavi])->where('classe_id', $classe)->increment('numero');
                if ($d['tipo'] === 'area' && $this->anonima) {
                    DB::table('consultazione_testi')->insert(['id' => (string) Str::uuid(), 'consultazione_id' => $this->id, 'domanda' => $d['id'], 'testo' => $v]);
                }
            }
            if (! $this->anonima) {
                DB::table('consultazione_nominali')->insert(['consultazione_id' => $this->id, 'user_id' => $u->id, 'risposte' => json_encode($risposte), 'created_at' => now()]);
            }

            return true;
        });
    }

    /** @return array{0: int, 1: int} risposte e destinatari */
    public function partecipazione(): array
    {
        $r = $this->destinatari()->selectRaw('count(*) as totale, sum(risposto) as risposte')->first();

        return [(int) $r->risposte, (int) $r->totale];
    }

    /** Partecipazione per ruolo: nome => [risposte, destinatari]. */
    public function partecipazionePerRuolo(): array
    {
        $righe = $this->destinatari()->join('users', 'users.id', '=', 'user_id')->groupBy('ruolo')->selectRaw('ruolo, count(*) as totale, sum(risposto) as risposte')->get()->keyBy('ruolo');
        $esito = [];
        foreach ($righe as $ruolo => $r) {
            $n = ['genitore' => 'Genitori', 'studente' => 'Studenti'][$ruolo] ?? 'Docenti';
            $esito[$n] = [($esito[$n][0] ?? 0) + (int) $r->risposte, ($esito[$n][1] ?? 0) + (int) $r->totale];
        }

        return $esito;
    }

    /** Gli esiti di un'anonima si leggono solo a consultazione chiusa e sopra la soglia. */
    public function esitiLeggibili(): bool
    {
        return ! $this->anonima || ($this->chiusa() && $this->partecipazione()[0] >= $this->soglia);
    }

    /**
     * Alla chiusura unisce per sempre le classi con poche risposte. Se anche il gruppo unito resta sotto la soglia
     * vi entra la classe più piccola fra le altre: così non si ricava per differenza dal totale.
     */
    public function consolida(): void
    {
        if (! $this->anonima || ! $this->per_classe || $this->consolidata || ! $this->chiusa()) {
            return;
        }
        DB::transaction(function () {
            if (! self::whereKey($this->id)->where('consolidata', false)->update(['consolidata' => true])) {
                return;
            }
            foreach ($this->domande as $d) {
                $unite = self::classiDaUnire($this->conteggi()->where(['domanda' => $d['id'], 'valore' => ''])->whereNotNull('classe_id')->pluck('numero', 'classe_id')->all(),
                    (int) $this->conteggi()->where(['domanda' => $d['id'], 'valore' => ''])->whereNull('classe_id')->sum('numero'), $this->soglia);
                if (! $unite) {
                    continue;
                }
                $righe = fn () => $this->conteggi()->where('domanda', $d['id'])->where(fn ($q) => $q->whereNull('classe_id')->orWhereIn('classe_id', $unite));
                $somme = $righe()->groupBy('valore')->selectRaw('valore, sum(numero) as n')->pluck('n', 'valore');
                $righe()->delete();
                DB::table('consultazione_conteggi')->insert($somme->map(fn ($n, $v) => ['consultazione_id' => $this->id, 'domanda' => $d['id'], 'valore' => (string) $v, 'classe_id' => null, 'numero' => $n])->values()->all());
            }
        });
        $this->consolidata = true;
        $this->syncOriginal();
    }

    /** @param  array<int, int>  $risposte  classe => risposte */
    public static function classiDaUnire(array $risposte, int $senzaClasse, int $soglia): array
    {
        asort($risposte);
        $unite = array_keys(array_filter($risposte, fn ($n) => $n < $soglia));
        $gruppo = $senzaClasse + array_sum(array_intersect_key($risposte, array_flip($unite)));
        foreach (array_diff_key($risposte, array_flip($unite)) as $classe => $n) {
            if ($gruppo === 0 || $gruppo >= $soglia) {
                break;
            }
            $unite[] = $classe;
            $gruppo += $n;
        }

        return $unite;
    }

    /**
     * Esiti di ogni domanda. Le domande anonime con meno risposte della soglia restano nascoste.
     *
     * @return list<array{domanda: array, risposte: int, nascosta: bool, valori: list<array{0: string, 1: int, 2: float}>, media: ?float, testi: array, classi: list<array{0: string, 1: int, 2: array<int, float>}>}>
     */
    public function esiti(bool $dettagli = true): array
    {
        $this->consolida();
        $conteggi = $this->conteggi()->get()->groupBy('domanda');
        $testi = collect();
        if ($dettagli) {
            $testi = $this->anonima ? DB::table('consultazione_testi')->where('consultazione_id', $this->id)->orderBy('id')->get()->groupBy('domanda')->map->pluck('testo') : $this->testiNominali();
        }
        $nomi = Classe::whereIn('id', $this->conteggi()->whereNotNull('classe_id')->select('classe_id'))->orderBy('ordine')->orderBy('anno')->orderBy('sezione')->get()->mapWithKeys(fn ($c) => [$c->id => $c->nome]);

        return collect($this->domande)->map(function ($d) use ($conteggi, $testi, $nomi, $dettagli) {
            $righe = $conteggi[$d['id']] ?? collect();
            $n = (int) $righe->where('valore', '')->sum('numero');
            $nascosta = ($this->anonima || ! $dettagli) && $n < $this->soglia;
            $e = ['domanda' => $d, 'risposte' => $n, 'nascosta' => $nascosta, 'valori' => [], 'media' => null, 'testi' => [], 'classi' => []];
            if ($nascosta) {
                return ['risposte' => 0] + $e;
            }
            $conta = fn (Collection $r) => array_map(fn ($k) => (int) $r->where('valore', (string) $k)->sum('numero'), array_combine(array_keys(Campi::valori($d)), array_keys(Campi::valori($d))));
            $quanti = $conta($righe);
            foreach (Campi::valori($d) as $k => $nome) {
                $e['valori'][] = [$nome, $quanti[$k], $n ? round($quanti[$k] * 100 / $n, 1) : 0];
            }
            if (str_starts_with($d['tipo'], 'scala') && $n) {
                $e['media'] = round(array_sum(array_map(fn ($k, $q) => $k * $q, array_keys($quanti), $quanti)) / $n, 2);
            }
            $e['testi'] = ($testi[$d['id']] ?? collect())->all();
            if ($this->per_classe && $dettagli && $d['tipo'] !== 'area') {
                $gruppi = $nomi->map(fn ($nome, $id) => [$nome, $id])->values()->push([$this->anonima ? 'Altri: classi con poche risposte e docenti' : 'Docenti', null]);
                foreach ($gruppi as [$nome, $id]) {
                    $sue = $righe->filter(fn ($r) => $id === null ? $r->classe_id === null : (int) $r->classe_id === $id);
                    if ($m = (int) $sue->where('valore', '')->sum('numero')) {
                        $e['classi'][] = [$nome, $m, array_values(array_map(fn ($q) => round($q * 100 / $m, 1), $conta($sue)))];
                    }
                }
            }

            return $e;
        })->all();
    }

    /** Solo per le nominali: utente, risposte e data. */
    public function nominali(): Collection
    {
        return $this->anonima ? collect() : DB::table('consultazione_nominali')->join('users', 'users.id', '=', 'user_id')->where('consultazione_id', $this->id)->orderBy('cognome')->orderBy('nome')
            ->get(['cognome', 'nome', 'ruolo', 'risposte', 'consultazione_nominali.created_at'])->map(fn ($r) => ['nome' => $r->cognome.' '.$r->nome, 'ruolo' => $r->ruolo, 'il' => $r->created_at, 'risposte' => json_decode($r->risposte, true)]);
    }

    private function testiNominali(): Collection
    {
        $righe = $this->nominali();

        return collect($this->domande)->where('tipo', 'area')->mapWithKeys(fn ($d) => [$d['id'] => $righe->filter(fn ($r) => isset($r['risposte'][$d['id']]))->map(fn ($r) => $r['risposte'][$d['id']].' ('.$r['nome'].')')->values()]);
    }

    public function datiPerLog(array $dati): array
    {
        return array_diff_key($dati, array_flip(['descrizione', 'domande', 'created_at', 'updated_at']));
    }
}
