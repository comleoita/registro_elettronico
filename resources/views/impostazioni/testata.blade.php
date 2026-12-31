{{-- Editor della testata: la parte interattiva è in public/js/testata.js. --}}
<x-layout titolo="Testata documenti" :percorso="['Istituto' => route('impostazioni.istituto')]">
    <x-slot:azioni>@if ($personale)<x-azione :url="route('impostazioni.testata')" metodo="delete" conferma="Tornare alla testata iniziale? Quella che hai composto si perde." classe="btn btn-outline-danger btn-sm">Torna a quella iniziale</x-azione>@endif</x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/impaginatore.css') }}"><link rel="stylesheet" href="{{ risorsa('css/testata.css') }}">
    <style>@foreach (\App\Support\Testata::FONTI as $f)@@font-face{font-family:'td-{{ str_contains($f, 'Serif') ? 'serif' : 'sans' }}';src:url('{{ route('impostazioni.testata.fonte', $f, false) }}');font-weight:{{ str_contains($f, 'Bold') ? 700 : 400 }};font-style:{{ preg_match('/Oblique|Italic/', $f) ? 'italic' : 'normal' }}}@endforeach</style>
    <p>Vale per tutti i documenti creati da quando salvi. Quelli già protocollati o firmati restano com'erano. Pagelle e certificati delle competenze mantengono l'intestazione del modello ministeriale.</p>
    <noscript><div class="alert alert-warning">Per comporre la testata serve JavaScript.</div></noscript>
    <div class="gi td" id="testata" data-doc="{{ json_encode($doc) }}" data-versione="{{ $versione }}" data-modelli="{{ json_encode($modelli) }}" data-dati="{{ json_encode($dati) }}" data-loghi="{{ json_encode($loghi) }}" data-segno="{{ csrf_token() }}" data-larga="{{ \App\Support\Testata::LARGA }}" data-alta="{{ json_encode(\App\Support\Testata::ALTA) }}" data-manca="{{ \App\Support\Testata::DA_COMPLETARE }}"
        data-percorsi="{{ json_encode(['salva' => route('impostazioni.testata', [], false), 'carica' => route('impostazioni.testata.carica', [], false), 'immagini' => route('impostazioni.testata.carica', [], false), 'loghi' => asset('svg/loghi'), 'logo' => logo_scuola()]) }}">
        <div class="gi-barra" role="toolbar" aria-label="Comandi">
            <button type="button" class="btn btn-outline-primary btn-xs" data-c="annulla" title="Ctrl+Z">Annulla</button><button type="button" class="btn btn-outline-primary btn-xs" data-c="ripeti" title="Ctrl+Y">Ripeti</button>
            <button type="button" class="btn btn-outline-primary btn-xs" data-c="prova">Prova in PDF</button><button type="button" class="btn btn-outline-primary btn-xs" data-c="steso">In orizzontale</button>
            <button type="button" class="btn btn-primary btn-xs" data-c="salva">Salva</button>
            <span id="gi-stato" role="status">{{ $personale ? 'Salvata' : 'Testata iniziale' }}</span>
        </div>
        <div class="gi-corpo">
            <div class="gi-tavolo" id="td-tavolo"><div id="td-foglio"><div id="td-striscia" role="group" aria-label="Testata"></div><div class="td-finto" aria-hidden="true"><b>Titolo del documento</b><i></i><i></i><i></i><i></i></div></div><p class="td-avviso" id="td-avviso" role="alert" hidden></p></div>
            <aside class="gi-lato" aria-label="Strumenti">
                <div class="gi-schede" role="tablist"><button type="button" role="tab" id="td-t-aggiungi" aria-controls="td-aggiungi" aria-selected="true">Aggiungi</button><button type="button" role="tab" id="td-t-elemento" aria-controls="td-elemento" aria-selected="false" tabindex="-1">Elemento</button><button type="button" role="tab" id="td-t-modelli" aria-controls="td-modelli" aria-selected="false" tabindex="-1">Modelli</button></div>
                <div id="td-aggiungi" role="tabpanel" aria-labelledby="td-t-aggiungi">
                    <div class="gi-tipi" id="td-tipi"></div>
                    <p class="gi-nome">Loghi pronti</p><div class="td-loghi" id="td-loghi"></div>
                    <label for="td-file">Un'altra immagine</label><input type="file" id="td-file" accept="image/png,image/jpeg,image/gif">
                    <div class="gi-campo mt-3"><label for="td-alta">Altezza della testata (mm)</label><input type="number" id="td-alta" step="1"></div>
                </div>
                <div id="td-elemento" role="tabpanel" aria-labelledby="td-t-elemento" hidden></div>
                <div id="td-modelli" role="tabpanel" aria-labelledby="td-t-modelli" hidden></div>
            </aside>
        </div>
        <details class="gi-aiuto"><summary>Come si usa</summary><ul>
            <li>Trascina gli elementi per spostarli e gli angoli per cambiarne la misura; con Alt non si agganciano. Le immagini si possono trascinare qui dal computer.</li>
            <li>Nei testi puoi inserire i dati della scuola, per esempio {nome_scuola}: se cambiano in Istituto, cambiano anche nella testata. Un dato vuoto non lascia trattini.</li>
            <li>Da tastiera: Tab passa da un elemento all'altro, le frecce lo spostano, Maiusc e frecce cambiano la misura, Invio apre le sue opzioni, Canc lo toglie.</li>
            <li>I loghi dell'Unione europea, del PNRR e di Italia Domani si usano solo sui documenti dei progetti finanziati. La testata vale per tutti i documenti: mettili solo se serve davvero.</li>
        </ul></details>
    </div>
    <form method="post" action="{{ route('impostazioni.testata.anteprima') }}" target="_blank" id="td-prova" hidden>@csrf<input type="hidden" name="doc"><input type="hidden" name="steso" value="0"></form>
    <script src="{{ risorsa('js/testata.js') }}" defer></script>
</x-layout>
