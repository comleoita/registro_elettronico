<x-layout :titolo="'Mappa catastale: '.$edificio->nome" :percorso="['Disegno della scuola' => route('aule.disegno')]">
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    <p>La mappa del catasto fa da sfondo per tracciare il perimetro. È facoltativa: si può disegnare anche solo con le misure.</p>
    <x-scheda titolo="Dove si trova la scuola"><form>
        @if ($errore)<div class="alert alert-danger" role="alert">{{ $errore }}</div>@endif
        <div class="row"><x-campo nome="dove" etichetta="Latitudine e longitudine" :valore="$dove" col="col-md-8" required placeholder="41,9028 12,4964" aiuto="Bastano quelle approssimative del paese: poi ti sposti sulla mappa. Le mostrano la bussola di molti telefoni e le mappe che usi di solito. Il registro non manda l'indirizzo a nessuno." /></div><button class="btn btn-primary btn-sm">Vai</button></form></x-scheda>
    @if ($zona)
        <section class="scheda" data-catasto="{{ route('aule.disegno.catasto') }}" data-zona="{{ json_encode($zona) }}" data-lati="{{ json_encode(\App\Services\Aule\Catasto::LATI) }}">
            <p>Porta la scuola al centro, abbastanza grande da vedere bene i muri. Trascina la mappa o usa i pulsanti.</p>
            <div class="cad-barra" role="group" aria-label="Sposta la mappa">
                @foreach (['0,1' => 'Nord', '0,-1' => 'Sud', '-1,0' => 'Ovest', '1,0' => 'Est'] as $v => $n)<button type="button" class="btn btn-outline-primary btn-xs" data-verso="{{ $v }}">{{ $n }}</button>@endforeach
                <button type="button" class="btn btn-outline-primary btn-xs" data-zoom="-1">Avvicina</button><button type="button" class="btn btn-outline-primary btn-xs" data-zoom="1">Allontana</button><span>Lato: <strong data-scala aria-live="polite"></strong></span>
            </div>
            <div class="alert alert-warning" data-errore role="alert" hidden></div>
            <div class="catasto-foto"><img alt="Mappa catastale della zona" draggable="false" src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=="><p class="cad-fonte">{{ \App\Services\Aule\Catasto::FONTE }}</p></div>
            <form method="post" action="{{ route('aule.disegno.mappa.salva', $edificio) }}" class="mt-3" data-attesa="Scarico la mappa">@csrf @foreach (['fuso', 'est', 'nord', 'lato'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $zona[$k] }}">@endforeach
                <button class="btn btn-primary btn-sm" data-usa disabled>Usa questa mappa</button> <span data-vicino hidden>Avvicinati fino a 800 m o meno per vedere gli edifici.</span></form>
        </section>
        <script src="{{ risorsa('js/aule.js') }}" defer></script>
    @endif
</x-layout>
