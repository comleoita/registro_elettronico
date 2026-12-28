<?php

namespace App\Services;

use App\Models\AnnoScolastico;
use App\Models\Cattedra;
use App\Models\Classe;
use App\Models\Corsi\Corso;
use App\Models\Disposizione;
use App\Models\EventoPresenza;
use App\Models\GruppoClasse;
use App\Models\Iscrizione;
use App\Models\Lezione;
use App\Models\LogAttivita;
use App\Models\Nota;
use App\Models\Passaggio;
use App\Models\Scrutinio;
use App\Models\User;
use App\Models\Voto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Illuminate\Validation\ValidationException;

/**
 * Passaggio al nuovo anno scolastico.
 *
 * Classi, cattedre e destinazioni degli studenti si preparano in bozza: l'anno in corso non cambia finché
 * il dirigente non attiva quello nuovo. Il passaggio si può annullare finché nel nuovo anno non ci sono
 * firme, presenze, note o voti.
 */
class PassaggioAnno
{
    /** Anno in preparazione: il primo dopo quello in corso, mai attivato, con le classi già create. */
    public function bozza(): ?AnnoScolastico
    {
        return ($c = anno_corrente()) ? AnnoScolastico::where('inizio', '>', $c->inizio->format('Y-m-d'))->whereNull('attivato_il')->whereHas('classi')->orderBy('inizio')->first() : null;
    }

    /** Date proposte: le stesse dell'anno in corso, un anno dopo. */
    public function proposta(): array
    {
        $c = anno_corrente();
        $avanti = fn ($d) => $d->copy()->addYear()->format('Y-m-d');
        $a = $c->inizio->year + 1;

        return ['nome' => $a.'/'.($a + 1), 'inizio' => $avanti($c->inizio), 'fine' => $avanti($c->fine), 'fine_primo' => ($p = $c->periodi->sortBy('inizio')->first()) && ! $p->finale ? $avanti($p->fine) : $avanti($c->inizio->copy()->addMonths(5)->startOfMonth()->subDay())];
    }

    public function prepara(array $dati): AnnoScolastico
    {
        return DB::transaction(function () use ($dati) {
            $vecchio = anno_corrente();
            $nuovo = AnnoScolastico::firstOrNew(['nome' => $dati['nome']]);
            if ($nuovo->exists && ($nuovo->attivato_il || $nuovo->corrente || $nuovo->classi()->exists())) {
                throw ValidationException::withMessages(['nome' => 'Questo anno scolastico contiene già delle classi.']);
            }
            $nuovo->fill(['inizio' => $dati['inizio'], 'fine' => $dati['fine'], 'corrente' => false])->save();
            $nuovo->periodi()->delete();
            $nomi = $vecchio->periodi->sortBy('inizio')->pluck('nome')->values();
            $nuovo->periodi()->create(['nome' => $nomi->count() === 2 ? $nomi[0] : 'Primo quadrimestre', 'inizio' => $dati['inizio'], 'fine' => $dati['fine_primo']]);
            $nuovo->periodi()->create(['nome' => $nomi->count() === 2 ? $nomi[1] : 'Secondo quadrimestre', 'inizio' => Carbon::parse($dati['fine_primo'])->addDay(), 'fine' => $dati['fine'], 'finale' => true]);
            $this->creaClassi($vecchio, $nuovo, (bool) ($dati['cattedre'] ?? false));
            $this->ricalcola($nuovo);
            LogAttivita::scrivi('impostazioni', null, ['nuovo_anno_preparato' => $nuovo->nome]);

            return $nuovo;
        });
    }

    public static function ultimoAnno(Classe $c): bool
    {
        return $c->terminale() || ($c->ordine === 'primaria' && $c->anno === 5);
    }

    private function creaClassi(AnnoScolastico $vecchio, AnnoScolastico $nuovo, bool $cattedre): void
    {
        $classi = $vecchio->classi()->with(['gruppi', 'materieArticolate', 'coordinatore', 'segretario', 'indirizzoStudio', 'cattedre.docente', 'cattedre.gruppo'])->get();
        foreach ($classi as $c) {
            if (! self::ultimoAnno($c)) {
                $this->copiaClasse($c, $nuovo, $c->anno + 1, $c, $cattedre ? $this->stessoPosto($classi, $c, $c->anno + 1) : null);
            }
            if ($c->anno === 1) {
                $this->copiaClasse($c, $nuovo, 1, null, $cattedre ? $c : null);
            }
        }
    }

