<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\AssenzaDocente;
use App\Models\Chiusura;
use App\Models\Circolare;
use App\Models\Classe;
use App\Models\Disposizione;
use App\Models\Docente;
use App\Models\EventoAgenda;
use App\Models\EventoPresenza;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Scioperi\ClasseSciopero;
use App\Models\Scioperi\Risposta;
use App\Models\Scioperi\Sciopero;
use App\Models\Scioperi\Servizio;
use App\Models\Sito\Contenuto;
use App\Models\User;
use App\Models\VariazioneOrario;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Giornate di sciopero (L. 146/1990 e accordo del 2 dicembre 2020): inviti, previsione, presenze e dati finali.
 * Chi non risponde o non firma non è mai considerato in sciopero: lo decide una persona.
 */
class Scioperi
{
    /** Assenze che in realtà sono lavoro fuori dalla classe, o un'ora ceduta a un collega. */
    private const AL_LAVORO = ['gita', 'servizio', 'scambio'];

    public function __construct(private AssenzeDocenti $assenze, private Notifiche $notifiche) {}

    /** Avvertenza se la data cade in un periodo in cui non si può scioperare. */
    public static function periodoVietato(Carbon $data): ?string
    {
        if ($data->month === 9 && $data->day <= 5) {
            return 'Dal 1° al 5 settembre non si possono proclamare scioperi.';
        }
        foreach (Chiusura::where('al', '<', $data->format('Y-m-d'))->where('al', '>=', $data->copy()->subDays(8)->format('Y-m-d'))->get() as $c) {
            $lunga = $c->dal->diffInDays($c->al) >= 3;
            $festa = ($c->dal->month === 12 && $c->al->gte($c->dal->copy()->endOfMonth()->startOfDay()->day(25))) || in_array($c->dal->month, [3, 4], true);
            if ($lunga && $festa && $data->lte(Chiusura::prossimaLezione($c->al)->addDays(3))) {
                return 'Nei tre giorni dopo la ripresa delle lezioni, a Natale e a Pasqua, non si possono proclamare scioperi.';
            }
        }

        return null;
    }

    /** Lezioni che cadono nello sciopero: tutte, o solo la prima o l'ultima ora di ogni classe. */
    private function lezioni(Sciopero $s, bool $tutte = false): Collection
    {
        $lezioni = ModuliFamiglie::giornoSenzaLezioni($s->data) ? collect() : $this->assenze->lezioni($s->data)->toBase();
        if ($tutte || $s->durata === 'giornata') {
            return $lezioni;
        }

        return $lezioni->groupBy('cattedra.classe_id')->flatMap(fn ($l) => $l->where('ora', $s->durata === 'prima' ? $l->min('ora') : $l->max('ora')))->values();
    }

    /** @return Collection<int, AssenzaDocente> assenze per altri motivi, per docente */
    private function altreAssenze(Sciopero $s): Collection
    {
        return AssenzaDocente::valideIl($s->data)->whereNull('sciopero_id')->whereNotIn('motivo', self::AL_LAVORO)->get()->groupBy('docente_id')->toBase();
    }

