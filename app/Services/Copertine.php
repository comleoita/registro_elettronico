<?php

namespace App\Services;

use App\Models\Libro;
use App\Support\ImmagineSicura;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Copertine dei libri. Si cercano nei servizi di config/libri.php con il solo ISBN e si conservano qui dopo averle ridisegnate:
 * chi apre la pagina non si collega ad altri siti.
 */
class Copertine
{
    /** Quante cercarne con un clic; l'operazione automatica di ogni ora ne cerca di più. */
    public const PER_VOLTA = 60;

    private const LATO_MINIMO = 40;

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
        foreach (config('libri.copertine') as $fonte => $url) {
            try {
                $dati = $this->rete->scarica(str_replace('{isbn}', $l->isbn, $url));
                // Quando la copertina manca, un servizio può rispondere con un'immagine di un solo punto.
                if (min(array_slice(@getimagesizefromstring($dati) ?: [0, 0], 0, 2)) < self::LATO_MINIMO) {
                    continue;
                }
                $this->salva($l, $dati, $fonte);

                return true;
            } catch (RuntimeException) {
                // Si passa al servizio successivo.
            }
        }
        $l->update(['copertina_cercata_il' => now()]);

        return false;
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