    /** Classe dell'anno in corso con la sezione e l'anno di corso indicati, preferendo lo stesso indirizzo. */
    private function stessoPosto(Collection $classi, Classe $c, int $anno): ?Classe
    {
        $uguali = $classi->filter(fn ($x) => $x->ordine === $c->ordine && $x->anno === $anno && $x->sezione === $c->sezione && $x->sede === $c->sede);

        return $uguali->firstWhere('indirizzo_id', $c->indirizzo_id) ?? $uguali->first(fn ($x) => $x->indirizzo === $c->indirizzo);
    }

    /** I promossi mantengono indirizzo, gruppi, aula e coordinatore; le cattedre vengono dalla classe che aveva quel posto. */
    private function copiaClasse(Classe $c, AnnoScolastico $nuovo, int $anno, ?Classe $precedente, ?Classe $posto): Classe
    {
        $stabile = fn ($d) => $d && $d->attivo && ! $d->tempo_determinato ? $d->id : null;
        $indirizzo = $precedente || $c->indirizzoStudio?->valePer(1, $nuovo->inizio->year) ? $c->indirizzo_id : null;
        $nuova = Classe::create(['anno_scolastico_id' => $nuovo->id, 'anno' => $anno, 'precedente_id' => $precedente?->id, 'indirizzo_id' => $indirizzo,
            'coordinatore_id' => $precedente ? $stabile($c->coordinatore) : null, 'segretario_id' => $precedente ? $stabile($c->segretario) : null]
            + $c->only(['sezione', 'ordine', 'indirizzo', 'sede', 'ore_settimanali', 'aula_id']));
        foreach ($c->gruppi as $g) {
            $nuova->gruppi()->create($g->only(['nome', 'indirizzo_id', 'indirizzo', 'ore_settimanali']));
        }
        foreach ($c->materieArticolate as $m) {
            $nuova->materieArticolate()->create($m->only(['materia', 'insieme']));
        }
        if (! $posto) {
            return $nuova;
        }
        $gruppi = $nuova->gruppi()->pluck('id', 'nome');
        $fine = $posto->annoScolastico->fine;
        foreach ($posto->cattedre as $k) {
            // L'educazione civica nasce da sola con il coordinatore. Le ore dei supplenti e del sostegno non si ereditano: le prime restano scoperte, le seconde seguono lo studente.
            if ($k->sostegno() || ($k->civica() && ! $k->ore_settimanali) || ! $stabile($k->docente) || ($k->al && $k->al < $fine) || ($k->gruppo && ! isset($gruppi[$k->gruppo->nome]))) {
                continue;
            }
            Cattedra::create(['classe_id' => $nuova->id, 'gruppo_id' => $k->gruppo ? $gruppi[$k->gruppo->nome] : null]
                + $k->only(['docente_id', 'materia_id', 'classe_concorso_id', 'tipo', 'ore_settimanali', 'blocchi', 'ore_speciali', 'gruppo_parallelo']));
        }

        return $nuova;
    }

