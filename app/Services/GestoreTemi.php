<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

/**
 * I temi vivono in resources/themes/{slug}: tema.json (nome, css, js) e, se servono, views/ che
 * sostituiscono le viste predefinite. Gli asset pubblici stanno in public/themes/{slug}.
 */
class GestoreTemi
{
    public const PREDEFINITO = 'bootstrap-italia';

    public function tutti(): array
    {
        $temi = [];
        foreach (File::directories(resource_path('themes')) as $cartella) {
            $dati = is_file("$cartella/tema.json") ? json_decode(file_get_contents("$cartella/tema.json"), true) : null;
            if ($dati) {
                $temi[basename($cartella)] = $dati + ['css' => [], 'js' => [], 'descrizione' => ''];
            }
        }

        return $temi;
    }

    public function attivo(): string
    {
        $slug = impostazione('tema', self::PREDEFINITO);

        return isset($this->tutti()[$slug]) ? $slug : self::PREDEFINITO;
    }

    public function dati(): array
    {
        return $this->tutti()[$this->attivo()];
    }

    /** URL di un file del tema; se il tema attivo non lo contiene si usa quello predefinito. */
    public function asset(string $file): string
    {
        $slug = is_file(public_path("themes/{$this->attivo()}/$file")) ? $this->attivo() : self::PREDEFINITO;

        return risorsa("themes/$slug/$file");
    }

    /** Le viste del tema hanno la precedenza su resources/views; quelle del tema attivo su quelle del predefinito. */
    public function registra(string $slug): void
    {
        if (is_dir($d = resource_path("themes/$slug/views"))) {
            $finder = app('view')->getFinder();
            $finder->prependLocation($d);
            $finder->flush();
        }
    }
}