    /**
     * Tutto il personale a cui si rivolge lo sciopero, con la situazione di ciascuno.
     * Conta, nell'ordine: ciò che è scritto a mano, la firma di almeno un'ora, un'assenza già registrata, l'adesione dichiarata.
     *
     * @return Collection<string, object> per chiave ("d12", "u7")
     */
    public function persone(Sciopero $s): Collection
    {
        $scelte = $s->risposte()->get()->pluck('scelta', 'user_id');
        $aMano = $s->presenze()->get()->pluck('stato', 'persona');
        $righe = collect();
        if ($s->riguardaDocenti()) {
            $lezioni = $this->lezioni($s)->groupBy('in_cattedra');
            $adDisposizione = $s->durata === 'giornata' && ! ModuliFamiglie::giornoSenzaLezioni($s->data) ? Disposizione::where('giorno', $s->data->dayOfWeekIso)->get()->groupBy('docente_id') : collect();
            $assenze = $this->altreAssenze($s);
            $firme = Lezione::where('data', $s->data->format('Y-m-d'))->get()->groupBy('docente_id');
            $fuori = AssenzaDocente::valideIl($s->data)->whereIn('motivo', ['gita', 'servizio'])->pluck('docente_id')->flip();
            foreach (Docente::with('user')->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get() as $d) {
                if (! $d->inServizio($s->data)) {
                    continue;
                }
                $sue = $lezioni->get($d->id, collect());
                $ore = $sue->pluck('ora')->merge($adDisposizione->get($d->id, collect())->pluck('ora'))->unique()->sort()->values();
                $sueFirme = $firme->get($d->id, collect())->when($s->durata !== 'giornata', fn ($f) => $f->whereIn('ora', $ore->all()));
                // Una firma messa nei giorni dopo non prova che il docente fosse a scuola.
                $inGiornata = $sueFirme->filter(fn ($l) => $l->created_at?->isSameDay($s->data))->pluck('ora')->unique()->count();
                $righe->put('d'.$d->id, $this->riga($aMano->get('d'.$d->id), $scelte->get($d->user_id), [
                    'chiave' => 'd'.$d->id, 'gruppo' => 'docenti', 'nome' => $d->nominativo, 'user_id' => $d->user_id, 'docente_id' => $d->id, 'ore' => $ore, 'firmate' => $inGiornata, 'tardive' => $sueFirme->pluck('ora')->unique()->count() - $inGiornata,
                    'classi' => $sue->sortBy('ora')->map(fn ($o) => $o->cattedra->classe->nome)->unique()->values(), 'sedi' => $sue->map(fn ($o) => $o->cattedra->classe->sede)->unique()->values(),
                    'assente' => $ore->isNotEmpty() && $ore->every(fn ($o) => $assenze->get($d->id, collect())->contains(fn ($a) => $a->copre($o))), 'fuori' => isset($fuori[$d->id]),
                ]));
            }
        }
        if ($s->personale !== 'docenti') {
            foreach (User::whereIn('ruolo', Ruolo::ATA)->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get() as $u) {
                $righe->put('u'.$u->id, $this->riga($aMano->get('u'.$u->id), $scelte->get($u->id), [
                    'chiave' => 'u'.$u->id, 'gruppo' => 'ata', 'nome' => $u->nominativo, 'user_id' => $u->id, 'docente_id' => null, 'ruolo' => $u->ruolo->etichetta(), 'ore' => null, 'firmate' => 0, 'tardive' => 0,
                    'classi' => collect(), 'sedi' => collect(), 'assente' => false, 'fuori' => false,
                ]));
            }
        }

        return $righe;
    }

    private function riga(?string $aMano, ?string $scelta, array $r): object
    {
        $libero = $r['ore'] !== null && $r['ore']->isEmpty();
        [$stato, $nota] = match (true) {
            $aMano !== null => [$aMano, $aMano === 'sciopero' && $r['firmate'] ? "Risulta in sciopero, ma ha firmato {$r['firmate']} ".($r['firmate'] === 1 ? 'ora' : 'ore').' nel registro' : null],
            $scelta === 'aderisce' && $r['firmate'] > 0 => ['verificare', 'Ha dichiarato di aderire, ma ha firmato nel registro'],
            $r['firmate'] > 0 => ['presente', $r['ore'] && $r['firmate'] < $r['ore']->count() ? "Firmate {$r['firmate']} ore su {$r['ore']->count()}" : 'Ha firmato nel registro'],
            $r['assente'] => ['assente', 'Assenza già registrata'],
            // Chi quel giorno non lavora non può scioperare, anche se ha detto di aderire.
            $libero => ['libero', null],
            $scelta === 'aderisce' => ['sciopero', 'Lo ha dichiarato'],
            $r['fuori'] => ['presente', 'Fuori sede per la scuola'],
            $r['tardive'] > 0 => ['verificare', 'Ha firmato, ma in un altro giorno'],
            default => ['verificare', null],
        };

        return (object) ($r + ['scelta' => $scelta, 'stato' => $stato, 'nota' => $nota, 'a_mano' => $aMano !== null]);
    }

