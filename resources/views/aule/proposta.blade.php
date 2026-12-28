<x-layout :titolo="$p->nome" :percorso="['Aule e spazi' => route('aule.index'), 'Disposizione delle classi' => route('aule.disposizione')]">
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    @if ($p->confermata_il)
        <div class="alert alert-success">In uso dal {{ $p->confermata_il->format('d/m/Y') }}: aule delle classi e orario sono aggiornati.</div>
        @if ($collisioni)<div class="alert alert-warning"><strong>In queste ore l'aula è usata da più classi:</strong> controlla l'orario.<ul class="mb-0">@foreach (array_slice($collisioni, 0, 12) as $c)<li>{{ $c }}</li>@endforeach</ul>@if (count($collisioni) > 12)E altre {{ count($collisioni) - 12 }}.@endif</div>@endif
        <p><a class="btn btn-primary btn-sm" href="{{ route('aule.stampe') }}">Stampa planimetrie ed elenco</a> @if ($p->prima !== null)<x-azione :url="route('aule.disposizione.ripristina', $p)" conferma="Rimettere le aule che c'erano prima della conferma? Cambia anche l'orario." classe="btn btn-outline-primary btn-sm">Torna alle aule di prima</x-azione>@endif</p>
    @else
        <p class="d-flex flex-wrap gap-2"><x-azione :url="route('aule.disposizione.conferma', $p)" conferma="Confermare la disposizione? Cambiano l'aula delle classi e le ore di orario che si svolgono lì." classe="btn btn-primary btn-sm">Conferma la disposizione</x-azione>
            <x-azione :url="route('aule.disposizione.ricalcola', $p)" conferma="Ricalcolare? Restano al loro posto solo le classi bloccate." classe="btn btn-outline-primary btn-sm">Ricalcola</x-azione></p>
        <p>Trascina una classe sull'aula, oppure tocca la classe e poi l'aula. Se l'aula è occupata, le due classi si scambiano.</p>
    @endif
    <p role="status" data-esito-mossa></p>
    <div @unless ($p->confermata_il) data-tavola="{{ route('aule.disposizione.sposta', $p) }}" data-token="{{ csrf_token() }}" @endunless>@include('aule.parti.tavola')</div>
    <script src="{{ risorsa('js/aule.js') }}" defer></script>
</x-layout>
