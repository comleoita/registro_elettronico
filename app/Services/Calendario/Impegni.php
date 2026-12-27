<?php

namespace App\Services\Calendario;

use App\Models\AssenzaDocente;
use App\Models\Chiusura;
use App\Models\Docente;
use App\Models\Incontro;
use App\Models\OraLezione;
use App\Models\OrarioLezione;
use App\Models\Recuperi\Prova;
use App\Models\Riunione;
use Illuminate\Support\Carbon;

/**
 * Chi e che cosa è occupato, giorno per giorno: docenti ("d12"), altri utenti ("u7"), aule ("a3"), studenti ("s45").
 * Serve a mettere in calendario riunioni, scrutini e prove senza sovrapposizioni con lezioni e altri impegni.
 */
class Impegni
{
    /** @var array<string, array<string, list<array{int, int}>>> */
    private array $occupati = [];

    /** @var array<int, string> utente => risorsa */
    private array $persone;

    public function __construct()
    {
        $this->persone = Docente::whereNotNull('user_id')->pluck('id', 'user_id')->map(fn ($d) => "d$d")->all();
    }

    public static function minuti(string $ora): int
    {
        [$h, $m] = explode(':', $ora);

        return (int) $h * 60 + (int) $m;
    }

    public static function ora(int $minuti): string
    {
        return sprintf('%02d:%02d', intdiv($minuti, 60), $minuti % 60);
    }

    public function persona(int $utente): string
    {
        return $this->persone[$utente] ?? "u$utente";
    }

    /** @param iterable<string> $risorse */
    public function occupa(iterable $risorse, string $giorno, int $da, int $a): void
    {
        foreach ($risorse as $r) {
            $this->occupati[$r][$giorno][] = [$da, $a];
        }
    }

    public function libera(string $risorsa, string $giorno, int $da, int $a): bool
    {
        foreach ($this->occupati[$risorsa][$giorno] ?? [] as [$x, $y]) {
            if ($x < $a && $da < $y) {
                return false;
            }
        }

        return true;
    }

    /** @param iterable<string> $risorse */
    public function libere(iterable $risorse, string $giorno, int $da, int $a): bool
    {
        foreach ($risorse as $r) {
            if (! $this->libera($r, $giorno, $da, $a)) {
                return false;
            }
        }

        return true;
    }

    public function quanti(string $risorsa, string $giorno): int
    {
        return count($this->occupati[$risorsa][$giorno] ?? []);
    }

    /** Giorni di scuola aperta, senza domeniche e chiusure. @return list<string> */
    public static function giorni(Carbon $dal, Carbon $al, bool $sabato = true): array
    {
        $chiusure = Chiusura::where('dal', '<=', $al->format('Y-m-d'))->where('al', '>=', $dal->format('Y-m-d'))->get();
        $giorni = [];
        for ($g = $dal->copy(); $g->lte($al); $g->addDay()) {
            if (! $g->isSunday() && ($sabato || ! $g->isSaturday()) && ! $chiusure->contains(fn ($c) => $g->betweenIncluded($c->dal, $c->al))) {
                $giorni[] = $g->format('Y-m-d');
            }
        }

        return $giorni;
    }

    /**
     * Carica ciò che è già fissato nel periodo: lezioni dell'orario in vigore, riunioni, attività, prove e assenze.
     */
    public function carica(Carbon $dal, Carbon $al, bool $prove = true, bool $riunioni = true): self
    {
        $estremi = [$dal->format('Y-m-d'), $al->format('Y-m-d')];
        $anno = anno_corrente();
        $scuola = $anno ? array_filter(self::giorni($dal, $al), fn ($g) => $g >= $anno->inizio->format('Y-m-d') && $g <= $anno->fine->format('Y-m-d')) : [];
        if ($scuola) {
            $ore = OraLezione::get()->keyBy('numero');
            $lezioni = OrarioLezione::correnti()->with('cattedra')->get()->groupBy('giorno');
            foreach ($scuola as $g) {
                foreach ($lezioni[Carbon::parse($g)->dayOfWeekIso] ?? [] as $l) {
                    if ($o = $ore[$l->ora] ?? null) {
                        $this->occupa(array_filter(["d{$l->cattedra->docente_id}", $l->aula_id ? "a{$l->aula_id}" : null, "c{$l->cattedra->classe_id}"]), $g, self::minuti($o->inizio), self::minuti($o->fine));
                    }
                }
            }
        }
        foreach ($riunioni ? Riunione::with('partecipanti')->whereBetween('data', $estremi)->where('stato', '!=', 'annullata')->get() : [] as $r) {
            // Il dirigente è invitato a tutte: conta solo dove presiede.
            $chi = $r->partecipanti->filter(fn ($p) => $p->user_id && $p->ruolo !== 'dirigente')->map(fn ($p) => $this->persona($p->user_id));
            $this->occupa($chi->push($r->aula_id ? "a{$r->aula_id}" : null)->filter()->unique(), $r->data->format('Y-m-d'), self::minuti($r->inizio), self::minuti($r->fine));
        }
        foreach (Incontro::whereBetween('data', $estremi)->whereNotNull('aula_id')->get() as $i) {
            $this->occupa(["a{$i->aula_id}"], $i->data->format('Y-m-d'), self::minuti($i->inizio), self::minuti($i->fine));
        }
        foreach ($prove ? Prova::with(['docenti', 'studenti'])->whereBetween('data', $estremi)->get() : [] as $p) {
            $this->occupa([...$p->docenti->map(fn ($d) => "d{$d->docente_id}"), ...$p->studenti->map(fn ($s) => "s{$s->alunno_id}"), ...($p->aula_id ? ["a{$p->aula_id}"] : [])], $p->data->format('Y-m-d'), self::minuti($p->inizio), self::minuti($p->fine));
        }
        // Un'assenza, anche di poche ore, tiene fuori il docente per tutto il giorno.
        foreach (AssenzaDocente::where('dal', '<=', $estremi[1])->where('al', '>=', $estremi[0])->get() as $x) {
            foreach (self::giorni($x->dal->max($dal), $x->al->min($al)) as $g) {
                $this->occupa(["d{$x->docente_id}"], $g, 0, 1440);
            }
        }

        return $this;
    }
}
