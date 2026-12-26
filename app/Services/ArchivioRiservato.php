<?php

namespace App\Services;

use App\Models\Allegato;
use App\Models\DocumentoAlunno;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Conserva cifrati, fuori dalla cartella pubblica, i file del fascicolo riservato degli studenti. */
class ArchivioRiservato
{
    private const CARTELLA = 'riservati';

    /** @return string percorso del file cifrato */
    public function salva(UploadedFile $file): string
    {
        return $this->scrivi($file->getContent());
    }

    private function scrivi(string $contenuto): string
    {
        // Il nome non rivela né lo studente né il tipo di documento.
        $percorso = self::CARTELLA.'/'.now()->format('Y').'/'.Str::random(40);
        if (! Storage::put($percorso, Crypt::encryptString($contenuto))) {
            throw new RuntimeException('Il file riservato non è stato salvato.');
        }

        return $percorso;
    }

    public function leggi(Allegato $a): string
    {
        $contenuto = Storage::get($a->percorso);
        if ($contenuto === null) {
            throw new RuntimeException("File {$a->id} non trovato nell'archivio.");
        }

        return $a->cifrato ? Crypt::decryptString($contenuto) : $contenuto;
    }

    /** Cifra un file caricato in chiaro. Restituisce false, senza toccare nulla, se il file manca o la copia non si rilegge. */
    public function cifra(Allegato $a): bool
    {
        if ($a->cifrato) {
            return true;
        }
        $originale = Storage::get($a->percorso);
        if ($originale === null) {
            return false;
        }
        $vecchio = $a->percorso;
        $nuovo = $this->scrivi($originale);
        try {
            $uguale = Crypt::decryptString((string) Storage::get($nuovo)) === $originale;
        } catch (DecryptException) {
            $uguale = false;
        }
        if (! $uguale) {
            Storage::delete($nuovo);

            return false;
        }
        $a->update(['percorso' => $nuovo, 'cifrato' => true]);
        Storage::delete($vecchio);

        return true;
    }

    private function allegati()
    {
        return Allegato::where('allegabile_type', (new DocumentoAlunno)->getMorphClass());
    }

    /** @return array{0:int,1:int[]} file cifrati e id di quelli non riusciti */
    public function cifraTutti(): array
    {
        $fatti = 0;
        $falliti = [];
        $this->allegati()->where('cifrato', false)->orderBy('id')->get()->each(function (Allegato $a) use (&$fatti, &$falliti) {
            $this->cifra($a) ? $fatti++ : $falliti[] = $a->id;
        });

        return [$fatti, $falliti];
    }

    public function decifraTutti(): void
    {
        $this->allegati()->where('cifrato', true)->orderBy('id')->get()->each(function (Allegato $a) {
            $chiaro = $this->leggi($a);
            $vecchio = $a->percorso;
            $nuovo = 'allegati/'.now()->format('Y').'/'.Str::random(40);
            if (Storage::put($nuovo, $chiaro)) {
                $a->update(['percorso' => $nuovo, 'cifrato' => false]);
                Storage::delete($vecchio);
            }
        });
    }
}
