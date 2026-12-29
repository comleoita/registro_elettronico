<?php

namespace App\Support\Menu;

use App\Models\User;

class SitoScuola implements VociModulo
{
    public static function voci(User $u): array
    {
        return match (true) {
            $u->gestisceSito() => ['Sito web' => ['icona' => 'sito', 'descrizione' => 'Notizie, pagine e immagini del sito', 'voci' => [
                'Panoramica del sito' => route('gestione-sito.index'), 'Pagine e notizie' => route('gestione-sito.contenuti'), 'Pagina iniziale' => route('gestione-sito.aree'), 'Menu del sito' => route('gestione-sito.menu'),
                'File' => route('gestione-sito.file'), 'Immagini' => route('gestione-sito.raccolta'), 'Minisiti' => route('gestione-minisiti.index'), 'Avvisi del sito' => route('gestione-sito.avvisi'), 'Accessibilità' => route('gestione-sito.accessibilita'), 'Dal registro al sito' => route('gestione-sito.registro'),
                'Importa il vecchio sito' => route('gestione-sito.trasferimento'), 'Esporta' => route('gestione-sito.esporta'),
                'Permessi del sito' => $u->dirigenza() ? route('gestione-sito.permessi') : null,
            ]]],
            $u->pagineAssegnate()->isNotEmpty() => ['Sito web' => ['icona' => 'sito', 'descrizione' => 'Le pagine del sito che curi', 'url' => route('gestione-sito.contenuti')]],
            default => [],
        };
    }
}
