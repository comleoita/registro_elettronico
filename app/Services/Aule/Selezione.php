<?php

namespace App\Services\Aule;

use App\Models\Aula;
use App\Models\Aule\Edificio;
use App\Models\Classe;
use Illuminate\Support\Collection;

/**
 * Gruppi di classi e di aule scelti da un unico elenco: "a1" le prime, "t:Licei" un percorso, "i3" un indirizzo, "c5" una classe,
 * "e1" un edificio, "p2" un piano, "s:Nome" un plesso, "l7" un'aula.
 *
 * Anni e percorsi valgono insieme (le prime dei licei); le classi scelte una per una si aggiungono.
 */
class Selezione
{
    private const ANNI = [1 => 'prime', 'seconde', 'terze', 'quarte', 'quinte'];

    public static function classi(): Collection
    {
        return Classe::correnti()->with(['indirizzoStudio', 'gruppi.indirizzoStudio', 'aula'])->get()->keyBy('id');
    }

    /** @return array<string, string> */
    public static function opzioniClassi(Collection $classi): array
    {
        $indirizzi = $classi->flatMap(fn ($c) => self::indirizzi($c))->unique('id')->sortBy('nome');
        $r = ['*' => 'Tutte le classi'];
        foreach ($classi->pluck('anno')->unique()->sort() as $a) {
            $r["a$a"] = 'Tutte le '.(self::ANNI[$a] ?? $a.'ª');
        }
        if ($classi->pluck('ordine')->unique()->count() > 1) {
            foreach ($classi->pluck('ordine')->unique() as $o) {
                $r["o:$o"] = etichetta('ordini', $o);
            }
        }
        foreach ($indirizzi->pluck('gruppo')->filter()->unique() as $g) {
            $r["t:$g"] = "Percorso: $g";
        }
        foreach ($indirizzi as $i) {
            $r["i{$i->id}"] = "Indirizzo: {$i->nome}";
        }

        return $r + $classi->mapWithKeys(fn ($c) => ["c{$c->id}" => "Classe {$c->nome}"])->all();
    }

    /** Una classe articolata appartiene agli indirizzi di tutti i suoi gruppi. */
    private static function indirizzi(Classe $c): Collection
    {
        return ($c->gruppi->isNotEmpty() ? $c->gruppi->map->indirizzoStudio : collect([$c->indirizzoStudio]))->filter()->toBase();
    }

    public static function comprende(array $scelte, Classe $c): bool
    {
        if (in_array('*', $scelte, true) || in_array("c{$c->id}", $scelte, true)) {
            return true;
        }
        $per = ['a' => [], 'o' => [], 'i' => []];
        foreach ($scelte as $s) {
            $s[0] !== 'c' ? $per[$s[0] === 't' ? 'i' : $s[0]][] = $s : null;
        }
        $sue = self::indirizzi($c)->flatMap(fn ($i) => ["i{$i->id}", "t:{$i->gruppo}"])->all();

        return (bool) array_filter($per) && (! $per['a'] || in_array("a{$c->anno}", $per['a'], true)) && (! $per['o'] || in_array("o:{$c->ordine}", $per['o'], true)) && (! $per['i'] || array_intersect($sue, $per['i']));
    }

    /** @return list<int> */
    public static function quali(array $scelte, Collection $classi): array
    {
        return $classi->filter(fn ($c) => self::comprende($scelte, $c))->pluck('id')->values()->all();
    }

    /** @return array<string, string> */
    public static function opzioniLuoghi(): array
    {
        $r = [];
        $aule = Aula::where('attiva', true)->with('spazio')->get()->sort(fn ($a, $b) => strnatcasecmp($a->nome, $b->nome));
        foreach ($aule->pluck('sede')->filter()->unique()->sort() as $s) {
            $r["s:$s"] = "Plesso: $s";
        }
        foreach ($edifici = Edificio::with('piani')->orderBy('nome')->get() as $e) {
            if (count($edifici) > 1) {
                $r["e{$e->id}"] = "Edificio: {$e->nome}";
            }
            foreach ($e->piani as $p) {
                $r["p{$p->id}"] = $p->nome_completo;
            }
        }

        return $r + $aule->mapWithKeys(fn ($a) => ["l{$a->id}" => $a->nome])->all();
    }

    public static function contiene(array $scelte, Aula $a): bool
    {
        return (bool) array_intersect($scelte, ["l{$a->id}", "s:{$a->sede}", $a->spazio ? "p{$a->spazio->piano_id}" : '-', $a->spazio ? "e{$a->spazio->piano->edificio_id}" : '-']);
    }

    /** Nomi delle scelte ancora valide, per descrivere una regola. */
    public static function nomi(array $scelte, array $opzioni): string
    {
        $n = collect($scelte)->map(fn ($s) => $opzioni[$s] ?? null)->filter()->map(fn ($s) => preg_replace('/^(?:(?:Percorso|Indirizzo|Edificio|Plesso): |Classe )/', '', $s))->values();

        return $n->isEmpty() ? '(scelta non più presente)' : $n->take(8)->join(', ', ' e ').($n->count() > 8 ? ' e altre '.($n->count() - 8) : '');
    }
}