    /**
     * Previsione per classe: quante ore hanno di certo un docente, quante no e quante non si sanno.
     *
     * @return Collection<int, object>
     */
    public function classi(Sciopero $s): Collection
    {
        $tutte = $this->lezioni($s, true)->reject(fn ($o) => $o->cattedra->sostegno());
        $nello = $s->riguardaDocenti() ? $this->lezioni($s)->pluck('id')->flip() : collect();
        $scelte = $s->risposte()->get()->pluck('scelta', 'user_id');
        $utenti = Docente::whereIn('id', $tutte->pluck('in_cattedra')->unique())->pluck('user_id', 'id');
        $assenze = AssenzaDocente::valideIl($s->data)->whereNull('sciopero_id')->get()->groupBy('docente_id');
        $decise = $s->classi()->get()->keyBy('classe_id');
        $stato = fn ($o) => match (true) {
            $assenze->get($o->in_cattedra, collect())->contains(fn ($a) => $a->copre($o->ora)) => 0,
            ! isset($nello[$o->id]) || $scelte->get($utenti[$o->in_cattedra] ?? 0) === 'non_aderisce' => 2,
            $scelte->get($utenti[$o->in_cattedra] ?? 0) === 'aderisce' => 0,
            default => 1,
        };

        return $tutte->groupBy('cattedra.classe_id')->map(function ($l) use ($stato, $decise) {
            $ore = $l->groupBy('ora')->sortKeys()->map(function ($insieme) use ($stato) {
                $divisa = $insieme->contains(fn ($a) => $insieme->contains(fn ($b) => $a->cattedra->separataDa($b->cattedra)));
                $stati = $insieme->map($stato);

                return ['mancante', 'incerta', 'coperta'][$divisa ? $stati->min() : $stati->max()];
            });
            $classe = $l->first()->cattedra->classe;

            return (object) ['classe' => $classe, 'ore' => $ore, 'conta' => $ore->countBy(fn ($x) => $x), 'decisione' => $decise->get($classe->id)];
        })->sortBy(fn ($r) => $r->classe->sede.' '.$r->classe->nome, SORT_NATURAL)->values();
    }

    /** Persone da invitare a rispondere. */
    private function utenti(Sciopero $s): Collection
    {
        return $this->persone($s)->pluck('user_id')->filter()->unique()->values();
    }

    public function invita(Sciopero $s): int
    {
        $utenti = $this->utenti($s);
        $s->update(['invitati_il' => now(), 'risposte_entro' => $s->risposte_entro ?? today()->addDays(4)->min($s->data)]);
        $this->notifiche->invia($utenti, 'sciopero', $s->nome, 'Se vuoi, entro il '.$s->risposte_entro->format('d/m/Y').' puoi comunicare se aderisci. Rispondere non è obbligatorio.', route('scioperi.risposta', $s));

        return $utenti->count();
    }

    /** Motivo per cui la risposta non si può registrare, oppure null. */
    public function rispondi(Sciopero $s, User $u, string $scelta): ?string
    {
        return DB::transaction(function () use ($s, $u, $scelta) {
            $r = Risposta::where(['sciopero_id' => $s->id, 'user_id' => $u->id])->lockForUpdate()->first();
            if ($r?->scelta === 'aderisce') {
                return $scelta === 'aderisce' ? null : 'Hai già dichiarato di aderire: questa scelta non si può cambiare.';
            }
            Risposta::updateOrCreate(['sciopero_id' => $s->id, 'user_id' => $u->id], ['scelta' => $scelta]);

            return null;
        });
    }

    /** @param list<string> $chiavi */
    public function segna(Sciopero $s, array $chiavi, ?string $stato, User $autore): int
    {
        $persone = $this->persone($s)->only($chiavi);
        DB::transaction(function () use ($s, $persone, $stato, $autore) {
            foreach ($persone as $p) {
                $stato === null ? $s->presenze()->where('persona', $p->chiave)->delete()
                    : $s->presenze()->updateOrCreate(['persona' => $p->chiave], ['stato' => $stato, 'registrata_da' => $autore->id]);
                $this->allinea($s, $p, $stato);
            }
        });
        LogAttivita::scrivi('modifica', $s, ['presenze aggiornate' => $persone->count()]);

        return $persone->count();
    }

