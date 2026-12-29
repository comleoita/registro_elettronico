@use('App\Models\Erasmus\Progetto')
@php($nomi = ['riepilogo' => 'Riepilogo', 'partner' => 'Partner e gruppo', 'selezioni' => 'Selezioni', 'mobilita' => 'Mobilità', 'conti' => 'Conti', 'studenti' => 'Studenti', 'qualita' => 'Certificato di qualità', 'documenti' => 'Documenti'])
<x-layout :titolo="$p->titolo" :percorso="['Erasmus ed eTwinning' => route('erasmus.index')]">
    <x-slot:azioni>@if ($gestisce)<a class="btn btn-outline-primary btn-sm" href="{{ route('erasmus.progetti.edit', $p) }}">Modifica</a>@if ($scheda === 'selezioni')<a class="btn btn-primary btn-sm" href="{{ route('erasmus.progetti.avvisi.create', $p) }}">Nuovo avviso</a>@elseif ($scheda === 'mobilita')<a class="btn btn-primary btn-sm" href="{{ route('erasmus.progetti.mobilita.create', $p) }}">Nuova mobilità</a>@endif @endif</x-slot:azioni>
    <p>{{ Progetto::TIPI[$p->tipo] }}@if ($p->codice), codice {{ $p->codice }}@endif. <span class="stato stato-era-{{ $p->stato }}">{{ Progetto::STATI[$p->stato] }}</span></p>
    <nav class="schede-sito" aria-label="Progetto"><ul>@foreach ($schede as $s)<li><a href="{{ route('erasmus.progetti.show', $s === 'riepilogo' ? $p : [$p, $s]) }}" @if ($s === $scheda) aria-current="page" @endif>{{ $nomi[$s] }}</a></li>@endforeach</ul></nav>
    @include("erasmus.progetti.$scheda")
</x-layout>
