<?php

namespace App\Http\Api\Risorse;

class Libreria extends Risorsa
{
    public static function studente(array $d): array
    {
        return ['studente' => self::alunno($d['alunno']), 'elenchi' => self::tutte($d['elenchi'], fn ($e) => [
            'id' => $e->id, 'classe' => $e->nome, 'anno' => $e->anno_scolastico, 'pdf' => self::url('file.libri', $e),
            // In una classe articolata: i libri comuni e quelli del proprio gruppo.
            'libri' => self::tutte($e->adozioni->filter(fn ($a) => $a->gruppo === null || $a->gruppo === $d['gruppo'])->sortBy('consigliato'), fn ($a) => [
                'disciplina' => $a->disciplina, 'gruppo' => $a->gruppo, 'titolo' => $a->libro->titolo, 'volume' => $a->libro->volume, 'autori' => $a->libro->autori, 'editore' => $a->libro->editore, 'isbn' => $a->libro->isbn,
                'prezzo' => $a->prezzo ?? $a->libro->prezzo, 'da_acquistare' => $a->da_acquistare, 'consigliato' => $a->consigliato, 'nuova_adozione' => $a->nuova,
            ]),
        ])];
    }
}
