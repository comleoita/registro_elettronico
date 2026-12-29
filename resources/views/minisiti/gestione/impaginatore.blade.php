{{-- Editor delle pagine: la parte interattiva è in public/js/impaginatore.js. --}}
<x-layout :titolo="$i->titolo" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m), 'Impaginatore' => route('gestione-minisiti.impaginatore', $m)]">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" id="gi-pdf" href="{{ route('gestione-minisiti.impaginatore.pdf', [$m, $i]) }}" target="_blank" rel="noopener">Apri il PDF</a> <x-azione :url="route('gestione-minisiti.impaginatore.pubblica', [$m, $i])" :conferma="$i->contenuto_id ? 'Sostituire il PDF già pubblicato con questa versione?' : 'Pubblicare il numero fra i numeri del minisito?'" classe="btn btn-primary btn-sm">{{ $i->contenuto_id ? 'Pubblica di nuovo' : 'Pubblica il numero' }}</x-azione></x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/impaginatore.css') }}">
    <noscript><div class="alert alert-warning">Per impaginare serve JavaScript.</div></noscript>
    <div class="gi" id="impaginatore" data-stato="{{ json_encode($stato) }}" data-modelli="{{ json_encode($modelli) }}" data-foglio="{{ json_encode($foglio) }}" data-numero="{{ json_encode(['titolo' => $i->titolo, 'data' => $i->data?->toDateString()]) }}"
        data-percorsi="{{ json_encode(['salva' => route('gestione-minisiti.impaginatore.salva', [$m, $i], false), 'articoli' => route('gestione-minisiti.impaginatore.articoli', $m, false), 'giochi' => route('gestione-minisiti.impaginatore.giochi', $m, false), 'gioco' => route('gestione-minisiti.impaginatore.gioco', $m, false), 'immagini' => route('gestione-minisiti.scegli', $m, false), 'carica' => route('gestione-minisiti.carica', $m, false)]) }}" data-segno="{{ csrf_token() }}" data-editor="{{ asset('vendor/tinymce') }}">
        <div class="gi-barra" role="toolbar" aria-label="Comandi">
            <button type="button" class="btn btn-outline-primary btn-xs" data-c="annulla" title="Ctrl+Z">Annulla</button><button type="button" class="btn btn-outline-primary btn-xs" data-c="ripeti" title="Ctrl+Y">Ripeti</button>
            <span class="gi-stacca"><button type="button" class="btn btn-outline-primary btn-xs" data-c="meno" aria-label="Rimpicciolisci">−</button><output id="gi-zoom">100%</output><button type="button" class="btn btn-outline-primary btn-xs" data-c="piu" aria-label="Ingrandisci">+</button></span>
            <label class="gi-griglia"><input type="checkbox" id="gi-guide" checked> Margini</label>
            <span id="gi-stato" role="status">Salvato</span>
        </div>
        <div class="gi-corpo">
            <nav class="gi-pagine" aria-label="Pagine"><ol id="gi-pagine"></ol><label for="gi-modello">Nuova pagina</label><select id="gi-modello"></select><button type="button" class="btn btn-primary btn-xs w-100" data-c="pagina">Aggiungi</button><p class="small" id="gi-libretto"></p></nav>
            <div class="gi-tavolo" id="gi-tavolo"><svg id="gi-foglio" role="group" aria-label="Pagina"></svg></div>
            <aside class="gi-lato" aria-label="Strumenti">
                <div class="gi-schede" role="tablist"><button type="button" role="tab" id="gi-t-aggiungi" aria-controls="gi-aggiungi" aria-selected="true">Aggiungi</button><button type="button" role="tab" id="gi-t-riquadro" aria-controls="gi-riquadro" aria-selected="false" tabindex="-1">Riquadro</button><button type="button" role="tab" id="gi-t-numero" aria-controls="gi-numero" aria-selected="false" tabindex="-1">Numero</button></div>
                <div id="gi-aggiungi" role="tabpanel" aria-labelledby="gi-t-aggiungi">
                    <div class="gi-tipi" id="gi-tipi"></div>
                    <label for="gi-cerca">Articoli del giornalino</label><input type="search" id="gi-cerca" placeholder="Titolo o firma"><ul class="gi-articoli" id="gi-articoli"></ul>
                    <p class="gi-nome mt-3">Giochi del minisito</p><p class="small" id="gi-senza-giochi" hidden>Non ce ne sono ancora. <a href="{{ route('gestione-minisiti.giochi', $m) }}">Creane uno</a></p><ul class="gi-articoli" id="gi-giochi"></ul>
                </div>
                <div id="gi-riquadro" role="tabpanel" aria-labelledby="gi-t-riquadro" hidden></div>
                <div id="gi-numero" role="tabpanel" aria-labelledby="gi-t-numero" hidden></div>
            </aside>
        </div>
        <details class="gi-aiuto"><summary>Come si usa</summary><ul>
            <li>Trascina un articolo sulla pagina, oppure premi Aggiungi. Trascina i riquadri per spostarli e gli angoli per allargarli; con Alt non si agganciano.</li>
            <li>Se il testo non entra compare un segno rosso: allarga il riquadro, riduci il carattere oppure premi "Continua altrove".</li>
            <li>Da tastiera: Tab passa da un riquadro all'altro, le frecce lo spostano, Maiusc e frecce cambiano la misura, Invio apre le sue opzioni, Canc lo toglie. Ctrl+C e Ctrl+V lo copiano, anche in un'altra pagina.</li>
            <li>Le foto si trascinano dal computer direttamente sulla pagina. Prima di pubblicare foto o nomi di studenti serve il consenso raccolto dalla scuola.</li>
        </ul></details>
    </div>
    <script src="{{ risorsa('js/impaginatore.js') }}" defer></script>
</x-layout>
