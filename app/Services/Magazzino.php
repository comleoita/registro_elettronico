<?php

namespace App\Services;

use App\Enums\Ruolo;
use App\Models\Avviso;
use App\Models\Incarico;
use App\Models\Magazzino\Affidamento;
use App\Models\Magazzino\Articolo;
use App\Models\Magazzino\Bene;
use App\Models\Magazzino\BeneAffidato;
use App\Models\Magazzino\Movimento;
use App\Models\Magazzino\RichiestaMateriale;
use App\Models\User;
use App\Support\Collegamento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regole del magazzino. È l'unico punto che cambia le giacenze: ogni variazione nasce insieme al movimento che la spiega
 * e il database rifiuta quelle che porterebbero sotto zero, anche se due persone scaricano nello stesso istante.
 */
class Magazzino
{
    public const EVENTO = 'magazzino';

    /** Quantità più alta accettata in un solo movimento. */
    public const MASSIMO = 100000;

    public function __construct(private Notifiche $notifiche) {}

    private function rifiuta(string $campo, string $messaggio): never
    {
        throw ValidationException::withMessages([$campo => $messaggio]);
    }

    public static function euro(mixed $v): string
    {
        return $v === null ? '' : number_format((float) $v, 2, ',', '.').' €';
    }

    // --- Movimenti

    /** @param array{fornitore?: ?string, documento?: ?string, prezzo?: mixed, motivo?: ?string, richiesta_id?: int, annulla_id?: int} $dati */
    public function muovi(Articolo $a, string $tipo, int $quantita, array $dati = [], ?User $u = null): Movimento
    {
        return DB::transaction(function () use ($a, $tipo, $quantita, $dati, $u) {
            // Una sola istruzione controlla e cambia la giacenza: chi arriva secondo trova già il nuovo valore.
            $fatto = Articolo::whereKey($a->id)->where('giacenza', '>=', -$quantita)->toBase()->update(['giacenza' => DB::raw('giacenza + ('.$quantita.')'), 'updated_at' => now()]);
            $saldo = (int) Articolo::whereKey($a->id)->value('giacenza');
            if (! $fatto) {
                $this->rifiuta('quantita', "{$a->nome}: ".($saldo === 0 ? 'è esaurito.' : 'in magazzino '.($saldo === 1 ? "c'è solo 1" : "ci sono solo $saldo")." ({$a->unita})."));
            }

            return $this->scrivi($a, $tipo, $quantita, $saldo, $dati, $u);
        });
    }

    private function scrivi(Articolo $a, string $tipo, int $quantita, int $saldo, array $dati, ?User $u): Movimento
    {
        $u ??= auth()->user();
        $m = Movimento::create($dati + ['articolo_id' => $a->id, 'tipo' => $tipo, 'quantita' => $quantita, 'saldo' => $saldo, 'autore_id' => $u?->id, 'operatore' => $u?->nominativo ?? 'Registro elettronico']);
        $a->refresh();
        $this->controllaScorta($a, $saldo - $quantita);

        return $m;
    }

    /** Dopo aver contato: la giacenza diventa quella trovata, purché nel frattempo nessuno l'abbia cambiata. */
    public function rettifica(Articolo $a, int $contati, int $vista, string $motivo): Movimento
    {
        return DB::transaction(function () use ($a, $contati, $vista, $motivo) {
            $q = Articolo::whereKey($a->id)->where('giacenza', $vista);
            if (! ($contati === $vista ? $q->exists() : $q->toBase()->update(['giacenza' => $contati, 'updated_at' => now()]))) {
                $this->rifiuta('contati', 'La giacenza è cambiata mentre contavi: controlla il giornale e ripeti il conteggio.');
            }

            return $this->scrivi($a, 'rettifica', $contati - $vista, $contati, ['motivo' => $motivo], null);
        });
    }

    /** Movimento uguale e contrario. */
    public function annulla(Movimento $m, string $motivo): Movimento
    {
        if (! $m->annullabile()) {
            $this->rifiuta('motivo', $m->annullato ? 'Il movimento è già stato annullato.' : 'Questo movimento non si può annullare da qui.');
        }
        try {
            return $this->muovi($m->articolo, 'annullo', -$m->quantita, ['annulla_id' => $m->id, 'motivo' => $motivo]);
        } catch (UniqueConstraintViolationException) {
            $this->rifiuta('motivo', 'Il movimento è già stato annullato.');
        }
    }

