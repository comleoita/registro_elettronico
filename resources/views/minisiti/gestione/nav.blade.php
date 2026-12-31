{{-- Schede di un minisito: ognuno vede solo quelle del proprio ruolo. --}}
@php
    $utente = auth()->user();
    $amministra = $m->amministra($utente);
    $web = $utente->gestisceSito();
    $schede = ['show' => 'Contenuti', 'immagini' => 'Immagini', 'file' => 'File', 'giochi' => 'Giochi'] + ($amministra && $m->giornalino() ? ['impaginatore' => 'Impaginatore'] : []) + ($amministra ? ['aspetto' => 'Aspetto', 'menu' => 'Menu', 'persone' => 'Persone'] : []) + ($m->importa($utente) ? ['importa' => 'Importa'] : []) + ($amministra ? ['esporta' => 'Esporta'] : []) + ($web ? ['indirizzo' => 'Indirizzo'] : []);
@endphp
<nav class="schede-sito" aria-label="Gestione del minisito"><ul>
    @foreach ($schede as $r => $n)<li><a href="{{ route('gestione-minisiti.'.$r, $m) }}" @if (request()->routeIs("gestione-minisiti.$r", ...(in_array($r, ['impaginatore', 'giochi', 'importa'], true) ? ["gestione-minisiti.$r.*"] : [])) || ($r === 'show' && request()->routeIs('gestione-minisiti.contenuti.*', 'gestione-minisiti.nuovo'))) aria-current="page" @endif>{{ $n }}</a></li>@endforeach
</ul></nav>
