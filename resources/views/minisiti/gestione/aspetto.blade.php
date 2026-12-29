@php
    $nomi = ['principale' => ['Collegamenti e pulsanti', 'Deve leggersi su bianco'], 'testata' => ['Testata', 'Dietro il nome'], 'piede' => ['Piè di pagina', 'In fondo a ogni pagina']];
    $tavolozze = ['Blu' => ['#0066cc', '#17324d', '#2f475e'], 'Verde' => ['#00703c', '#0b4f36', '#17324d'], 'Viola' => ['#6a1b9a', '#4a148c', '#2d1540'], 'Bordeaux' => ['#a3123a', '#7a0e2b', '#3b1220'], 'Sole' => ['#8a5300', '#ffd54f', '#4a3000'], 'Carta' => array_values(\App\Models\Sito\Minisito::CARTA)];
    $rubriche = array_values((array) old('rubriche', $m->rubriche ?? array_map(fn ($x) => ['nome' => $x], ['Scuola', 'Attualità', 'Cultura', 'Sport'])));
    $colonne = array_replace([[], [], []], $m->piede['colonne'] ?? []);
@endphp
<x-layout :titolo="'Aspetto di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    @include('minisiti.gestione.nav')
    <form method="post" action="{{ route('gestione-minisiti.aspetto', $m) }}" data-aspetto>@csrf @method('put')
        <x-scheda titolo="Tema"><div class="scelta-tema" role="radiogroup" aria-label="Tema">
            <label><input type="radio" name="tema" value="standard" @checked(old('tema', $m->tema) === 'standard')><svg viewBox="0 0 200 130" aria-hidden="true"><rect width="200" height="16" class="a"/><rect y="16" width="200" height="26" class="b"/><rect x="12" y="24" width="60" height="9" class="c"/><rect y="42" width="200" height="36" class="a"/><rect x="12" y="55" width="80" height="9" class="c"/><rect x="12" y="88" width="54" height="34" class="d"/><rect x="73" y="88" width="54" height="34" class="d"/><rect x="134" y="88" width="54" height="34" class="d"/></svg><strong>Standard</strong><span>Copertina, notizie e pagine, per progetti e servizi.</span></label>
            <label><input type="radio" name="tema" value="giornalino" @checked(old('tema', $m->tema) === 'giornalino')><svg viewBox="0 0 200 130" aria-hidden="true"><rect x="50" y="8" width="100" height="14" class="b"/><path d="M12 30h176M12 41h176" class="f"/><rect x="40" y="34" width="120" height="3" class="d"/><rect x="12" y="48" width="112" height="44" class="a"/><rect x="12" y="97" width="100" height="7" class="b"/><rect x="12" y="108" width="112" height="3" class="d"/><rect x="12" y="114" width="80" height="3" class="d"/><path d="M132 48v70" class="f"/><rect x="140" y="48" width="48" height="5" class="b"/><rect x="140" y="57" width="36" height="3" class="d"/><rect x="140" y="72" width="48" height="5" class="b"/><rect x="140" y="81" width="36" height="3" class="d"/><rect x="140" y="96" width="48" height="5" class="b"/><rect x="140" y="105" width="36" height="3" class="d"/></svg><strong>Giornalino</strong><span>Prima pagina, rubriche, articoli firmati e numeri in PDF.</span></label>
        </div></x-scheda>
        <div data-rubriche data-standard="{{ implode(' ', \App\Models\Sito\Minisito::COLORI) }}" data-carta="{{ implode(' ', \App\Models\Sito\Minisito::CARTA) }}" @if (old('tema', $m->tema) !== 'giornalino') hidden @endif><x-scheda titolo="Rubriche"><p>Nel menu e in prima pagina compaiono quelle che hanno almeno un articolo, in quest'ordine. Se ne togli una, i suoi articoli restano senza rubrica.</p>
            <div class="righe-minisito" data-righe="15"><ol>
                @foreach ([...($rubriche ?: [[]]), null] as $n => $r) @php($i = $r === null ? '__N__' : $n) @if ($r === null)</ol><template>@endif
                <li class="riga-minisito rubrica"><input type="hidden" name="rubriche[{{ $i }}][id]" value="{{ $r['id'] ?? '' }}"><input class="form-control" name="rubriche[{{ $i }}][nome]" value="{{ $r['nome'] ?? '' }}" maxlength="40" aria-label="Nome della rubrica"><span class="comandi"><button type="button" class="btn btn-outline-primary btn-xs" data-su aria-label="Sposta su">↑</button><button type="button" class="btn btn-outline-primary btn-xs" data-giu aria-label="Sposta giù">↓</button><button type="button" class="btn btn-outline-danger btn-xs" data-via>Togli</button></span></li>
                @if ($r === null)</template>@endif @endforeach
                <button type="button" class="btn btn-outline-primary btn-xs" data-nuova>Aggiungi</button></div></x-scheda></div>
        <x-scheda titolo="Nome e immagini"><div class="row">
            <x-campo nome="nome" etichetta="Nome" :valore="$m->nome" maxlength="120" required /><x-campo nome="descrizione" etichetta="Descrizione breve" :valore="$m->descrizione" maxlength="400" />
            <x-scegli-immagine nome="logo_id" etichetta="Logo" :valore="$m->logo_id" :da="route('gestione-minisiti.scegli', $m)" col="col-md-6" aiuto="Facoltativo. Caricalo prima in Immagini." /><x-scegli-immagine nome="copertina_id" etichetta="Copertina" :valore="$m->copertina_id" :da="route('gestione-minisiti.scegli', $m)" col="col-md-6" aiuto="Facoltativa. Meglio larga almeno 1200 punti." />
        </div></x-scheda>
        <x-scheda titolo="Colori"><div class="row">
            <div class="col-lg-6">
                <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Combinazioni pronte">@foreach ($tavolozze as $n => $t)<button type="button" class="btn btn-outline-primary btn-xs" data-tavolozza="{{ implode(' ', $t) }}">{{ $n }}</button>@endforeach</div>
                @foreach ($nomi as $k => [$n, $d])<div class="colore-minisito"><input type="color" id="colore-{{ $k }}" name="colori[{{ $k }}]" value="{{ old("colori.$k", $m->colore($k)) }}" data-colore="{{ $k }}"><label for="colore-{{ $k }}">{{ $n }}<br><span class="small text-secondary">{{ $d }}</span></label></div>@endforeach
                <p class="small" role="status" data-contrasto></p>
            </div>
            <div class="col-lg-6"><div class="anteprima-minisito" aria-label="Anteprima dei colori" role="img"><div class="testata"><strong>{{ $m->nome }}</strong></div><div class="corpo"><p>Il testo delle pagine, con un <span class="collegamento">collegamento</span>.</p><span class="pulsante">Pulsante</span></div><div class="piede">Piè di pagina</div></div></div>
        </div></x-scheda>
        <x-scheda titolo="Testata"><div class="row"><x-spunta nome="barra_scuola" etichetta="Mostra in alto la barra con il nome della scuola" :valore="old('nome') !== null ? old('barra_scuola') : $m->barra_scuola" col="col-12 mb-4" aiuto="Se la togli, la scuola resta indicata nel piè di pagina." /><x-campo nome="sopra" etichetta="Testo a destra nella barra" :valore="$m->testata['sopra'] ?? null" maxlength="120" aiuto="Accanto al nome della scuola. Senza barra non si vede." /><x-campo nome="motto" etichetta="Frase sotto il nome" :valore="$m->testata['motto'] ?? null" maxlength="200" /></div>
            <h3 class="h6">Pulsanti</h3>@include('minisiti.gestione.righe', ['nome' => 'pulsanti', 'righe' => $m->testata['pulsanti'] ?? [], 'massimo' => 2])</x-scheda>
        <x-scheda titolo="Piè di pagina"><p>Nome della scuola, privacy, note legali e accessibilità ci sono sempre.</p><div class="row"><x-area nome="testo_piede" etichetta="Testo" :valore="$m->piede['testo'] ?? null" data-editor="breve" :data-carica="route('gestione-minisiti.carica', $m)" :data-raccolta="route('gestione-minisiti.scegli', $m)" /></div>
            @foreach ($colonne as $n => $c)<div class="row"><x-campo :nome="'colonne['.$n.'][titolo]'" :etichetta="'Titolo della colonna '.($n + 1)" :valore="$c['titolo'] ?? null" maxlength="60" /></div>@include('minisiti.gestione.righe', ['nome' => "colonne[$n][voci]", 'righe' => $c['voci'] ?? [], 'massimo' => 8]) @endforeach</x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
    <script src="{{ risorsa('js/minisiti-gestione.js') }}" defer></script>
</x-layout>