    // --- Avvisi

    /** Persone da avvisare: segreteria e addetti; se non ce ne sono, la dirigenza. */
    public function gestori(): Collection
    {
        $attivi = User::where('attivo', true);
        $ids = (clone $attivi)->where('ruolo', Ruolo::Segreteria)->pluck('id')
            ->merge((clone $attivi)->whereIn('id', Incarico::attivi()->where('tipo', 'magazzino')->select('user_id'))->get()->filter->gestisceMagazzino()->pluck('id'));

        return $ids->unique()->whenEmpty(fn () => (clone $attivi)->whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente])->pluck('id'))->values();
    }

    private function avvisa(iterable $utenti, string $titolo, string $testo, string $url): void
    {
        $this->notifiche->invia($utenti, self::EVENTO, $titolo, $testo, $url);
    }

    /** La cosa è fatta: gli avvisi che la segnalano si spengono per tutti, non solo per chi se n'è occupato. */
    private function spegni(string $url): void
    {
        Avviso::where('evento', self::EVENTO)->whereNull('letto_il')->where('url', Collegamento::relativo($url))->update(['letto_il' => now()]);
    }

    /** Avvisa solo quando si passa sotto la scorta minima, non a ogni scarico successivo. */
    public function controllaScorta(Articolo $a, int $prima): void
    {
        $url = route('magazzino.articoli.show', $a);
        if (! $a->sottoScorta()) {
            $this->spegni($url);
        } elseif ($prima >= $a->scorta_minima) {
            $this->avvisa($this->gestori(), "Scorta bassa: {$a->nome}", "Restano {$a->giacenza} ({$a->unita}), la scorta minima è {$a->scorta_minima}.", $url);
        }
    }

    // --- Richieste di materiale

    /** Una decisione per volta sulla stessa richiesta: dentro il blocco si rilegge lo stato vero. */
    private function sulla(RichiestaMateriale $r, array $stati, callable $fai): RichiestaMateriale
    {
        return Cache::lock("magazzino-richiesta-{$r->id}", 30)->block(10, function () use ($r, $stati, $fai) {
            $r->refresh()->load('righe.articolo');
            if (! in_array($r->stato, $stati, true)) {
                $this->rifiuta('stato', 'La richiesta è cambiata nel frattempo: ora è "'.mb_strtolower(RichiestaMateriale::STATI[$r->stato]).'".');
            }
            DB::transaction(fn () => $fai($r));

            return $r;
        });
    }

    /** @param array<int, int> $quantita articolo => quantità */
    public function chiedi(User $u, array $quantita, array $dati): RichiestaMateriale
    {
        $r = DB::transaction(function () use ($u, $quantita, $dati) {
            $r = RichiestaMateriale::create($dati + ['autore_id' => $u->id, 'richiedente' => $u->nominativo]);
            $r->righe()->createMany(collect($quantita)->map(fn ($n, $id) => ['articolo_id' => $id, 'chiesti' => $n])->values()->all());

            return $r;
        });
        $n = count($quantita);
        $this->avvisa($this->gestori(), 'Richiesta di materiale', "{$u->nominativo}: ".($n === 1 ? 'un articolo' : "$n articoli").($r->destinazione ? ", per {$r->destinazione}" : '').'.', route('magazzino.richieste.show', $r));

        return $r;
    }

    /** @param array<int, int> $quantita riga => quantità approvata; si può correggere finché non è consegnata */
    public function approva(RichiestaMateriale $r, array $quantita, ?string $risposta, User $u, bool $avvisa = true): void
    {
        $this->sulla($r, ['inviata', 'approvata'], function ($r) use ($quantita, $risposta, $u) {
            $totale = 0;
            $r->update(['stato' => 'approvata', 'decisa_da_id' => $u->id, 'decisa_il' => now(), 'risposta' => $risposta]);
            foreach ($r->righe as $riga) {
                $n = $quantita[$riga->id] ?? 0;
                if ($n > $riga->chiesti) {
                    $this->rifiuta("approvati.{$riga->id}", "{$riga->articolo->nome}: ne sono stati chiesti {$riga->chiesti}.");
                }
                $totale += $n;
                $riga->update(['approvati' => $n]);
            }
            if (! $totale) {
                $this->rifiuta('approvati', 'Approva almeno un articolo, oppure rifiuta la richiesta indicando il motivo.');
            }
        });
        $this->spegni(route('magazzino.richieste.show', $r));
        if ($avvisa) {
            $this->avvisaPronto($r);
        }
    }

    public function avvisaPronto(RichiestaMateriale $r): void
    {
        $this->avvisa([$r->autore_id], $r->inParte() ? 'Materiale approvato in parte' : 'Materiale approvato', 'Lo puoi ritirare in magazzino.', route('magazzino.richieste.show', $r));
    }

    public function respingi(RichiestaMateriale $r, string $risposta, User $u): void
    {
        $this->sulla($r, ['inviata', 'approvata'], fn ($r) => $r->update(['stato' => 'respinta', 'decisa_da_id' => $u->id, 'decisa_il' => now(), 'risposta' => $risposta]));
        $url = route('magazzino.richieste.show', $r);
        $this->spegni($url);
        $this->avvisa([$r->autore_id], 'Richiesta di materiale non approvata', $risposta, $url);
    }

    /** Scala dalla giacenza tutto ciò che è approvato, oppure niente. */
    public function consegna(RichiestaMateriale $r, User $u): void
    {
        $this->sulla($r, ['approvata'], function ($r) use ($u) {
            $r->update(['stato' => 'consegnata', 'consegnata_da_id' => $u->id, 'consegnata_il' => now()]);
            // Sempre nello stesso ordine: due consegne insieme non si bloccano a vicenda.
            foreach ($r->righe->where('approvati', '>', 0)->sortBy('articolo_id') as $riga) {
                $this->muovi($riga->articolo, 'consegna', -$riga->approvati, ['richiesta_id' => $r->id, 'motivo' => mb_substr("A {$r->richiedente}".($r->destinazione ? " per {$r->destinazione}" : ''), 0, 200)], $u);
            }
        });
        $this->spegni(route('magazzino.richieste.show', $r));
    }

    /** Materiale tornato indietro o consegna segnata per errore: la richiesta torna da consegnare. */
    public function annullaConsegna(RichiestaMateriale $r, string $motivo, User $u): void
    {
        $this->sulla($r, ['consegnata'], function ($r) use ($motivo, $u) {
            $r->update(['stato' => 'approvata', 'consegnata_da_id' => null, 'consegnata_il' => null]);
            foreach ($r->movimenti()->with('articolo')->where('tipo', 'consegna')->whereDoesntHave('annullato')->orderBy('articolo_id')->get() as $m) {
                $this->muovi($m->articolo, 'annullo', -$m->quantita, ['annulla_id' => $m->id, 'richiesta_id' => $r->id, 'motivo' => $motivo], $u);
            }
        });
    }

    public function ritira(RichiestaMateriale $r): void
    {
        $this->sulla($r, ['inviata', 'approvata'], fn ($r) => $r->update(['stato' => 'annullata']));
        $this->spegni(route('magazzino.richieste.show', $r));
    }

    // --- Beni e affidamenti

    /** Beni uguali, ognuno con il suo numero progressivo. @return Collection<int, Bene> */
    public function registraBeni(array $dati, int $quanti = 1): Collection
    {
        return Cache::lock('magazzino-beni', 30)->block(10, fn () => DB::transaction(function () use ($dati, $quanti) {
            $numero = (int) Bene::max('numero');

            return collect(range(1, $quanti))->map(fn ($i) => Bene::create($dati + ['numero' => $numero + $i]));
        }));
    }

    /** Persone a cui si può affidare un bene: chi lavora a scuola adesso. */
    public function personale(): Collection
    {
        return User::with('docente.contratti')->where('attivo', true)->whereIn('ruolo', [Ruolo::Dirigente, Ruolo::Vicedirigente, Ruolo::Segreteria, Ruolo::Ata, Ruolo::Docente])->orderBy('cognome')->orderBy('nome')->get()
            ->filter(fn ($u) => $u->ruolo !== Ruolo::Docente || $this->inServizio($u))->values();
    }

    /** Come Docente::inServizio, ma sui contratti già caricati. */
    private function inServizio(User $u): bool
    {
        $d = $u->docente;

        return $d && $d->attivo && (! $d->tempo_determinato || $d->contratti->contains(fn ($c) => (! $c->dal || $c->dal <= today()) && (! $c->al || $c->al >= today())));
    }

    /** @param Collection<int, Bene> $beni */
    public function affida(Collection $beni, User $a, array $dati, User $u): Affidamento
    {
        $x = Cache::lock('magazzino-beni', 30)->block(10, function () use ($beni, $a, $dati, $u) {
            $beni = Bene::with('aperto.affidamento')->whereIn('id', $beni->pluck('id'))->orderBy('numero')->get();
            foreach ($beni as $b) {
                if ($b->registro_id && ! $u->tieneInventario()) {
                    $this->rifiuta('beni', "{$b->nome}: è un bene inventariato, lo affida il DSGA (art. 35, D.I. 129/2018).");
                }
                if ($b->aperto || $b->dismesso_il) {
                    $this->rifiuta('beni', "{$b->codice} {$b->nome}: ".($b->aperto ? "è già affidato a {$b->aperto->affidamento->persona}." : 'è stato dismesso.'));
                }
            }

            return DB::transaction(function () use ($beni, $a, $dati, $u) {
                $x = Affidamento::create($dati + ['user_id' => $a->id, 'persona' => $a->nominativo, 'autore_id' => $u->id, 'operatore' => $u->nominativo, 'dsga' => Inventario::dsga()]);
                foreach ($beni as $b) {
                    $x->righe()->create(['bene_id' => $b->id, 'aperto_id' => $b->id, 'descrizione' => mb_substr("{$b->codice} {$b->nome}".($b->registro_id ? ", inventario {$b->numero_inventario} ({$b->registro->nome})" : '').($b->seriale ? ", matricola {$b->seriale}" : ''), 0, 300), 'stato_consegna' => $b->stato]);
                    if ($x->aula_id) {
                        $b->update(['aula_id' => $x->aula_id, 'posto' => null]);
                    }
                }

                return $x;
            });
        });
        $n = $beni->count();
        $this->avvisa([$a->id], $n === 1 ? 'Ti è stato affidato un bene della scuola' : "Ti sono stati affidati $n beni della scuola", 'Apri per vedere l\'elenco e il verbale di consegna.', route('magazzino.affidamenti.show', $x));

        return $x;
    }

    /** @param list<int> $righe @param array{restituito_il: string, stato: string, note?: ?string, aula_id?: ?int, posto?: ?string} $dati */
    public function restituisci(Affidamento $x, array $righe, array $dati, User $u): int
    {
        $n = Cache::lock('magazzino-beni', 30)->block(10, fn () => DB::transaction(function () use ($x, $righe, $dati, $u) {
            $fuori = BeneAffidato::with('bene')->where('affidamento_id', $x->id)->whereNotNull('aperto_id')->whereIn('id', $righe)->get();
            $numero = (int) BeneAffidato::where('affidamento_id', $x->id)->max('riconsegna') + 1;
            foreach ($fuori as $r) {
                if ($r->bene->registro_id && ! $u->tieneInventario()) {
                    $this->rifiuta('righe', "{$r->bene->nome}: è un bene inventariato, si riconsegna al DSGA (art. 35, D.I. 129/2018).");
                }
                $r->update(['aperto_id' => null, 'restituito_il' => $dati['restituito_il'], 'stato_restituzione' => $dati['stato'], 'note_restituzione' => $dati['note'] ?? null, 'ripreso_da' => $u->nominativo, 'riconsegna' => $numero, 'riconsegna_dsga' => Inventario::dsga()]);
                $r->bene->update(['stato' => $dati['stato'], 'aula_id' => $dati['aula_id'] ?? null, 'posto' => $dati['posto'] ?? null]);
            }

            return $fuori->count();
        }));
        if (! $n) {
            $this->rifiuta('righe', 'Scegli almeno un bene ancora da restituire.');
        }
        if (! $x->righe()->whereNotNull('aperto_id')->exists()) {
            $this->spegni(route('magazzino.affidamenti.show', $x));
        }

        return $n;
    }

    /** Toglie un bene dall'uso, o ve lo rimette. */
    public function dismetti(Bene $b, ?string $motivo): void
    {
        if ($b->registro_id) {
            $this->rifiuta('motivo', 'Il bene è inventariato: per toglierlo serve il provvedimento di discarico del dirigente.');
        }
        Cache::lock('magazzino-beni', 30)->block(10, function () use ($b, $motivo) {
            if ($motivo !== null && BeneAffidato::where('aperto_id', $b->id)->exists()) {
                $this->rifiuta('motivo', 'Il bene è affidato: prima registra la restituzione.');
            }
            $b->update(['dismesso_il' => $motivo === null ? null : today(), 'dismesso_motivo' => $motivo]);
        });
    }
}
