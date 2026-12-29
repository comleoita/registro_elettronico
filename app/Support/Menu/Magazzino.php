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
        $plesso = $u->plessiConsegnati() ? ['Beni del tuo plesso' => route('magazzino.inventario.plesso')] : [];
        if (! $u->gestisceMagazzino()) {
            $voce = ['icona' => 'materiali', 'descrizione' => 'Chiedi materiale e vedi i beni affidati a te'];

            return ['Materiale e beni' => $voce + ($plesso ? ['voci' => ['Le tue richieste e i tuoi beni' => route('magazzino.index')] + $plesso] : ['url' => route('magazzino.index')])];
        }
        $inventario = $u->vedeInventario() ? ['Inventario' => route('magazzino.inventario.index')] : [];

        // Chi è solo addetto trova la voce insieme alle altre del suo lavoro.
        return [$u->gestione() ? 'Magazzino' : 'Materiale e beni' => ['icona' => 'materiali', 'descrizione' => 'Materiale, richieste, beni e affidamenti', 'voci' => [
            'Panoramica del magazzino' => route('magazzino.index'), 'Materiale di consumo' => route('magazzino.articoli.index'), 'Richieste di materiale' => route('magazzino.richieste.index'), 'Beni della scuola' => route('magazzino.beni.index'),
            'Affidamenti' => route('magazzino.affidamenti.index'), ...$inventario, 'Giornale dei movimenti' => route('magazzino.movimenti'), 'Le tue richieste e i tuoi beni' => route('magazzino.mie'), ...$plesso,
        ]]];
    }
}
