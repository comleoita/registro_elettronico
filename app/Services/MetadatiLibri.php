<?php

namespace App\Services;

use App\Models\Libro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Dati di un libro che manca negli elenchi del Ministero: prima il catalogo nazionale delle biblioteche (SBN), poi Open Library.
 * Ai servizi arriva solo il testo cercato: ISBN, titolo o autore.
 */
class MetadatiLibri
{
    private const QUANTI = 12;

    /** @return Collection<int, array<string, mixed>> */
    public function cerca(string $testo): Collection
    {
        $testo = trim(preg_replace('/\s+/', ' ', $testo));
        $isbn = Libro::isbn($testo);
        // Un codice sbagliato o incompleto non è un titolo.
        if (mb_strlen($testo) < 3 || (! $isbn && preg_match('/^[\d\s-]{6,}[xX]?$/', $testo))) {
            return collect();
        }
        $chiave = 'libri-metadati-'.md5($isbn ?? mb_strtolower($testo));
        if (is_array($salvati = Cache::get($chiave))) {
            return collect($salvati);
        }
        $trovati = collect($this->sbn($testo, $isbn));
        if ($trovati->every('titolo', '')) {
            $trovati = collect($isbn ? $this->openLibraryIsbn($isbn) : $this->openLibraryTitolo($testo))->whenEmpty(fn () => $trovati);
        }
        $trovati = $trovati->unique('isbn')->take(self::QUANTI)->values();
        // Anche "nessun risultato" si ricorda, ma per poco: il servizio potrebbe essere stato fermo.
        Cache::put($chiave, $trovati->all(), $trovati->isEmpty() ? 300 : 86400);

        return $trovati;
    }

    private function leggi(string $url, array $campi): array
    {
        try {
            $r = Http::connectTimeout(4)->timeout(8)->acceptJson()->get($url, $campi);

            return $r->successful() && is_array($r->json()) ? $r->json() : [];
        } catch (Throwable) {
            return [];
        }
    }

    private function testo(mixed $v, int $n = 300): ?string
    {
        $v = is_string($v) ? trim(preg_replace('/\s+/u', ' ', strip_tags($v)) ?? '') : '';

        return $v === '' ? null : mb_substr($v, 0, $n);
    }

    private function sbn(string $testo, ?string $isbn): array
    {
        $r = $this->leggi(config('libri.sbn'), $isbn ? ['isbn' => $isbn] : ['any' => $testo, 'type' => 0, 'start' => 0, 'rows' => 40]);
        $libri = [];
        foreach (is_array($r['briefRecords'] ?? null) ? $r['briefRecords'] : [] as $l) {
            $codice = $isbn ?? (is_string($l['isbn'] ?? null) ? Libro::isbn($l['isbn']) : null);
            if (! $codice || ! is_string($l['titolo'] ?? null) || ($l['livello'] ?? 'Monografia') !== 'Monografia') {
                continue;
            }
            // "Titolo : complemento / autori ; altri contributi", "Luogo : editore, anno"
            [$opera, $autori] = array_pad(explode(' / ', $l['titolo'], 2), 2, '');
            // "Vol. 3 : Titolo dell'opera"
            $volume = null;
            if (preg_match('/^(?:vol(?:ume|\.)?\s*)?(\d{1,2}[A-Z]?)\s*:\s+(.+)$/iu', $opera, $m)) {
                [, $volume, $opera] = $m;
            }
            // Nelle opere in più volumi il catalogo a volte scrive solo il numero: senza titolo serve solo a chi ha dato l'ISBN.
            if (preg_match('/^(?:vol(?:ume|\.)?\s*)?(\d{1,2}[A-Z]?)$/iu', trim($opera), $m)) {
                if (! $isbn) {
                    continue;
                }
                [$volume, $opera] = [$m[1], ''];
            }
            [$titolo, $sottotitolo] = array_pad(explode(' : ', $opera, 2), 2, null);
            $autori = preg_replace('/^(?:di|a cura di)\s+/iu', '', trim(explode(' ; ', $autori)[0]));
            $principale = preg_replace('/\s*<[^>]*>/', '', is_string($l['autorePrincipale'] ?? null) ? $l['autorePrincipale'] : '');
            $stampa = is_string($l['pubblicazione'] ?? null) ? $l['pubblicazione'] : '';
            $editore = str_contains($stampa, ' : ') ? preg_replace('/,[^,]*\d{4}[^,]*$/', '', explode(' : ', $stampa, 2)[1]) : null;
            $libri[] = ['isbn' => $codice, 'titolo' => (string) $this->testo($titolo), 'sottotitolo' => $this->testo($sottotitolo), 'autori' => $this->testo($autori) ?? $this->testo($principale), 'volume' => $volume,
                'editore' => $this->testo(str_replace(' : ', ', ', (string) $editore), 150), 'prezzo' => null, 'versione' => null, 'uscita' => preg_match('/(\d{4})\D*$/', $stampa, $m) ? $m[1] : null, 'da' => 'sbn'];
        }

        return array_filter($libri, fn ($l) => $l['titolo'] !== '' || $l['volume'] !== null);
    }

