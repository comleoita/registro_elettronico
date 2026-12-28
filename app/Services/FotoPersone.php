<?php

namespace App\Services;

use App\Support\ImmagineSicura;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Foto delle persone: ridisegnate, rimpicciolite, cifrate e fuori dalla cartella pubblica. */
class FotoPersone
{
    private const LATO = 480;

    public function salva(Model $persona, UploadedFile $file): void
    {
        $dati = ImmagineSicura::rifai($file->getContent(), self::LATO)['dati'];
        $percorso = 'foto/'.Str::random(40);
        if (! Storage::put($percorso, Crypt::encryptString($dati))) {
            throw new RuntimeException('La foto non è stata salvata.');
        }
        $vecchia = $persona->foto;
        $persona->update(['foto' => $percorso]);
        $this->elimina($vecchia);
    }

    public function togli(Model $persona): void
    {
        $vecchia = $persona->foto;
        $persona->update(['foto' => null]);
        $this->elimina($vecchia);
    }

    public function leggi(Model $persona): ?string
    {
        $dati = $persona->foto ? Storage::get($persona->foto) : null;

        return $dati === null ? null : Crypt::decryptString($dati);
    }

    public function elimina(?string $percorso): void
    {
        if ($percorso) {
            Storage::delete($percorso);
        }
    }
}
