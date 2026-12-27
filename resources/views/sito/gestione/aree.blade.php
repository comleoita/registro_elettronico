@php($aiuti = config('sito.aree'))
<x-layout :titolo="$pagina ? 'Riquadri di '.$pagina->titolo : 'Home del sito'" :percorso="['Sito web' => route('gestione-sito.index')] + ($pagina ? [$pagina->titolo => route('gestione-sito.contenuti.modifica', $pagina)] : [])">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ $pagina ? $pagina->url : route('sito.home', ['anteprima' => 1]) }}">{{ $pagina ? 'Vedi la pagina' : 'Anteprima' }}</a>
        <button class="btn btn-primary btn-sm" type="button" data-modale="#nuova-area">Aggiungi riquadro</button>
    </x-slot:azioni>
    @include('sito.gestione.nav')
    <p>Trascina i riquadri per cambiarne l'ordine, oppure usa Su e Giù. Quelli nascosti compaiono solo nell'anteprima.</p>
    <ol class="ordinabile" data-ordina="{{ route('gestione-sito.ordine', 'aree') }}">
        @forelse ($aree as $a)
            <li data-id="{{ $a->id }}" @class(['nascosto' => ! $a->visibile])>
                <div class="riga-ordinabile">
                    <span class="maniglia" aria-hidden="true">⠿</span>
                    <div class="flex-grow-1"><strong>{{ $a->titolo ?: $a->nome() }}</strong>@if (! $a->visibile) <span class="badge bg-secondary">Nascosto</span>@endif<br><span class="small text-secondary">{{ $a->nome() }}: {{ $aiuti[$a->tipo][1] }}</span></div>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-outline-primary btn-xs" data-sposta="-1" aria-label="Sposta su {{ $a->titolo ?: $a->nome() }}">Su</button><button type="button" class="btn btn-outline-primary btn-xs" data-sposta="1" aria-label="Sposta giù {{ $a->titolo ?: $a->nome() }}">Giù</button>
                        <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#area-{{ $a->id }}">Modifica</button>
                        <x-azione :url="route('gestione-sito.aree.aggiorna', $a)" metodo="put" :dati="['visibile_solo' => 1]">{{ $a->visibile ? 'Nascondi' : 'Mostra' }}</x-azione>
                        <x-azione :url="route('gestione-sito.aree.elimina', $a)" metodo="delete" conferma="Eliminare il riquadro?" classe="btn btn-outline-danger btn-xs">Elimina</x-azione>
                    </div>
                </div>
                @if ($a->conElementi())
                    <ol class="ordinabile interno" data-ordina="{{ route('gestione-sito.ordine', 'elementi') }}">
                        @foreach ($a->elementi as $e)
                            <li data-id="{{ $e->id }}"><div class="riga-ordinabile"><span class="maniglia" aria-hidden="true">⠿</span>@if ($e->file)<img src="{{ $e->file->indirizzo }}" alt="" loading="lazy">@endif<span class="flex-grow-1">{{ $e->nome }}</span>
                                <div class="d-flex flex-wrap gap-1"><button type="button" class="btn btn-outline-primary btn-xs" data-sposta="-1" aria-label="Sposta su {{ $e->nome }}">Su</button><button type="button" class="btn btn-outline-primary btn-xs" data-sposta="1" aria-label="Sposta giù {{ $e->nome }}">Giù</button>
                                <button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modifica-elemento" data-dati="{{ json_encode(['azione' => route('gestione-sito.elementi.aggiorna', $e), 'titolo' => 'Modifica '.$e->nome, 'campi' => $e->only(['titolo', 'testo', 'url', 'contenuto_id', 'file_id'])]) }}">Modifica</button>
                                <x-azione :url="route('gestione-sito.elementi.elimina', $e)" metodo="delete" classe="btn btn-outline-danger btn-xs">Togli</x-azione></div></div></li>
                        @endforeach
                    </ol>
                    <button type="button" class="btn btn-link btn-xs" data-modale="#nuovo-elemento" data-dati="{{ json_encode(['azione' => route('gestione-sito.elementi.crea', $a), 'titolo' => 'Aggiungi a '.($a->titolo ?: $a->nome())]) }}">+ Aggiungi elemento</button>
                @endif
            </li>
        @empty<li class="list-unstyled">Nessun riquadro{{ $pagina ? ': la pagina mostra solo il suo testo' : '' }}.</li>
        @endforelse
    </ol>
    <x-modale id="nuova-area" titolo="Aggiungi un riquadro" :azione="route('gestione-sito.aree.crea')" salva="Aggiungi">
        @if ($pagina)<input type="hidden" name="pagina" value="{{ $pagina->id }}">@endif
        <div class="col-12">@foreach ($aiuti as $k => [$n, $d])<div class="form-check"><input type="radio" name="tipo" id="t-{{ $k }}" value="{{ $k }}" required><label for="t-{{ $k }}">{{ $n }}<br><span class="small text-secondary">{{ $d }}</span></label></div>@endforeach</div>
    </x-modale>
    @foreach ($aree as $a)
        <x-modale :id="'area-'.$a->id" :titolo="'Modifica '.($a->titolo ?: $a->nome())" :azione="route('gestione-sito.aree.aggiorna', $a)" metodo="put" :larga="$a->tipo === 'testo'">
            <x-campo nome="titolo" etichetta="Titolo" :valore="$a->titolo" col="col-12" />
            @if ($a->tipo === 'copertina')<x-campo nome="sottotitolo" etichetta="Frase sotto il nome" :valore="$a->opzione('sottotitolo')" col="col-12" /><x-scegli-immagine nome="immagine" etichetta="Immagine" :valore="$a->opzione('immagine')" :da="route('gestione-sito.scegli')" aiuto="Meglio larga almeno 1200 punti." />@endif
            @if ($a->tipo === 'testo')<x-area nome="testo" etichetta="Testo" :valore="$a->opzione('testo')" data-editor="sito" :data-elenchi="url('gestione-sito/elenchi')" :data-carica="route('gestione-sito.immagini')" :data-raccolta="route('gestione-sito.scegli')" />@endif
            @if ($a->tipo === 'notizie')<x-scelta nome="mostra" etichetta="Mostra" :opzioni="['tutto' => 'Notizie e circolari', 'notizie' => 'Solo notizie', 'circolari' => 'Solo circolari']" :valore="$a->opzione('mostra', 'tutto')" col="col-12" /><x-scelta nome="argomento" etichetta="Solo l'argomento" :opzioni="$argomenti" :valore="$a->opzione('argomento')" vuoto="Tutti" col="col-12" />@endif
            @if (in_array($a->tipo, ['notizie', 'calendario', 'servizi', 'risorse', 'argomenti'], true))<x-campo nome="quanti" etichetta="Quanti elementi" tipo="number" min="1" max="24" :valore="$a->opzione('quanti')" />@endif
            @if (in_array($a->tipo, ['evidenza', 'collegamenti', 'galleria'], true))<x-scelta nome="colonne" etichetta="Colonne" :opzioni="[1 => 1, 2 => 2, 3 => 3, 4 => 4]" :valore="$a->opzione('colonne', 3)" />@endif
            @if (in_array($a->tipo, ['notizie', 'evidenza', 'risorse'], true))<x-spunta nome="senza_immagini" etichetta="Senza immagini" :valore="$a->opzione('senza_immagini')" col="col-12" />@endif
        </x-modale>
    @endforeach
    @foreach (['nuovo-elemento' => 'post', 'modifica-elemento' => 'put'] as $id => $metodo)
        <x-modale :id="$id" titolo="Elemento" azione="#" :metodo="$metodo" file>
            <x-scelta nome="contenuto_id" etichetta="Contenuto del sito" :opzioni="$contenuti" vuoto="Nessuno" col="col-12" />
            <x-campo nome="titolo" etichetta="Titolo" col="col-12" aiuto="Vuoto: si usa quello del contenuto. Per le domande frequenti è la domanda." />
            <x-area nome="testo" etichetta="Testo" righe="3" aiuto="Breve descrizione, oppure la risposta alla domanda." />
            <x-campo nome="url" etichetta="Oppure un indirizzo" col="col-12" placeholder="https://" />
            <x-scegli-immagine nome="file_id" etichetta="Immagine dalla raccolta" :da="route('gestione-sito.scegli')" />
            <x-campo nome="file" etichetta="Oppure carica un'immagine" tipo="file" accept="image/*" /><x-campo nome="file_testo" etichetta="Che cosa mostra" />
        </x-modale>
    @endforeach
    <script src="{{ risorsa('js/sito-gestione.js') }}" defer></script>
</x-layout>
