@php
    $nomi = ['principale' => ['Collegamenti e pulsanti', 'Deve leggersi su bianco'], 'testata' => ['Testata', 'Dietro il nome'], 'piede' => ['Piè di pagina', 'In fondo a ogni pagina']];
    $tavolozze = ['Blu' => ['#0066cc', '#17324d', '#2f475e'], 'Verde' => ['#00703c', '#0b4f36', '#17324d'], 'Viola' => ['#6a1b9a', '#4a148c', '#2d1540'], 'Bordeaux' => ['#a3123a', '#7a0e2b', '#3b1220'], 'Sole' => ['#8a5300', '#ffd54f', '#4a3000']];
    $colonne = array_replace([[], [], []], $m->piede['colonne'] ?? []);
@endphp
<x-layout :titolo="'Aspetto di '.$m->nome" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    @include('minisiti.gestione.nav')
    <form method="post" action="{{ route('gestione-minisiti.aspetto', $m) }}" data-aspetto>@csrf @method('put')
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
        <x-scheda titolo="Testata"><div class="row"><x-campo nome="sopra" etichetta="Riga in alto a destra" :valore="$m->testata['sopra'] ?? null" maxlength="120" aiuto="Accanto al nome della scuola, che compare sempre." /><x-campo nome="motto" etichetta="Frase sotto il nome" :valore="$m->testata['motto'] ?? null" maxlength="200" /></div>
            <h3 class="h6">Pulsanti</h3>@include('minisiti.gestione.righe', ['nome' => 'pulsanti', 'righe' => $m->testata['pulsanti'] ?? [], 'massimo' => 2])</x-scheda>
        <x-scheda titolo="Piè di pagina"><p>Nome della scuola, privacy, note legali e accessibilità ci sono sempre.</p><div class="row"><x-area nome="testo_piede" etichetta="Testo" :valore="$m->piede['testo'] ?? null" data-editor="breve" :data-carica="route('gestione-minisiti.carica', $m)" :data-raccolta="route('gestione-minisiti.scegli', $m)" /></div>
            @foreach ($colonne as $n => $c)<div class="row"><x-campo :nome="'colonne['.$n.'][titolo]'" :etichetta="'Titolo della colonna '.($n + 1)" :valore="$c['titolo'] ?? null" maxlength="60" /></div>@include('minisiti.gestione.righe', ['nome' => "colonne[$n][voci]", 'righe' => $c['voci'] ?? [], 'massimo' => 8]) @endforeach</x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
    <script src="{{ risorsa('js/minisiti-gestione.js') }}" defer></script>
</x-layout>
