{{-- Scelta del modello: compare solo se la scuola ne ha più di uno per questo documento. --}}
@props(['tipo', 'valore' => null, 'nome' => 'modello_id', 'etichetta' => 'Modello', 'col' => 'col-md-6'])
@php($modelli = \App\Models\Modello::generali($tipo)->pluck('nome', 'id'))
@if ($modelli->count() > 1)<x-scelta :nome="$nome" :etichetta="$etichetta" :opzioni="$modelli" :valore="$modelli->has($valore) ? $valore : $modelli->keys()->first()" :col="$col" {{ $attributes }} />@endif
