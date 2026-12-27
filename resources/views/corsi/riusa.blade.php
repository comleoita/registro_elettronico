<x-corso :corso="$corso" titolo="Riusa da un altro corso">
    <p>Copia lezioni, compiti e quiz da un altro tuo corso, anche degli anni passati. Arrivano in bozza, senza scadenze e senza lavori degli studenti.</p>
    @if ($fonti->isEmpty())<p class="text-secondary">Non hai ancora corsi con contenuti da copiare.</p>
    @else<form class="row"><x-scelta nome="da" etichetta="Copia da" :opzioni="$fonti->mapWithKeys(fn ($c) => [$c->id => $c->nome.' - '.$c->sottotitolo.($c->anno_scolastico_id === $corso->anno_scolastico_id ? '' : ' ('.$c->annoScolastico->nome.')')])" :valore="$da?->id" vuoto="Scegli il corso" data-invia /></form>@endif
    @if ($da)
        <form method="post" action="{{ route('corsi.copia', $corso) }}">@csrf<div data-gruppo-caselle><p><button type="button" class="btn btn-link btn-xs p-0" data-tutti>Seleziona tutto</button></p>
            <div class="corso-scelta-domande mb-4">@foreach ($elementi as $e)<label><input type="checkbox" name="elementi[]" value="{{ $e->id }}"><span>{{ $e->titolo }}<small>{{ \App\Models\Corsi\Elemento::TIPI[$e->tipo] }}{{ $e->argomento ? ' · '.$e->argomento->titolo : '' }}</small></span></label>@endforeach</div></div>
            <button class="btn btn-primary btn-sm">Copia in {{ $corso->nome }} {{ $corso->sottotitolo }}</button></form>
    @endif
</x-corso>
