{{-- Schede della gestione del sito. Chi cura solo alcune pagine vede i contenuti. --}}
@php
    $web = auth()->user()->gestisceSito();
    $schede = $web ? array_filter(['index' => 'Panoramica', 'contenuti' => 'Contenuti', 'aree' => 'Home', 'menu' => 'Menu', 'file' => 'File', 'raccolta' => 'Immagini', 'avvisi' => 'Avvisi', 'contatti' => 'Contatti', 'argomenti' => 'Argomenti', 'accessibilita' => 'Accessibilità', 'registro' => 'Dal registro', 'trasferimento' => 'Importa', 'esporta' => 'Esporta', 'permessi' => auth()->user()->dirigenza() ? 'Permessi' : null]) : ['contenuti' => 'Le tue pagine'];
@endphp
<nav class="schede-sito" aria-label="Gestione del sito"><ul>
    @foreach ($schede as $r => $n)<li><a href="{{ route('gestione-sito.'.$r) }}" @if (request()->routeIs("gestione-sito.$r", "gestione-sito.$r.*")) aria-current="page" @endif>{{ $n }}</a></li>@endforeach
    @if ($web)<li><a href="{{ route('gestione-minisiti.index') }}">Minisiti</a></li>@endif
</ul></nav>
