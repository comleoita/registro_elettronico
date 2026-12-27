<?php

namespace App\Services;

use App\Models\Libro;
use App\Support\ImmagineSicura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Copertine dei libri. Si cercano su Open Library con il solo ISBN e si conservano qui dopo averle ridisegnate:
 * chi apre la pagina non si collega ad altri siti.
 */
class Copertine
{
    /** Open Library accetta 100 richieste ogni cinque minuti: ci si ferma molto prima. */
    public const PER_VOLTA = 20;

    public function __construct(private ScaricaImmagine $rete) {}

    public function salva(Libro $l, string $dati, string $fonte): void
    {
        $i = ImmagineSicura::rifai($dati, 600);
        $nuova = 'libri/'.Str::random(40).'.'.$i['estensione'];
        Storage::put($nuova, $i['dati']);
        $vecchia = $l->copertina;
        $l->update(['copertina' => $nuova, 'copertina_fonte' => $fonte, 'copertina_cercata_il' => now()]);
        if ($vecchia) {
            Storage::delete($vecchia);
        }
    }

    public function togli(Libro $l): void
    {
        if ($l->copertina) {
            Storage::delete($l->copertina);
        }
        $l->update(['copertina' => null, 'copertina_fonte' => null, 'copertina_cercata_il' => now()]);
    }

    public function cerca(Libro $l): bool
    {
        if (! $l->isbn || $l->copertina) {
            return false;
        }
        try {
            $this->salva($l, $this->rete->scarica("https://covers.openlibrary.org/b/isbn/{$l->isbn}-L.jpg?default=false"), 'openlibrary');

            return true;
        } catch (RuntimeException) {
            $l->update(['copertina_cercata_il' => now()]);

            return false;
        }
    }

    /** Libri senza copertina, mai cercati o cercati da più di tre mesi. */
    public function mancanti(): Builder
    {
        return Libro::whereNull('copertina')->whereNotNull('isbn')->where(fn ($q) => $q->whereNull('copertina_cercata_il')->orWhere('copertina_cercata_il', '<', now()->subMonths(3)));
    }

    /** @return array{cercate: int, trovate: int} */
    public function cercaMancanti(int $quante = self::PER_VOLTA): array
    {
        $libri = $this->mancanti()->orderBy('id')->limit($quante)->get();

        return ['cercate' => $libri->count(), 'trovate' => $libri->filter(fn ($l) => $this->cerca($l))->count()];
    }
}