    /**
     * Le ore di chi sciopera si vedono fra quelle da coprire. Il motivo non dice che si tratta di sciopero e il registro
     * delle attività non ne tiene traccia: per questo si scrive e si cancella senza eventi.
     */
    private function allinea(Sciopero $s, object $p, ?string $stato): void
    {
        if (! $p->docente_id) {
            return;
        }
        $sue = AssenzaDocente::where(['sciopero_id' => $s->id, 'docente_id' => $p->docente_id]);
        if ($stato !== 'sciopero') {
            $sue->delete();

            return;
        }
        if ($p->ore->isEmpty() || $sue->exists()) {
            return;
        }
        $ore = $s->durata === 'giornata' ? [[null, null]] : $p->ore->map(fn ($o) => [$o, $o])->all();
        foreach ($ore as [$da, $a]) {
            AssenzaDocente::withoutEvents(fn () => AssenzaDocente::create(['docente_id' => $p->docente_id, 'dal' => $s->data, 'al' => $s->data, 'ora_da' => $da, 'ora_a' => $a, 'motivo' => 'altro', 'sciopero_id' => $s->id]));
        }
    }

    /**
     * Salva le decisioni per classe; restituisce il motivo se una non è possibile.
     *
     * @param  array<int, array{decisione?: string, ora?: mixed}>  $scelte
     */
    public function decidi(Sciopero $s, array $scelte): ?string
    {
        $classi = $this->classi($s)->keyBy(fn ($r) => $r->classe->id);
        foreach (array_intersect_key($scelte, $classi->all()) as $id => $x) {
            $ore = $classi[$id]->ore->keys();
            $tipo = $x['decisione'] ?? null;
            if (($tipo === 'entrata' && ($x['ora'] <= $ore->min() || $x['ora'] > $ore->max())) || ($tipo === 'uscita' && ($x['ora'] < $ore->min() || $x['ora'] >= $ore->max()))) {
                return "{$classi[$id]->classe->nome}: con quest'ora l'orario non cambierebbe, oppure la classe non farebbe lezione.";
            }
        }
        DB::transaction(function () use ($s, $scelte, $classi) {
            foreach (array_intersect_key($scelte, $classi->all()) as $id => $x) {
                $riga = $s->classi()->firstOrNew(['classe_id' => $id]);
                if (empty($x['decisione'])) {
                    $this->togliVariazione($riga);
                    $riga->exists && $riga->delete();

                    continue;
                }
                $riga->fill(['decisione' => $x['decisione'], 'ora' => in_array($x['decisione'], ['entrata', 'uscita'], true) ? (int) $x['ora'] : null]);
                if ($riga->isDirty() && $riga->exists) {
                    $this->togliVariazione($riga);
                }
                $riga->save();
            }
        });

        return null;
    }

    private function togliVariazione(ClasseSciopero $riga): void
    {
        if ($v = $riga->variazione) {
            $v->evento?->delete();
            $v->delete();
            $riga->variazione_id = null;
        }
    }

    /** Scrive nell'agenda delle classi le decisioni non ancora comunicate. Una classe con lezioni regolari non riceve nulla. */
    public function comunica(Sciopero $s, User $autore): int
    {
        $lezioni = $this->lezioni($s, true)->groupBy('cattedra.classe_id');
        $fatte = 0;
        DB::transaction(function () use ($s, $autore, $lezioni, &$fatte) {
            foreach ($s->classi()->with('classe')->whereNull('variazione_id')->where('decisione', '!=', 'regolare')->get() as $riga) {
                $ore = $lezioni->get($riga->classe_id, collect())->pluck('ora');
                [$da, $a] = match ($riga->decisione) {
                    'entrata' => [$ore->min(), $riga->ora - 1], 'uscita' => [$riga->ora + 1, $ore->max()], default => [$ore->min(), $ore->max()],
                };
                if ($ore->isEmpty() || $da > $a || VariazioneOrario::where(['data' => $s->data->format('Y-m-d'), 'classe_id' => $riga->classe_id, 'tipo' => $riga->decisione])->exists()) {
                    continue;
                }
                $v = (new VariazioneOrario(['data' => $s->data, 'classe_id' => $riga->classe_id, 'tipo' => $riga->decisione, 'ora_da' => $da, 'ora_a' => $a, 'autore_id' => $autore->id]))->setRelation('classe', $riga->classe);
                $evento = EventoAgenda::create(['classe_id' => $riga->classe_id, 'autore_id' => $autore->id, 'tipo' => 'comunicazione', 'data' => $s->data, 'ora' => match ($riga->decisione) {
                    'uscita' => $da - 1, 'entrata' => $a + 1, default => null
                }, 'titolo' => $v->testo, 'descrizione' => '<p>'.$s->data->format('d/m/Y').': '.e($v->testo).', per uno sciopero del personale.</p>']);
                $v->fill(['evento_id' => $evento->id])->save();
                $riga->update(['variazione_id' => $v->id]);
                $fatte++;
            }
        });

        return $fatte;
    }

