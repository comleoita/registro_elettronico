<?php

namespace App\Services\Importazione;

use App\Models\Alunno;
use App\Models\Docente;
use App\Models\Materia;
use App\Support\CodiceFiscale;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Ciò che serve a ogni importazione per proporre le corrispondenze non sicure. */
abstract class Analisi
{
    public static function chiave(?string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $s))));
    }

    /** Il nome più vicino, se la somiglianza supera la soglia. */
    protected function simile(string $k, array $nomi, int $soglia): ?int
    {
        $migliore = null;
        foreach ($nomi as $nome => $id) {
            similar_text($k, (string) $nome, $punti);
            if ($punti >= $soglia) {
                [$soglia, $migliore] = [$punti, $id];
            }
        }

        return $migliore;
    }

    /**
     * Ogni materia da abbinare: quella con lo stesso nome o tipo vale da sola, la più simile è solo una proposta.
     *
     * @param  iterable<int, string>  $nomi  nome di ogni materia, per numero nel registro di partenza
     * @return array<int, array{nome: string, uguale: ?int, proposta: ?int}>
     */
    protected function abbinaMaterie(iterable $nomi): array
    {
        $nostre = Materia::get();
        $perNome = $nostre->keyBy(fn ($m) => self::chiave($m->nome));
        $fuori = [];
        foreach ($nomi as $id => $nome) {
            $k = self::chiave($nome);
            $uguale = $perNome[$k] ?? match (true) {
                str_contains($k, 'religione') || $k === 'irc' => $nostre->firstWhere('tipo', 'irc'),
                str_contains($k, 'educazione civica') => $nostre->firstWhere('tipo', 'civica'),
                $k === 'sostegno' => $nostre->firstWhere('tipo', 'sostegno'),
                default => null,
            };
            $fuori[$id] = ['nome' => $nome, 'uguale' => $uguale?->id, 'proposta' => $uguale?->id ?? $this->simile($k, $perNome->map->id->all(), 78)];
        }

        return $fuori;
    }

    /**
     * Persone già presenti nel registro: il codice fiscale basta; senza, servono nome e data di nascita. Il resto si chiede.
     *
     * @param  iterable<int, array{cognome: ?string, nome: ?string, datanascita: ?string, codfiscale?: ?string}>  $righe
     * @param  class-string<Alunno|Docente>  $modello
     */
    protected function abbina(iterable $righe, string $modello): array
    {
        $nostri = $modello::get(['id', 'cognome', 'nome', 'codice_fiscale', 'data_nascita']);
        $perCf = $nostri->whereNotNull('codice_fiscale')->keyBy(fn ($x) => strtoupper($x->codice_fiscale));
        $perNome = $nostri->groupBy(fn ($x) => self::chiave("{$x->cognome} {$x->nome}"));
        $fuori = [];
        foreach ($righe as $id => $r) {
            $cf = strtoupper((string) ($r['codfiscale'] ?? ''));
            $cf = CodiceFiscale::valido($cf) ? $cf : '';
            $k = self::chiave("{$r['cognome']} {$r['nome']}");
            if ($cf !== '' && isset($perCf[$cf])) {
                $fuori[$id] = $this->persona($r, $perCf[$cf], collect());

                continue;
            }
            // Un codice fiscale diverso indica un'altra persona, anche se il nome è lo stesso.
            $omonimi = collect($perNome[$k] ?? [])->filter(fn ($x) => $cf === '' || ! $x->codice_fiscale);
            if ($k !== '' && $omonimi->isNotEmpty()) {
                $certi = $omonimi->filter(fn ($x) => $r['datanascita'] && $x->data_nascita?->format('Y-m-d') === $r['datanascita']);
                $fuori[$id] = $this->persona($r, $certi->count() === 1 ? $certi->first() : null, $omonimi);
            }
        }

        return $fuori;
    }

    private function persona(array $r, Alunno|Docente|null $uguale, Collection $possibili): array
    {
        return ['nome' => "{$r['cognome']} {$r['nome']}", 'nascita' => $r['datanascita'], 'uguale' => $uguale?->id, 'possibili' => $uguale ? [] : $possibili->mapWithKeys(fn ($x) => [$x->id => $x->nominativo.($x->data_nascita ? ', '.$x->data_nascita->format('d/m/Y') : '')])->all()];
    }
}
