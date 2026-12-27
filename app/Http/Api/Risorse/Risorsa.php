<?php

namespace App\Http\Api\Risorse;

use App\Models\Alunno;
use App\Models\Classe;
use App\Models\Materia;
use Illuminate\Support\Carbon;

/**
 * Le risorse scrivono i campi uno a uno: ciò che non è elencato non esce mai, anche se il modello cambia.
 * Ogni risorsa ha uno schema con lo stesso nome in routes/api.
 */
abstract class Risorsa
{
    protected static function giorno(mixed $d): ?string
    {
        return $d === null || $d === '' ? null : Carbon::parse($d)->format('Y-m-d');
    }

    protected static function momento(mixed $d): ?string
    {
        return $d === null || $d === '' ? null : Carbon::parse($d)->toIso8601String();
    }

    protected static function ora(?string $t): ?string
    {
        return $t === null || $t === '' ? null : substr($t, 0, 5);
    }

    protected static function url(string $nome, mixed $parametri = []): string
    {
        return route('api.'.$nome, $parametri);
    }

    public static function tutte(iterable $righe, callable $risorsa): array
    {
        return array_values(collect($righe)->map(fn ($r) => $risorsa($r))->all());
    }

    /** Elenco chiave => testo come elenco di voci. */
    public static function voci(iterable $elenco): array
    {
        return array_values(collect($elenco)->map(fn ($n, $k) => ['codice' => (string) $k, 'nome' => (string) $n])->all());
    }

    public static function allegati(iterable $file): array
    {
        return self::tutte($file, fn ($f) => ['id' => $f->id, 'nome' => $f->nome, 'tipo' => $f->mime, 'dimensione' => (int) $f->dimensione, 'url' => self::url('file.allegato', $f->id)]);
    }

    public static function materia(?Materia $m): ?array
    {
        return $m ? ['id' => $m->id, 'nome' => $m->nome, 'sigla' => $m->sigla] : null;
    }

    public static function classe(?Classe $c): ?array
    {
        return $c ? ['id' => $c->id, 'nome' => $c->nome] : null;
    }

    public static function alunno(?Alunno $a): ?array
    {
        return $a ? ['id' => $a->id, 'nominativo' => $a->nominativo] : null;
    }
}