    /** Adesioni registrate negli scioperi chiusi di quest'anno e dell'anno prima. */
    public function precedenti(Sciopero $s): Collection
    {
        $dal = anno_corrente()?->inizio->copy()->subYear() ?? $s->data->copy()->subYear();

        return Sciopero::where('stato', 'chiuso')->where('data', '<', $s->data->format('Y-m-d'))->where('data', '>=', $dal->format('Y-m-d'))->orderBy('data')->get()
            ->map(fn ($p) => $p->data->format('d/m/Y').', '.self::inRiga($p->sigle).': '.self::percentuale($p->totali).' di adesione');
    }

    public static function percentuale(?array $totali): string
    {
        $n = array_sum(array_column($totali['personale'] ?? [], 'totale'));

        return $n ? number_format(100 * array_sum(array_column($totali['personale'], 'sciopero')) / $n, 1, ',', '').'%' : 'nessun dato';
    }

    public static function inRiga(?string $t): string
    {
        return implode(', ', array_filter(array_map('trim', explode("\n", (string) $t))));
    }

    /** Bozza di circolare: numero, protocollo e firma seguono la strada di sempre quando la si pubblica. */
    public function circolare(Sciopero $s, string $per, User $autore): Circolare
    {
        $campo = "circolare_{$per}_id";
        if ($s->$campo && ($c = Circolare::find($s->$campo))) {
            return $c;
        }
        $testo = view("scioperi.testi.$per", ['s' => $s, 'precedenti' => $this->precedenti($s), 'classi' => $s->classi()->with('classe')->get()->sortBy(fn ($r) => $r->classe->sede.' '.$r->classe->nome, SORT_NATURAL)])->render();

        return DB::transaction(function () use ($s, $per, $autore, $campo, $testo) {
            $c = Circolare::create(['anno_scolastico_id' => anno_corrente()->id, 'autore_id' => $autore->id, 'tipo' => 'circolare', 'titolo' => $s->nome.($per === 'famiglie' ? ': informazioni per le famiglie' : ': comunicazione al personale'), 'testo' => $testo]);
            $gruppi = $per === 'famiglie' ? ['genitori', 'studenti'] : ['tutti' => ['docenti', 'ata'], 'docenti' => ['docenti'], 'ata' => ['ata']][$s->personale];
            $c->regole()->createMany(array_map(fn ($g) => ['gruppo' => $g], $gruppi));
            $s->update([$campo => $c->id]);

            return $c;
        });
    }

    public function assegnaServizio(Sciopero $s, User $u, string $servizio): void
    {
        Servizio::updateOrCreate(['sciopero_id' => $s->id, 'user_id' => $u->id], ['servizio' => $servizio, 'sostituzione_chiesta_il' => null, 'esito' => null]);
        $this->notifiche->invia([$u], 'sciopero', $s->nome.': servizio da garantire', "Sei fra le persone scelte per: $servizio.", route('scioperi.risposta', $s));
    }

    /** Entro il giorno dopo la comunicazione chi vuole scioperare può chiedere di essere sostituito. */
    public function puoChiedereSostituzione(Sciopero $s, ?Servizio $x, ?string $scelta): bool
    {
        return $s->attivo() && $x && $scelta === 'aderisce' && ! $x->sostituzione_chiesta_il && today()->lte($x->updated_at->copy()->addDay()->startOfDay()) && today()->lt($s->data);
    }

