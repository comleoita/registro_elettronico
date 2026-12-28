@inject('pianta', 'App\Services\Aule\Pianta')
<x-layout titolo="Disegno della scuola" :percorso="['Aule e spazi' => route('aule.index')]">
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    <x-pannello titolo="Nuovo edificio" :aperto="$edifici->isEmpty()"><form method="post" action="{{ route('aule.disegno.edificio.crea') }}">@csrf<div class="row"><x-campo nome="nome" etichetta="Nome" maxlength="80" :valore="$edifici->isEmpty() ? 'Sede centrale' : null" col="col-md-5" required /><x-scelta nome="sede" etichetta="Plesso" :opzioni="$plessi" vuoto="Non indicato" col="col-md-4" /><x-campo nome="piani" etichetta="Quanti piani" tipo="number" min="1" max="12" valore="1" col="col-md-3" required aiuto="Compreso il piano terra." /></div><button class="btn btn-primary btn-sm">Aggiungi</button></form></x-pannello>
    @foreach ($edifici as $e)
        <x-scheda :titolo="$e->nome"><x-slot:azioni><a class="btn btn-outline-primary btn-xs" href="{{ route('aule.disegno.mappa', $e) }}">{{ $e->mappa ? 'Cambia la mappa' : 'Aggiungi la mappa catastale' }}</a>@if ($e->mappa)<x-azione :url="route('aule.disegno.mappa.togli', $e)" metodo="delete" conferma="Togliere lo sfondo? Il disegno resta." classe="btn btn-link btn-xs">Togli la mappa</x-azione>@endif</x-slot:azioni>
            @if ($e->sede && $e->sede !== $e->nome)<p class="text-secondary">Plesso {{ $e->sede }}</p>@endif
            <ul class="piani-schede">@foreach ($e->piani as $p)<li>
                @if ($p->spazi->isNotEmpty()){!! $pianta->svg($p->spazi, fn ($s) => $s->aula ? [$s->aula->nome] : null, ['titolo' => $p->nome]) !!}@else<p class="text-secondary py-4 text-center mb-2">Da disegnare</p>@endif
                <a href="{{ route('aule.disegno.piano', $p) }}"><strong>{{ $p->nome }}</strong><span class="visually-hidden"> di {{ $e->nome }}</span></a><br><small>{{ $p->spazi->whereNotNull('aula_id')->count() }} aule collegate</small></li>@endforeach</ul>
            <details><summary>Modifica edificio e piani</summary><div class="pt-3">
                <form method="post" action="{{ route('aule.disegno.edificio.aggiorna', $e) }}">@csrf @method('put')<div class="row"><x-campo nome="nome" etichetta="Nome" maxlength="80" :valore="$e->nome" required /><x-scelta nome="sede" etichetta="Plesso" :opzioni="$plessi" :valore="$e->sede" vuoto="Non indicato" /></div><button class="btn btn-outline-primary btn-xs">Salva</button></form>
                <form method="post" action="{{ route('aule.disegno.piano.crea', $e) }}" class="mt-4">@csrf<div class="row"><x-campo nome="livello" etichetta="Nuovo piano: numero" tipo="number" min="-5" max="20" :valore="($e->piani->max('livello') ?? -1) + 1" required aiuto="0 è il piano terra, -1 il seminterrato." /><x-campo nome="nome" etichetta="Nome" maxlength="60" aiuto="Vuoto: lo sceglie il registro." /></div><button class="btn btn-outline-primary btn-xs">Aggiungi il piano</button></form>
                <div class="mt-4"><x-azione :url="route('aule.disegno.edificio.elimina', $e)" metodo="delete" conferma="Eliminare l'edificio con tutti i suoi disegni? Non si può annullare. Le aule restano in elenco." classe="btn btn-link btn-xs">Elimina l'edificio</x-azione></div>
            </div></details>
        </x-scheda>
    @endforeach
</x-layout>