    private function openLibraryIsbn(string $isbn): array
    {
        $d = $this->leggi('https://openlibrary.org/api/books', ['bibkeys' => "ISBN:$isbn", 'format' => 'json', 'jscmd' => 'data'])["ISBN:$isbn"] ?? null;
        if (! is_array($d) || ! $this->testo($d['title'] ?? null)) {
            return [];
        }
        $nomi = fn ($k) => collect(is_array($d[$k] ?? null) ? $d[$k] : [])->pluck('name')->filter(fn ($n) => is_string($n))->join(', ');

        return [$this->daOpenLibrary($isbn, $d['title'], $d['subtitle'] ?? null, $nomi('authors'), $nomi('publishers'), $d['publish_date'] ?? null)];
    }

    private function openLibraryTitolo(string $testo): array
    {
        $r = $this->leggi('https://openlibrary.org/search.json', ['q' => $testo, 'limit' => 10, 'fields' => 'title,subtitle,author_name,publisher,isbn,first_publish_year']);
        $libri = [];
        foreach (is_array($r['docs'] ?? null) ? $r['docs'] : [] as $d) {
            $codici = collect(is_array($d['isbn'] ?? null) ? $d['isbn'] : [])->filter(fn ($i) => is_string($i))->map(fn ($i) => Libro::isbn($i))->filter();
            // Un'opera raccoglie molte edizioni: si preferisce quella italiana, senza attribuirle un editore a caso.
            $isbn = $codici->first(fn ($i) => str_starts_with($i, '97888') || str_starts_with($i, '97912')) ?? $codici->first();
            if ($isbn && $this->testo($d['title'] ?? null)) {
                $editori = is_array($d['publisher'] ?? null) ? $d['publisher'] : [];
                $libri[] = $this->daOpenLibrary($isbn, $d['title'], $d['subtitle'] ?? null, collect($d['author_name'] ?? [])->filter(fn ($n) => is_string($n))->join(', '), count($editori) === 1 ? $editori[0] : null, null);
            }
        }

        return $libri;
    }

    private function daOpenLibrary(string $isbn, mixed $titolo, mixed $sottotitolo, ?string $autori, mixed $editore, mixed $uscita): array
    {
        return ['isbn' => $isbn, 'titolo' => $this->testo($titolo), 'sottotitolo' => $this->testo($sottotitolo), 'autori' => $this->testo($autori), 'volume' => null, 'editore' => $this->testo($editore, 150), 'prezzo' => null, 'versione' => null,
            'uscita' => is_string($uscita) && preg_match('/\d{4}/', $uscita, $m) ? $m[0] : null, 'da' => 'openlibrary'];
    }
}
