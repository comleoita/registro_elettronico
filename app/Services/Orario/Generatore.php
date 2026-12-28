<?php

namespace App\Services\Orario;

use App\Models\Cattedra;
use App\Models\OrarioBozza;
use App\Models\OrarioLezione;
use App\Models\OrarioVersione;
use App\Models\Plesso;
use App\Services\Disposizioni;
use Illuminate\Support\Facades\DB;

/** Calcola una bozza di orario, la riprende se incompleta e la pubblica. */
class Generatore
{
    /** @param iterable $fisse lezioni bloccate */
    public function genera(string $nome, float $secondi, ?int $autore = null, iterable $fisse = [], ?OrarioVersione $riprendi = null): OrarioVersione
    {
        $problema = new Problema($fisse);
        $prima = $riprendi?->esito ?? [];
        $stessa = ($prima['impronta'] ?? null) === $problema->impronta();
        $rotazione = $stessa ? $prima['rotazione'] : random_int(0, 5);
        $inizio = microtime(true);
        $r = (new Risolutore($problema->dati($rotazione)))->risolvi($secondi, null, $stessa ? $prima['posti'] : []);
        $spostamenti = [];
        if (! $problema->ambienti->vuoti()) {
            // Se i plessi hanno orari delle ore diversi si tengono le aule già trovate, che non si accavallano.
            $stanze = $problema->urti() ? ['stanze' => $r['stanze'], 'metri' => null] : (new Stanze($problema))->riordina($r['posti'], $r['stanze'], $problema->dati($rotazione)['aulaNo']);
            $r['stanze'] = $stanze['stanze'];
            $spostamenti = ['dada' => ['metri' => $stanze['metri'], 'ripiego' => $this->fuoriAmbiente($problema, $r)]];
        }
        $righe = $this->righe($problema, $r);
        $affiancate = $this->affianca($problema, $righe);
        $mancanti = array_map(fn ($a) => $this->descrivi($problema, $problema->attivita[$a]), $r['mancanti']);

        return DB::transaction(function () use ($riprendi, $nome, $autore, $righe, $r, $problema, $rotazione, $inizio, $mancanti, $affiancate, $spostamenti) {
            $v = $riprendi ?? new OrarioVersione(['anno_scolastico_id' => anno_corrente()->id, 'nome' => $nome, 'autore_id' => $autore]);
            $v->fill(['pubblicata_il' => null, 'esito' => [
                'mancanti' => array_merge($mancanti, $affiancate), 'buche' => $r['buche'], 'collocate' => count($righe), 'secondi' => round(microtime(true) - $inizio, 1),
                'impronta' => $problema->impronta(), 'rotazione' => $rotazione, 'posti' => $r['posti'],
            ] + $spostamenti])->save();
            $v->lezioni()->delete();
            foreach (array_chunk($righe, 200) as $parte) {
                OrarioBozza::insert(array_map(fn ($x) => $x + ['versione_id' => $v->id], $parte));
            }

            return $v;
        });
    }

    /** Ore finite nell'aula della classe perché quelle della materia erano piene. */
    private function fuoriAmbiente(Problema $p, array $r): int
    {
        $n = 0;
        foreach ($p->attivita as $a => $x) {
            foreach ($x['stanze'] as $m => $s) {
                $n += ! empty($s['ambienti']) && isset($r['stanze'][$a][$m]) && ! in_array($r['stanze'][$a][$m], $s['ambienti'], true) ? $x['durata'] : 0;
            }
        }

        return $n;
    }

    private function righe(Problema $p, array $r): array
    {
        $righe = [];
        foreach ($r['posti'] as $a => $s) {
            if ($s === null) {
                continue;
            }
            $x = $p->attivita[$a];
            $stanze = $r['stanze'][$a];
            foreach ($x['cattedre'] as $n => $k) {
                // Chi è in compresenza segue il locale della prima lezione della stessa classe.
                $aula = $stanze[$n] ?? null;
                if ($aula === null && $p->cattedre[$k]->tipo === 'compresenza') {
                    foreach ($x['cattedre'] as $m => $altra) {
                        $aula ??= $p->cattedre[$altra]->classe_id === $p->cattedre[$k]->classe_id && $p->cattedre[$altra]->gruppo_id === $p->cattedre[$k]->gruppo_id ? ($stanze[$m] ?? null) : null;
                    }
                }
                for ($i = $s; $i < $s + $x['durata']; $i++) {
                    $righe["$k-$i"] = ['cattedra_id' => $k, 'giorno' => $p->giorni[intdiv($i, count($p->ore))], 'ora' => $p->ore[$i % count($p->ore)], 'aula_id' => $aula, 'bloccata' => ($x['fissa'] ?? null) !== null];
                }
            }
        }

        return array_values($righe);
    }

