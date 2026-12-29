<x-layout titolo="Accessibilità del sito">
    @include('sito.gestione.nav')
    <p>Il sito di una scuola deve rispettare le WCAG 2.1, livello AA (legge 4/2004 e Linee guida AgID). Pagine, menu e colori li cura il programma; qui trovi ciò che dipende da chi scrive.</p>
    <x-scheda titolo="Contenuti da correggere">
        @if ($trovati)<p>{{ count($trovati) }} su {{ $quanti }} in linea.</p>
            <ul class="da-fare">@foreach ($trovati as $x)<li><a href="{{ route('gestione-sito.contenuti.modifica', $x['contenuto']) }}">{{ $x['contenuto']->titolo }}</a> <span class="small text-secondary">{{ $x['contenuto']->tipo('nome') }}</span><ul class="mb-0">@foreach ($x['problemi'] as $p)<li>{{ $p }}</li>@endforeach</ul></li>@endforeach</ul>
        @else<p class="mb-0">Il controllo automatico non ha trovato problemi nei {{ $quanti }} contenuti in linea.</p>@endif
    </x-scheda>
    <x-scheda titolo="Da controllare a mano"><ul class="mb-0">
        <li>I PDF allegati si leggono con un lettore di schermo? Crea il PDF dal programma di scrittura, con i titoli, e non da una scansione.</li>
        <li>I video hanno i sottotitoli, e una descrizione se le immagini dicono qualcosa che l'audio non dice?</li>
        <li>Le immagini che contengono testo, come le locandine, hanno lo stesso testo anche nella pagina?</li>
        <li>Le descrizioni delle immagini dicono davvero che cosa mostrano?</li>
    </ul></x-scheda>
    <x-scheda titolo="Obblighi di ogni anno"><ul class="mb-0">
        <li>Entro il 31 marzo si pubblicano gli obiettivi di accessibilità.</li>
        <li>Entro il 23 settembre si riesamina la dichiarazione di accessibilità. La compila il responsabile per la transizione digitale su <a href="https://form.agid.gov.it/">form.agid.gov.it</a>.</li>
        <li>A chi segnala un problema si risponde entro 30 giorni.</li>
    </ul><p class="mt-3 mb-0"><a href="{{ route('impostazioni.istituto') }}#accessibilita">Collegamenti ed email per le segnalazioni</a></p></x-scheda>
</x-layout>