    public function chiediSostituzione(Sciopero $s, Servizio $x): void
    {
        $x->update(['sostituzione_chiesta_il' => now()]);
        $this->notifiche->invia(User::gestoriScioperi()->pluck('id'), 'sciopero', $s->nome.': richiesta di sostituzione', 'Una persona scelta per un servizio da garantire chiede di essere sostituita. Va risposto entro 24 ore.', route('scioperi.show', $s));
    }

    public function decidiSostituzione(Sciopero $s, Servizio $x, bool $si): void
    {
        $x->update(['esito' => $si ? 'accolta' : 'respinta']);
        $this->notifiche->invia([$x->user_id], 'sciopero', $s->nome.': servizio da garantire', $si ? 'La sostituzione è stata trovata: puoi scioperare.' : 'La sostituzione non è possibile: devi garantire il servizio.', route('scioperi.risposta', $s));
    }

    /**
     * Numeri senza nomi, da riportare nel SIDI. Una classe è ridotta del tutto se nessuna ora è stata firmata, in parte se ne manca qualcuna.
     *
     * @return array{personale: array<string, array<string, int>>, classi: array<string, int>, plessi: array<string, int>}
     */
    public function totali(Sciopero $s): array
    {
        $personale = [];
        foreach ($this->persone($s)->groupBy('gruppo') as $g => $righe) {
            $n = $righe->countBy('stato');
            $personale[$g] = ['totale' => $righe->count()] + collect(['presente', 'sciopero', 'assente', 'libero', 'verificare'])->mapWithKeys(fn ($x) => [$x => $n[$x] ?? 0])->all();
        }
        $lezioni = $this->lezioni($s, true)->reject(fn ($o) => $o->cattedra->sostegno())->groupBy('cattedra.classe_id');
        $firmate = modulo('registro') ? Lezione::where('data', $s->data->format('Y-m-d'))->get(['classe_id', 'ora'])->groupBy('classe_id')->map(fn ($l) => $l->pluck('ora')->unique()) : null;
        $decise = $s->classi()->pluck('decisione', 'classe_id');
        $ridotte = $lezioni->map(function ($l, $id) use ($firmate, $decise) {
            if (($decise[$id] ?? null) === 'sospesa') {
                return 'totale';
            }
            if ($firmate === null) {
                return in_array($decise[$id] ?? null, ['entrata', 'uscita'], true) ? 'parziale' : 'nessuna';
            }
            $ore = $l->pluck('ora')->unique();
            $fatte = $ore->intersect($firmate->get($id, collect()))->count();

            return $fatte === 0 ? 'totale' : ($fatte < $ore->count() ? 'parziale' : 'nessuna');
        });
        $sedi = Classe::whereIn('id', $lezioni->keys())->pluck('sede', 'id');
        $plessi = $ridotte->groupBy(fn ($x, $id) => $sedi[$id] ?? '')->map(fn ($x) => $x->every(fn ($y) => $y === 'totale') ? 'totale' : ($x->every(fn ($y) => $y === 'nessuna') ? 'nessuna' : 'parziale'));
        $conta = fn ($x) => ['totale' => $x->count(), 'chiuse' => $x->filter(fn ($y) => $y === 'totale')->count(), 'ridotte' => $x->filter(fn ($y) => $y === 'parziale')->count()];

        return ['personale' => $personale, 'classi' => $conta($ridotte), 'plessi' => $conta($plessi)];
    }

    public function chiudi(Sciopero $s, User $autore, ?float $trattenute): void
    {
        DB::transaction(function () use ($s, $autore, $trattenute) {
            $s->update(['stato' => 'chiuso', 'chiuso_il' => now(), 'totali' => $this->totali($s), 'trattenute' => $trattenute]);
            if ($s->assenze_alunni === 'giustificate') {
                EventoPresenza::where(['data' => $s->data->format('Y-m-d'), 'tipo' => 'assenza'])->whereNull('giustificata_il')->get()
                    ->each->update(['motivazione' => 'Sciopero del personale', 'giustificata_da' => $autore->id, 'giustificata_il' => now()]);
            }
        });
    }

