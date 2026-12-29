<?php

namespace App\Support\Menu;

use App\Models\User;

class Magazzino implements VociModulo
{
    public static function voci(User $u): array
    {
        if (! $u->usaMagazzino()) {
            return [];
        }
        if (! $u->gestisceMagazzino()) {
            return ['Materiale e beni' => ['icona' => 'materiali', 'descrizione' => 'Chiedi materiale e vedi i beni affidati a te', 'url' => route('magazzino.index')]];
        }

        // Chi è solo addetto trova la voce insieme alle altre del suo lavoro.
        return [$u->gestione() ? 'Magazzino' : 'Materiale e beni' => ['icona' => 'materiali', 'descrizione' => 'Materiale, richieste, beni e affidamenti', 'voci' => [
            'Panoramica del magazzino' => route('magazzino.index'), 'Materiale di consumo' => route('magazzino.articoli.index'), 'Richieste di materiale' => route('magazzino.richieste.index'), 'Beni della scuola' => route('magazzino.beni.index'),
            'Affidamenti' => route('magazzino.affidamenti.index'), 'Giornale dei movimenti' => route('magazzino.movimenti'), 'Le tue richieste e i tuoi beni' => route('magazzino.mie'),
        ]]];
    }
}