    /** Destinazione degli studenti secondo gli scrutini chiusi; le scelte fatte a mano restano. */
    public function ricalcola(AnnoScolastico $nuovo): void
    {
        $nuove = $nuovo->classi()->get();
        $finali = Scrutinio::with('esiti')->where('stato', 'chiuso')->whereHas('periodo', fn ($q) => $q->where('finale', true))
            ->whereIn('classe_id', Classe::where('anno_scolastico_id', anno_corrente()->id)->select('id'))->get()->keyBy('classe_id');
        $presenti = Iscrizione::with('classe')->whereNull('al')->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', anno_corrente()->id))->get();
        $scelti = Passaggio::where('anno_scolastico_id', $nuovo->id)->get()->keyBy('alunno_id');
        $righe = [];
        foreach ($presenti as $i) {
            $p = $scelti->pull($i->alunno_id);
            if ($p?->manuale && $p->da_classe_id === $i->classe_id && ! $p->incompleto()) {
                continue;
            }
            $e = ($finali[$i->classe_id] ?? null)?->esiti->firstWhere('alunno_id', $i->alunno_id);
            [$esito, $classe] = $this->destinazione($i->classe, ($finali[$i->classe_id] ?? null)?->integrativo_chiuso_il && $e?->esito_integrativo ? $e->esito_integrativo : $e?->esito, $nuove);
            $righe[] = ['anno_scolastico_id' => $nuovo->id, 'alunno_id' => $i->alunno_id, 'da_classe_id' => $i->classe_id, 'classe_id' => $classe?->id, 'esito' => $esito, 'manuale' => false];
        }
        foreach (array_chunk($righe, 200) as $blocco) {
            Passaggio::upsert($blocco, ['anno_scolastico_id', 'alunno_id'], ['da_classe_id', 'classe_id', 'esito', 'manuale']);
        }
        // Chi nel frattempo si è ritirato non passa al nuovo anno.
        Passaggio::whereIn('id', $scelti->pluck('id'))->delete();
    }

    /** @return array{0: string, 1: ?Classe} */
    private function destinazione(Classe $da, ?string $esito, Collection $nuove): array
    {
        return match ($esito) {
            'ammesso' => self::ultimoAnno($da) ? ['esce', null] : ['promosso', $this->successiva($da, $nuove)],
            // Chi studia all'estero prosegue con la classe; se la valutazione al rientro è negativa si sposta a mano.
            'estero' => ['promosso', $this->successiva($da, $nuove)],
            // L'esito dell'esame non è nel registro: chi non lo supera si sposta a mano.
            'ammesso_esame' => ['esce', null],
            'sospeso' => ['sospeso', null],
            'non_ammesso', 'non_ammesso_esame', 'non_validato' => ['ripete', $this->stessoPosto($nuove, $da, $da->anno)],
            default => ['decidere', null],
        };
    }

    public function successiva(Classe $da, Collection $nuove): ?Classe
    {
        return $nuove->firstWhere('precedente_id', $da->id);
    }

    /** Assegna a mano la destinazione di più studenti. */
    public function sposta(AnnoScolastico $nuovo, Collection $passaggi, ?Classe $classe): void
    {
        foreach ($passaggi as $p) {
            $da = $p->daClasse;
            $p->update(['classe_id' => $classe?->id, 'manuale' => true, 'esito' => match (true) {
                ! $classe => 'esce',
                $classe->ordine === $da->ordine && $classe->anno <= $da->anno => 'ripete',
                default => 'promosso',
            }]);
        }
    }

    /** @return array{blocchi: string[], avvisi: string[]} */
    public function controlli(AnnoScolastico $nuovo): array
    {
        $blocchi = $avvisi = [];
        $vecchio = anno_corrente();
        $attesa = Passaggio::where('anno_scolastico_id', $nuovo->id)->whereNull('classe_id')->where('esito', '!=', 'esce')->count();
        if (today() <= $vecchio->fine) {
            $blocchi[] = 'Le lezioni dell\'anno in corso finiscono il '.$vecchio->fine->format('d/m/Y').': si potrà attivare dal giorno dopo.';
        }
        if ($attesa) {
            $blocchi[] = $attesa === 1 ? 'Uno studente non ha ancora una destinazione.' : "$attesa studenti non hanno ancora una destinazione.";
        }
        $aperti = $vecchio->classi()->whereHas('iscrizioni')->whereDoesntHave('scrutini', fn ($q) => $q->where('stato', 'chiuso')->whereRelation('periodo', 'finale', true))->count();
        if ($aperti) {
            $avvisi[] = $aperti === 1 ? 'In una classe lo scrutinio finale non è chiuso.' : "In $aperti classi lo scrutinio finale non è chiuso.";
        }
        $mancanti = app(ArchivioRegistri::class)->mancanti($vecchio)->count();
        if ($mancanti) {
            $avvisi[] = "Nell'archivio dell'anno {$vecchio->nome} mancano $mancanti documenti: conviene crearli prima.";
        }

        return ['blocchi' => $blocchi, 'avvisi' => $avvisi];
    }