    /** Sostegno e potenziamento si collocano dopo, nelle ore in cui la classe ha lezione e il docente è libero. */
    private function affianca(Problema $p, array &$righe): array
    {
        $dati = $p->dati();
        $n = count($p->ore);
        $indice = fn ($r) => array_search($r['giorno'], $p->giorni, true) * $n + array_search($r['ora'], $p->ore, true);
        $classe = $docente = [];
        foreach ($righe as $r) {
            $c = $p->cattedre[$r['cattedra_id']];
            $classe[$c->classe_id][$indice($r)][] = [$c, $r['aula_id']];
            $docente[$c->docente_id][$indice($r)] = $c->classe_id;
        }
        $urta = fn (Cattedra $c, int $s) => $dati['urti'] && collect($docente[$c->docente_id] ?? [])->contains(fn ($classe, $q) => intdiv($q, $n) === intdiv($s, $n)
            && Plesso::accavalla($p->classi[$c->classe_id]->sede, $p->ore[$s % $n], $p->classi[$classe]->sede, $p->ore[$q % $n]));
        $mancanti = [];
        foreach ($p->affiancate as $c) {
            // Il sostegno sta dove hanno lezione gli alunni seguiti: nelle classi articolate conta il loro gruppo.
            $spazi = [];
            foreach ($classe[$c->classe_id] ?? [] as $s => $lezioni) {
                foreach ($lezioni as [$lezione, $aula]) {
                    if ($c->alunniSeguiti->isEmpty() || $c->alunniSeguiti->contains(fn ($a) => $lezione->riguarda($a, $p->classi[$c->classe_id]))) {
                        $spazi[$s] = $aula;
                        break;
                    }
                }
            }
            $perGiorno = [];
            for ($i = 0; $i < $c->ore_settimanali; $i++) {
                $meglio = null;
                foreach ($spazi as $s => $aula) {
                    $g = intdiv($s, $n);
                    $oggi = count(array_filter(array_keys($docente[$c->docente_id] ?? []), fn ($q) => intdiv($q, $n) === $g));
                    if (isset($docente[$c->docente_id][$s]) || $urta($c, $s) || isset($dati['docenteNo'][$c->docente_id][$s]) || $oggi >= $dati['docenti'][$c->docente_id]['max']) {
                        continue;
                    }
                    $vicino = isset($docente[$c->docente_id][$s - 1]) || isset($docente[$c->docente_id][$s + 1]);
                    $voto = 3 * ($perGiorno[$g] ?? 0) + (isset($dati['docenteEvita'][$c->docente_id][$s]) ? 10 : 0) - ($vicino ? 2 : 0);
                    if ($meglio === null || $voto < $meglio[0]) {
                        $meglio = [$voto, $s, $aula];
                    }
                }
                if ($meglio === null) {
                    $mancanti[] = $this->descrivi($p, ['cattedre' => [$c->id], 'durata' => $c->ore_settimanali - $i]);
                    break;
                }
                [, $s, $aula] = $meglio;
                $perGiorno[intdiv($s, $n)] = ($perGiorno[intdiv($s, $n)] ?? 0) + 1;
                $docente[$c->docente_id][$s] = $c->classe_id;
                $righe[] = ['cattedra_id' => $c->id, 'giorno' => $p->giorni[intdiv($s, $n)], 'ora' => $p->ore[$s % $n], 'aula_id' => $aula, 'bloccata' => false];
            }
        }

        return $mancanti;
    }

    private function descrivi(Problema $p, array $a): string
    {
        return collect($a['cattedre'])->map(fn ($k) => $p->cattedre[$k])->map(fn ($c) => "{$c->classe->nome}, {$c->materia_gruppo} ({$c->docente->nominativo})")->join(' con ').": {$a['durata']} h";
    }

    /** L'orario pubblicato è quello usato dal registro, dalle supplenze e dalla consultazione. */
    public function pubblica(OrarioVersione $v): void
    {
        DB::transaction(function () use ($v) {
            OrarioLezione::correnti()->delete();
            foreach ($v->lezioni()->with('aulaAssegnata')->get()->chunk(200) as $parte) {
                OrarioLezione::insert($parte->map(fn ($l) => ['cattedra_id' => $l->cattedra_id, 'giorno' => $l->giorno, 'ora' => $l->ora, 'aula_id' => $l->aula_id, 'aula' => $l->aulaAssegnata ? mb_substr($l->aulaAssegnata->nome, 0, 40) : null, 'bloccata' => $l->bloccata])->values()->all());
            }
            OrarioVersione::where('anno_scolastico_id', $v->anno_scolastico_id)->update(['pubblicata_il' => null]);
            $v->update(['pubblicata_il' => now()]);
        });
        // Le ore a disposizione si adattano al nuovo orario.
        app(Disposizioni::class)->colloca();
    }

