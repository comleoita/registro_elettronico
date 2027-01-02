<?php

namespace FirmaTessera\Supporto;

use RuntimeException;

/**
 * Controlla che a un PDF siano state aggiunte solo firme.
 *
 * Un PDF si può allungare in fondo senza toccare i byte precedenti, e ciò che si aggiunge può sostituire il testo
 * che si legge: la firma resterebbe valida. Qui si confronta ogni oggetto con l'originale e si rifiuta tutto il resto.
 */
class PdfAggiunte
{
    private const VIETATI = ['JS', 'JavaScript', 'Launch', 'EmbeddedFile', 'EmbeddedFiles', 'OpenAction', 'AA', 'URI', 'SubmitForm', 'ImportData', 'GoToR', 'GoToE', 'RichMedia', 'Movie', 'Sound', 'Rendition', 'XFA', 'Encrypt', 'Perms'];

    /** Area massima di una firma visibile, in punti quadrati: circa un ottavo di foglio A4. */
    private const AREA = 62000;

    public static function controlla(string $originale, string $nuovo): void
    {
        if (! str_starts_with($nuovo, $originale)) {
            throw new RuntimeException('Il PDF non contiene l\'originale intatto.');
        }
        $coda = substr($nuovo, strlen($originale));
        if (str_contains($coda, '/XRefStm')) {
            throw new RuntimeException('Indice doppio.');
        }
        $a = new LettorePdf($originale);
        $b = new LettorePdf($nuovo);
        $vecchi = $a->libero();
        $tutti = $b->libero();
        if ($tutti - $vecchi > 1000 || $vecchi > 500000) {
            throw new RuntimeException('Troppi oggetti.');
        }
        preg_match_all('/(?<!\d)(\d+)\s+\d+\s+obj/', $coda, $m);
        $scritti = array_flip(array_map(intval(...), $m[1]));
        $radice = LettorePdf::riferimento($a->coda['Root'] ?? '');
        if ($radice === null || LettorePdf::riferimento($b->coda['Root'] ?? '') !== $radice) {
            throw new RuntimeException('Il catalogo del PDF è cambiato.');
        }
        $info = LettorePdf::riferimento($a->coda['Info'] ?? '');
        $modulo = LettorePdf::riferimento(LettorePdf::dizionario($a->oggetto($radice))['AcroForm'] ?? '');
        self::note($a, $b, $vecchi);
        for ($n = 1; $n < $tutti; $n++) {
            $prima = $n < $vecchi ? self::oggetto($a, $n) : null;
            $dopo = self::oggetto($b, $n);
            if ($dopo === null) {
                // Un oggetto scritto nel file ma che qui non si legge potrebbe leggerlo un altro programma.
                if ($prima !== null || isset($scritti[$n])) {
                    throw new RuntimeException('Oggetto non leggibile.');
                }

                continue;
            }
            $scritto = isset($scritti[$n]);
            if ($prima === $dopo && ! ($scritto && $n < $vecchi)) {
                continue;
            }
            self::pulito($dopo);
            if ($prima !== null && $n !== $info) {
                self::cambiato($prima, $dopo, match ($n) {
                    $radice => ['AcroForm', 'DSS', 'Extensions', 'Version', 'Metadata'], $modulo => ['Fields', 'SigFlags', 'DR', 'DA'], default => null
                });
            }
        }
    }

    private static function oggetto(LettorePdf $f, int $n): ?string
    {
        try {
            return $f->oggetto($n);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'Oggetto del PDF mancante.') {
                return null;
            }
            throw $e;
        }
    }

    /** Nessuna azione, script o allegato, anche con i nomi scritti in codice (/J#53). */
    private static function pulito(string $testo): void
    {
        preg_match_all('/\/([^\x00\t\n\f\r \/<>\[\]()%]+)/', $testo, $m);
        $nomi = array_map(fn ($n) => preg_replace_callback('/#([0-9a-f]{2})/i', fn ($x) => chr(hexdec($x[1])), $n), $m[1]);
        if (array_intersect($nomi, self::VIETATI)) {
            throw new RuntimeException('Contenuto attivo.');
        }
    }

    /**
     * Di ciò che c'era può cambiare solo il collegamento alle firme: nel catalogo, nel modulo e nelle pagine.
     *
     * @param  ?list<string>  $ammessi  voci che possono cambiare; null per gli oggetti comuni
     */
    private static function cambiato(string $prima, string $dopo, ?array $ammessi): void
    {
        // Elenco di note o di campi scritto a parte: si può solo allungare. Le note aggiunte si controllano pagina per pagina.
        if (str_starts_with($prima, '[') && str_starts_with($dopo, '[')) {
            $gia = LettorePdf::elenco($prima);
            if (array_slice(LettorePdf::elenco($dopo), 0, count($gia)) !== $gia) {
                throw new RuntimeException('Un elenco del documento è cambiato.');
            }

            return;
        }
        $p = LettorePdf::dizionario($prima);
        $d = LettorePdf::dizionario($dopo);
        $ammessi ??= ($p['Type'] ?? '') === '/Page' ? ['Annots'] : throw new RuntimeException('Un oggetto del documento è cambiato.');
        foreach (array_keys($p + $d) as $k) {
            if (! in_array((string) $k, $ammessi, true) && self::uguale($p[$k] ?? null) !== self::uguale($d[$k] ?? null)) {
                throw new RuntimeException('Il documento è cambiato.');
            }
        }
    }

    /** Su ogni pagina le note di prima restano al loro posto e quelle nuove sono solo firme. */
    private static function note(LettorePdf $a, LettorePdf $b, int $vecchi): void
    {
        for ($n = 1; $n < $vecchi; $n++) {
            $testo = self::oggetto($a, $n) ?? '';
            if (! str_starts_with($testo, '<<') || (LettorePdf::dizionario($testo)['Type'] ?? '') !== '/Page') {
                continue;
            }
            $gia = self::annotazioni($a, $n);
            $ora = self::annotazioni($b, $n);
            if (array_slice($ora, 0, count($gia)) !== $gia) {
                throw new RuntimeException('Le note del documento sono cambiate.');
            }
            foreach (array_slice($ora, count($gia)) as $nota) {
                $x = LettorePdf::dizionario($b->risolvi($nota));
                $tipo = $x['FT'] ?? (isset($x['Parent']) ? LettorePdf::dizionario($b->risolvi($x['Parent']))['FT'] ?? '' : '');
                $r = isset($x['Rect']) ? array_map(floatval(...), LettorePdf::elenco($b->risolvi($x['Rect']))) : [];
                if (($x['Subtype'] ?? '') !== '/Widget' || $tipo !== '/Sig' || count($r) !== 4 || abs(($r[2] - $r[0]) * ($r[3] - $r[1])) > self::AREA) {
                    throw new RuntimeException('Sul documento è stato aggiunto qualcosa oltre alla firma.');
                }
            }
        }
    }

    /** @return list<string> */
    private static function annotazioni(LettorePdf $f, int $pagina): array
    {
        $note = LettorePdf::dizionario($f->oggetto($pagina))['Annots'] ?? null;

        return $note === null ? [] : LettorePdf::elenco($f->risolvi($note));
    }

    private static function uguale(?string $v): ?string
    {
        return $v === null ? null : trim(preg_replace('/\s+/', ' ', $v));
    }
}