    public function attiva(AnnoScolastico $nuovo, bool $disattivaUtenze): void
    {
        // Chi si è iscritto dopo la preparazione deve avere anche lui una destinazione.
        $this->ricalcola($nuovo);
        if ($blocchi = $this->controlli($nuovo)['blocchi']) {
            throw ValidationException::withMessages(['anno' => $blocchi[0]]);
        }
        DB::transaction(function () use ($nuovo, $disattivaUtenze) {
            $vecchio = anno_corrente();
            // Se si attiva prima dell'inizio delle lezioni, le classi nuove si vedono comunque da subito.
            $dal = today()->min($nuovo->inizio);
            $al = $dal->copy()->subDay()->format('Y-m-d');
            $passaggi = Passaggio::where('anno_scolastico_id', $nuovo->id)->get()->keyBy('alunno_id');
            $aperte = Iscrizione::with('gruppo')->whereNull('al')->whereHas('classe', fn ($q) => $q->where('anno_scolastico_id', $vecchio->id))->get();
            $gruppi = GruppoClasse::whereIn('classe_id', $nuovo->classi()->select('id'))->get()->groupBy('classe_id');
            $adesso = now();
            $nuove = [];
            $usciti = [];
            foreach ($aperte as $i) {
                $p = $passaggi[$i->alunno_id] ?? null;
                if (! $p?->classe_id) {
                    $usciti[] = $i->alunno_id;

                    continue;
                }
                $g = $gruppi[$p->classe_id] ?? collect();
                $gruppo = $i->gruppo ? ($g->first(fn ($x) => $x->indirizzo_id && $x->indirizzo_id === $i->gruppo->indirizzo_id) ?? $g->firstWhere('nome', $i->gruppo->nome)) : null;
                $nuove[] = ['alunno_id' => $i->alunno_id, 'classe_id' => $p->classe_id, 'gruppo_id' => $gruppo?->id, 'dal' => $dal->format('Y-m-d'), 'created_at' => $adesso, 'updated_at' => $adesso];
            }
            foreach ($aperte->pluck('id')->chunk(500) as $ids) {
                DB::table('iscrizioni')->whereIn('id', $ids)->update(['al' => $al, 'updated_at' => $adesso]);
            }
            foreach (array_chunk($usciti, 500) as $ids) {
                DB::table('iscrizioni')->whereIn('id', $aperte->pluck('id'))->whereIn('alunno_id', $ids)->update(['motivo_uscita' => 'Fine anno scolastico']);
            }
            foreach (array_chunk($nuove, 200) as $blocco) {
                DB::table('iscrizioni')->insert($blocco);
            }
            $utenze = $disattivaUtenze ? $this->utenzeUscite($usciti) : collect();
            $sostegno = $this->sostegno($vecchio, $passaggi);
            $ripristino = ['anno' => $vecchio->id, 'iscrizioni' => $aperte->pluck('id')->all(), 'utenze' => $utenze->all(), 'cattedre' => $sostegno,
                'disposizioni' => DB::table('disposizioni')->get(['docente_id', 'giorno', 'ora'])->all()];
            User::whereIn('id', $utenze)->update(['attivo' => false]);
            // Le ore a disposizione dipendono dall'orario, che nel nuovo anno è ancora da fare.
            Disposizione::query()->delete();
            $vecchio->update(['corrente' => false]);
            $nuovo->update(['corrente' => true, 'attivato_il' => $adesso, 'ripristino' => json_encode($ripristino)]);
            LogAttivita::scrivi('impostazioni', null, ['anno_corrente' => $nuovo->nome, 'iscritti' => count($nuove), 'usciti' => count($usciti)]);
        });
        Once::flush();
    }

    /** Studenti usciti e genitori che non hanno più figli nella scuola. */
    private function utenzeUscite(array $alunni): Collection
    {
        $studenti = $genitori = collect();
        foreach (array_chunk($alunni, 500) as $ids) {
            $studenti = $studenti->merge(DB::table('alunni')->whereIn('id', $ids)->whereNotNull('user_id')->pluck('user_id'));
            $genitori = $genitori->merge(DB::table('alunno_genitore')->whereIn('alunno_id', $ids)->pluck('genitore_id'));
        }
        $restano = DB::table('alunno_genitore')->whereIn('alunno_id', DB::table('iscrizioni')->whereNull('al')->select('alunno_id'))->pluck('genitore_id');
        $genitori = DB::table('genitori')->whereIn('id', $genitori->unique()->diff($restano))->whereNotNull('user_id')->pluck('user_id');

        return User::whereIn('id', $studenti->merge($genitori))->where('attivo', true)->whereIn('ruolo', ['studente', 'genitore'])->pluck('id');
    }