    /** Copia l'orario in uso in una bozza, per ritoccarlo senza toccare quello pubblicato. */
    public function copiaCorrente(string $nome, ?int $autore): OrarioVersione
    {
        return DB::transaction(function () use ($nome, $autore) {
            $v = OrarioVersione::create(['anno_scolastico_id' => anno_corrente()->id, 'nome' => $nome, 'autore_id' => $autore, 'esito' => ['mancanti' => [], 'collocate' => 0]]);
            $righe = OrarioLezione::correnti()->get()->map(fn ($l) => ['versione_id' => $v->id] + $l->only(['cattedra_id', 'giorno', 'ora', 'aula_id', 'bloccata']))->all();
            foreach (array_chunk($righe, 200) as $parte) {
                OrarioBozza::insert($parte);
            }
            $v->update(['esito' => ['mancanti' => [], 'collocate' => count($righe)]]);

            return $v;
        });
    }

    /**
     * Scambia due ore di una classe nella bozza, spostando insieme compresenze e gruppi.
     *
     * @return list<string> i motivi per cui lo scambio non è possibile
     */
    public function scambia(OrarioVersione $v, int $classe, array $da, array $a): array
    {
        $problema = new Problema;
        $dati = $problema->dati();
        $n = count($problema->ore);
        $spazio = fn (array $x) => array_search((int) $x[0], $problema->giorni, true) * $n + array_search((int) $x[1], $problema->ore, true);
        $tutte = $v->lezioni()->with(['cattedra.docente', 'cattedra.classe', 'aulaAssegnata'])->get();
        $della = fn (array $x) => $tutte->filter(fn ($l) => $l->cattedra->classe_id === $classe && [$l->giorno, $l->ora] == $x);
        $errori = [];
        $mosse = [[$della($da), $a], [$della($a), $da]];
        $aule = [];
        $mosseIds = $mosse[0][0]->concat($mosse[1][0])->pluck('id')->all();
        foreach ($mosse as [$righe, $verso]) {
            $s = $spazio($verso);
            $altre = $tutte->filter(fn ($l) => [$l->giorno, $l->ora] == $verso && ! in_array($l->id, $mosseIds, true));
            foreach ($righe as $l) {
                $d = $l->cattedra->docente;
                if ($l->bloccata) {
                    $errori[] = "L'ora di {$d->nominativo} è bloccata.";
                }
                $accavalla = fn ($q) => $q->giorno === (int) $verso[0] && ! in_array($q->id, $mosseIds, true) && Plesso::accavalla($l->cattedra->classe->sede, (int) $verso[1], $q->cattedra->classe->sede, $q->ora);
                if ($x = $tutte->first(fn ($q) => $q->cattedra->docente_id === $d->id && $accavalla($q))) {
                    $errori[] = "{$d->nominativo} a quell'ora è in {$x->cattedra->classe->nome}.";
                } elseif (isset($dati['docenteNo'][$d->id][$s])) {
                    $errori[] = "{$d->nominativo} a quell'ora non è disponibile.";
                }
                if ($l->aulaAssegnata && $l->cattedra->tipo !== 'compresenza') {
                    $dentro = $altre->where('aula_id', $l->aula_id)->unique(fn ($q) => $q->cattedra->classe_id.'-'.$q->cattedra->gruppo_id)->count();
                    if ($dentro >= $l->aulaAssegnata->classi_insieme || isset($dati['aulaNo'][$l->aula_id][$s])) {
                        // Con le aule per materia va bene anche un'altra aula libera della stessa materia.
                        $ambienti = $problema->ambienti->per($l->cattedra->materia_id, $problema->classi[$classe]);
                        $libera = in_array($l->aula_id, $ambienti, true) ? collect($ambienti)->first(fn ($q) => ! $altre->contains('aula_id', $q) && ! $righe->contains('aula_id', $q) && ! in_array($q, $aule[$s] ?? [], true) && ! isset($dati['aulaNo'][$q][$s])
                            && ($problema->aule[$q]->posti === null || $problema->aule[$q]->posti >= $problema->classi[$classe]->iscrizioni_count)) : null;
                        if ($libera) {
                            $aule[$s][$l->aula_id] = $libera;

                            continue;
                        }
                        $errori[] = "{$l->aulaAssegnata->nome} a quell'ora è occupata.";
                    }
                }
            }
        }
        if (! $errori) {
            DB::transaction(function () use ($mosse, $aule, $spazio) {
                // Passaggio per un giorno inesistente: evita di urtare il vincolo di unicità durante lo scambio.
                foreach ($mosse as [$righe]) {
                    OrarioBozza::whereIn('id', $righe->pluck('id'))->update(['giorno' => 0]);
                }
                foreach ($mosse as [$righe, $verso]) {
                    OrarioBozza::whereIn('id', $righe->pluck('id'))->update(['giorno' => $verso[0], 'ora' => $verso[1]]);
                    foreach ($aule[$spazio($verso)] ?? [] as $da => $nuova) {
                        OrarioBozza::whereIn('id', $righe->pluck('id'))->where('aula_id', $da)->update(['aula_id' => $nuova]);
                    }
                }
            });
        }

        return array_values(array_unique($errori));
    }
}
