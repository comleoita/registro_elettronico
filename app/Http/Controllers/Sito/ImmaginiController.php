<?php

namespace App\Http\Controllers\Sito;

use App\Http\Controllers\Controller;
use App\Models\Sito\File;
use App\Services\ArchivioSito;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

/** Immagini del sito della scuola: raccolta a quadratini, con ricerca per nome e parole chiave. */
class ImmaginiController extends Controller
{
    public const DATI = ['etichetta' => 'nullable|string|max:200', 'descrizione' => 'nullable|string|max:250', 'parole' => 'nullable|string|max:250'];

    public function __construct(private ArchivioSito $archivio) {}

    public function index(Request $request)
    {
        $cestino = $request->boolean('cestino');
        $q = trim((string) $request->query('q'));

        return view('sito.gestione.immagini', [
            'q' => $q, 'cestino' => $cestino,
            'immagini' => File::archivio()->immagini()->when($cestino, fn ($x) => $x->onlyTrashed())->when($q !== '', fn ($x) => $x->cerca($q))->latest('id')->paginate(48)->withQueryString(),
        ]);
    }

    public function carica(Request $request)
    {
        $n = self::salva($request, $this->archivio);

        return $this->fatto($n === 1 ? 'Immagine caricata.' : "$n immagini caricate.");
    }

    public function aggiorna(Request $request, File $file)
    {
        abort_if($file->contenuto_id || $file->minisito_id || ! $file->immagine(), 404);
        $file->update($request->validate(self::DATI));

        return $this->fatto('Immagine aggiornata.');
    }

    /** Salva una o più immagini. Con più immagini lo stesso nome riceve un numero progressivo. */
    public static function salva(Request $request, ArchivioSito $archivio, array $dove = []): int
    {
        $d = $request->validate(['immagini' => 'required|array|max:30', 'immagini.*' => ArchivioSito::REGOLE_IMMAGINE] + self::DATI, ['immagini.*.dimensions' => 'Il file non è un\'immagine valida, oppure supera i 12.000 punti per lato.'], ['immagini.*' => 'immagine', 'etichetta' => 'nome', 'descrizione' => 'testo alternativo', 'parole' => 'parole chiave']);
        $molte = count($d['immagini']) > 1;
        foreach (array_values($d['immagini']) as $n => $f) {
            $nome = $d['etichetta'] ?? null;
            $archivio->salva($f, $dove + ['etichetta' => $nome ? $nome.($molte ? ' '.($n + 1) : '') : mb_substr(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME), 0, 200), 'descrizione' => $d['descrizione'] ?? null, 'parole' => $d['parole'] ?? null]);
        }

        return count($d['immagini']);
    }

    /** Pagina di risultati per la finestra che sceglie un'immagine. */
    public static function elenco(Builder|HasMany $da, Request $request): array
    {
        $q = mb_substr(trim((string) $request->query('q')), 0, 100);
        $p = $da->immagini()->when($q !== '', fn ($x) => $x->cerca($q))->latest('id')->simplePaginate(40);

        return ['immagini' => collect($p->items())->map(fn ($f) => ['id' => $f->id, 'url' => $f->indirizzo, 'miniatura' => $f->miniatura, 'nome' => $f->titolo, 'alt' => (string) $f->descrizione])->all(), 'altre' => $p->hasMorePages()];
    }
}