    /** Il docente di sostegno di ruolo segue i propri alunni nella nuova classe. @return int[] cattedre create */
    private function sostegno(AnnoScolastico $vecchio, Collection $passaggi): array
    {
        $create = [];
        $cattedre = Cattedra::with(['docente', 'materia', 'alunniSeguiti'])->whereIn('classe_id', $vecchio->classi()->select('id'))->get()->filter(fn ($k) => $k->sostegno() && $k->docente->attivo && ! $k->docente->tempo_determinato);
        foreach ($cattedre as $k) {
            $perClasse = $k->alunniSeguiti->groupBy(fn ($a) => $passaggi[$a->id]->classe_id ?? 0)->forget(0);
            foreach ($perClasse as $classe => $alunni) {
                $ore = max(1, (int) round($k->ore_settimanali * $alunni->count() / $k->alunniSeguiti->count()));
                $nuova = Cattedra::create(['classe_id' => $classe, 'ore_settimanali' => $ore] + $k->only(['docente_id', 'materia_id', 'classe_concorso_id', 'tipo']));
                $nuova->alunniSeguiti()->attach($alunni->pluck('id'));
                $create[] = $nuova->id;
            }
        }

        return $create;
    }

    /** Il passaggio appena fatto si può annullare finché nel nuovo anno nessuno ha lavorato. */
    public function annullabile(): bool
    {
        $c = anno_corrente();
        if (! $c?->ripristino) {
            return false;
        }
        $classi = $c->classi()->select('id');
        foreach ([Lezione::class, EventoPresenza::class, Voto::class, Nota::class, Scrutinio::class] as $modello) {
            if ($modello::whereIn('classe_id', $classi)->exists()) {
                return false;
            }
        }

        return ! Corso::where('anno_scolastico_id', $c->id)->conContenuti()->exists();
    }

    public function annulla(): AnnoScolastico
    {
        if (! $this->annullabile()) {
            throw ValidationException::withMessages(['anno' => 'Nel nuovo anno ci sono già firme, presenze, note, voti o contenuti nella classe virtuale: il passaggio non si può più annullare.']);
        }
        $vecchio = DB::transaction(function () {
            $nuovo = anno_corrente();
            $r = json_decode($nuovo->ripristino, true);
            DB::table('iscrizioni')->whereIn('classe_id', $nuovo->classi()->select('id'))->delete();
            foreach (array_chunk($r['iscrizioni'], 500) as $ids) {
                DB::table('iscrizioni')->whereIn('id', $ids)->update(['al' => null, 'motivo_uscita' => null]);
            }
            Cattedra::whereIn('id', $r['cattedre'])->get()->each->delete();
            foreach (array_chunk($r['utenze'], 500) as $ids) {
                User::whereIn('id', $ids)->update(['attivo' => true]);
            }
            Disposizione::query()->delete();
            foreach (array_chunk($r['disposizioni'], 200) as $blocco) {
                DB::table('disposizioni')->insert($blocco);
            }
            $nuovo->update(['corrente' => false, 'attivato_il' => null, 'ripristino' => null]);
            $vecchio = AnnoScolastico::findOrFail($r['anno']);
            $vecchio->update(['corrente' => true]);
            LogAttivita::scrivi('impostazioni', null, ['passaggio_annullato' => $nuovo->nome, 'anno_corrente' => $vecchio->nome]);

            return $vecchio;
        });
        Once::flush();

        return $vecchio;
    }

    /** Elimina la bozza con le sue classi; l'anno in corso non cambia. */
    public function elimina(AnnoScolastico $bozza): void
    {
        abort_if($bozza->corrente || $bozza->attivato_il, 422);
        DB::transaction(function () use ($bozza) {
            LogAttivita::scrivi('impostazioni', null, ['nuovo_anno_eliminato' => $bozza->nome]);
            $bozza->delete();
        });
    }
}
