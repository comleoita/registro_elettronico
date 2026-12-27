<x-layout titolo="Menu del sito" :percorso="['Sito web' => route('gestione-sito.index')]">
    <x-slot:azioni>@if ($voci->whereNull('chiave')->count() < 3)<button class="btn btn-primary btn-sm" type="button" data-modale="#nuova-voce" data-dati="{{ json_encode(['titolo' => 'Nuova voce principale', 'campi' => ['genitore_id' => '']]) }}">Aggiungi voce principale</button>@endif</x-slot:azioni>
    @include('sito.gestione.nav')
    <p>Scuola, Servizi, Novità e Didattica sono fisse per tutti i siti scolastici. Puoi nascondere le loro voci, cambiarne l'ordine e aggiungerne altre.</p>
    <ol class="ordinabile" data-ordina="{{ route('gestione-sito.ordine', 'menu') }}">
        @foreach ($voci as $v)
            <li data-id="{{ $v->id }}" @class(['nascosto' => ! $v->visibile])>
                <div class="riga-ordinabile">@if (! $v->chiave)<span class="maniglia" aria-hidden="true">⠿</span>@endif<strong class="flex-grow-1">{{ $v->nome }}</strong>
                    <div class="d-flex flex-wrap gap-1"><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#nuova-voce" data-dati="{{ json_encode(['titolo' => 'Aggiungi a '.$v->nome, 'campi' => ['genitore_id' => $v->id]]) }}">Aggiungi voce</button>@if (! $v->chiave) @include('sito.gestione.voce-azioni')@endif</div></div>
                <ol class="ordinabile interno" data-ordina="{{ route('gestione-sito.ordine', 'menu') }}">
                    @foreach ($v->voci as $x)<li data-id="{{ $x->id }}" @class(['nascosto' => ! $x->visibile])><div class="riga-ordinabile"><span class="maniglia" aria-hidden="true">⠿</span><span class="flex-grow-1">{{ $x->nome }}@if (! $x->visibile) <span class="badge bg-secondary">Nascosta</span>@endif @if ($x->contenuto && ! $x->contenuto->inLinea()) <a class="small" href="{{ route('gestione-sito.contenuti.modifica', $x->contenuto) }}">Pagina ancora da pubblicare</a>@endif</span><div class="d-flex flex-wrap gap-1"><button type="button" class="btn btn-outline-primary btn-xs" data-sposta="-1" aria-label="Sposta su {{ $x->nome }}">Su</button><button type="button" class="btn btn-outline-primary btn-xs" data-sposta="1" aria-label="Sposta giù {{ $x->nome }}">Giù</button>@include('sito.gestione.voce-azioni', ['v' => $x])</div></div></li>@endforeach
                </ol>
            </li>
        @endforeach
    </ol>
    @foreach (['nuova-voce' => 'post', 'modifica-voce' => 'put'] as $id => $metodo)
        <x-modale :id="$id" titolo="Voce di menu" :azione="route('gestione-sito.menu.crea')" :metodo="$metodo">
            <input type="hidden" name="genitore_id" value="{{ old('genitore_id') }}">
            <x-campo nome="nome" etichetta="Nome" col="col-12" maxlength="60" required />
            <x-scelta nome="contenuto_id" etichetta="Apre un contenuto del sito" :opzioni="$contenuti" vuoto="Nessuno" col="col-12" />
            <x-campo nome="url" etichetta="Oppure un indirizzo" col="col-12" placeholder="https://" aiuto="Per l'elenco dei minisiti scrivi /minisiti" />
        </x-modale>
    @endforeach
    <script src="{{ risorsa('js/sito-gestione.js') }}" defer></script>
</x-layout>
