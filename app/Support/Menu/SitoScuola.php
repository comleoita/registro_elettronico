<?php

namespace App\Support\Menu;

use App\Models\Sito\Contatto;
use App\Models\User;

class SitoScuola implements VociModulo
{
    public static function voci(User $u): array
    {
        // I messaggi dei moduli di contatto li legge chi li riceve, anche se non cura il sito.
        $messaggi = Contatto::riceve($u) ? route('messaggi-sito.index') : null;

        return match (true) {
            $u->gestisceSito() => ['Sito web' => ['icona' => 'sito', 'descrizione' => 'Notizie, pagine e immagini del sito', 'voci' => [
                'Panoramica del sito' => route('gestione-sito.index'), 'Pagine e notizie' => route('gestione-sito.contenuti'), 'Pagina iniziale' => route('gestione-sito.aree'), 'Menu del sito' => route('gestione-sito.menu'),
                'File' => route('gestione-sito.file'), 'Immagini' => route('gestione-sito.raccolta'), 'Minisiti' => route('gestione-minisiti.index'), 'Avvisi del sito' => route('gestione-sito.avvisi'), 'Moduli di contatto' => route('gestione-sito.contatti'), 'Messaggi dal sito' => $messaggi, 'Accessibilità' => route('gestione-sito.accessibilita'), 'Dal registro al sito' => route('gestione-sito.registro'),
                'Importa il vecchio sito' => route('gestione-sito.trasferimento'), 'Esporta' => route('gestione-sito.esporta'),
                'Permessi del sito' => $u->dirigenza() ? route('gestione-sito.permessi') : null,
            ]]],
            $u->pagineAssegnate()->isNotEmpty() => ['Sito web' => ['icona' => 'sito', 'descrizione' => 'Le pagine del sito che curi', 'url' => route('gestione-sito.contenuti')]] + ($messaggi ? self::messaggi($messaggi) : []),
            $messaggi !== null => self::messaggi($messaggi),
            default => [],
        };
    }

    private static function messaggi(string $url): array
    {
        return ['Messaggi dal sito' => ['icona' => 'sito', 'descrizione' => 'Che cosa scrivono i visitatori', 'url' => $url]];
    }
}