    /** Le classi tornano all'orario normale; chi era stato invitato viene avvisato. */
    public function revoca(Sciopero $s): void
    {
        DB::transaction(function () use ($s) {
            $s->classi()->with('variazione')->get()->each(function ($r) {
                $this->togliVariazione($r);
                $r->save();
            });
            AssenzaDocente::where('sciopero_id', $s->id)->delete();
            $s->presenze()->delete();
            $s->risposte()->delete();
            $s->update(['stato' => 'revocato']);
        });
        if ($s->invitati_il) {
            $this->notifiche->invia($this->utenti($s), 'sciopero', $s->nome.': revocato', 'Lo sciopero è stato revocato: le attività si svolgono regolarmente.', route('scioperi.risposta', $s));
        }
    }

    /** Dopo la chiusura restano solo i numeri. */
    public function eliminaNominativi(Sciopero $s): void
    {
        DB::transaction(function () use ($s) {
            $s->risposte()->delete();
            $s->presenze()->delete();
            $s->servizi()->delete();
            AssenzaDocente::where('sciopero_id', $s->id)->delete();
            $s->update(['nominativi_eliminati_il' => now()]);
        });
    }

    /** Notizia in bozza per il sito, con i soli totali. */
    public function notizia(Sciopero $s, User $autore): Contenuto
    {
        return $s->notizia ?? tap(Contenuto::create(['tipo' => 'notizia', 'titolo' => $s->nome.': dati di adesione', 'sommario' => 'Dati pubblicati ai sensi dell\'art. 5 della legge 146/1990.', 'testo' => view('scioperi.testi.dati', ['s' => $s])->render(), 'stato' => 'bozza', 'visibilita' => 'tutti', 'autore_id' => $autore->id]),
            fn ($c) => $s->update(['notizia_id' => $c->id]));
    }

    /** Sciopero dei docenti in una data, se il modulo è attivo: le sostituzioni seguono regole diverse. */
    public static function del(Carbon $data): ?Sciopero
    {
        return modulo('scioperi') ? Sciopero::deiDocenti($data)->first() : null;
    }

    /**
     * Fogli da firmare all'ingresso: tutti i docenti con almeno un'ora quel giorno, per plesso. Chi ha dichiarato
     * di aderire o risulta assente c'è come gli altri: il foglio lo leggono tutti.
     *
     * @return Collection<string, Collection<int, object>>
     */
    public function foglio(Sciopero $s): Collection
    {
        if (ModuliFamiglie::giornoSenzaLezioni($s->data)) {
            return collect();
        }
        $docenti = Docente::where('attivo', true)->get()->filter(fn ($d) => $d->inServizio($s->data))->keyBy('id');
        $fogli = [];
        foreach ($this->lezioni($s, true) as $o) {
            $fogli[(string) $o->cattedra->classe->sede][$o->in_cattedra][] = $o->ora;
        }
        foreach (Disposizione::where('giorno', $s->data->dayOfWeekIso)->get() as $x) {
            // Le ore a disposizione non hanno un plesso: vanno dove il docente ha già lezione.
            $sede = collect($fogli)->search(fn ($d) => isset($d[$x->docente_id]));
            $fogli[$sede === false ? '' : $sede][$x->docente_id][] = $x->ora;
        }

        return collect($fogli)->sortKeys()->map(fn ($righe) => collect($righe)->filter(fn ($ore, $id) => isset($docenti[$id]))
            ->map(fn ($ore, $id) => (object) ['nome' => $docenti[$id]->nominativo, 'ore' => collect($ore)->unique()->sort()->values()])->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values())->filter->isNotEmpty();
    }

    /** Personale ATA a cui si rivolge lo sciopero, per il foglio delle firme. */
    public function foglioAta(Sciopero $s): Collection
    {
        return $s->personale === 'docenti' ? collect() : User::whereIn('ruolo', Ruolo::ATA)->where('attivo', true)->orderBy('cognome')->orderBy('nome')->get();
    }
}
