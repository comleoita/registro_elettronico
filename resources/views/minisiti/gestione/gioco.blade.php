{{-- Preparazione di un gioco: la parte interattiva è in public/js/crea-gioco.js. --}}
<x-layout :titolo="$g->titolo" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m), 'Giochi' => route('gestione-minisiti.giochi', $m)]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" id="cg-pdf" href="{{ route('gestione-minisiti.giochi.pdf', [$m, $g]) }}" target="_blank" rel="noopener">Stampa</a>
        @if ($g->stato === 'pubblicato')<a class="btn btn-outline-primary btn-sm" href="{{ $g->url }}">Vedi sul sito</a>@endif
        @if ($pubblica)<form method="post" action="{{ route('gestione-minisiti.giochi.stato', [$m, $g]) }}" class="d-inline-flex flex-wrap gap-2 align-items-center" data-dopo-salvo>@csrf
            <input type="hidden" name="stato" value="{{ $g->stato === 'bozza' ? 'pubblicato' : 'bozza' }}">
            @if ($g->stato === 'bozza')<label class="cg-dal">Dal <input type="datetime-local" name="dal" aria-describedby="cg-dal-nota"></label><span id="cg-dal-nota" class="visually-hidden">Vuoto per pubblicare subito</span>@endif
            <button class="btn btn-primary btn-sm">{{ $g->stato === 'bozza' ? 'Pubblica' : 'Togli dalla linea' }}</button></form>@endif
    </x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/giochi.css') }}">
    <p class="cg-riga">{{ $g->nome_tipo }}. {{ $g->stato === 'bozza' ? 'Bozza'.($pubblica ? '' : ': la pubblica un amministratore del minisito').'.' : ($g->inLinea() ? 'In linea: le modifiche si vedono subito.' : 'Esce il '.$g->pubblicato_il->format('d/m/Y \a\l\l\e H:i').'.') }} <span id="cg-stato" role="status">Salvato</span></p>
    <noscript><div class="alert alert-warning">Per preparare un gioco serve JavaScript.</div></noscript>
    <div class="cg" id="crea-gioco" data-gioco="{{ json_encode($gioco) }}" data-segno="{{ csrf_token() }}"
        data-percorsi="{{ json_encode(['salva' => route('gestione-minisiti.giochi.salva', [$m, $g], false), 'genera' => route('gestione-minisiti.giochi.genera', $m, false), 'immagini' => route('gestione-minisiti.scegli', $m, false), 'carica' => route('gestione-minisiti.carica', $m, false)]) }}">
        <div id="cg-dati"></div>
        <section class="cg-prova" aria-label="Prova del gioco"><h2 class="h5">Prova</h2><div class="gioco" id="cg-prova" style="{{ $m->stile() }}"></div></section>
    </div>
    <script src="{{ risorsa('js/giochi.js') }}" defer></script><script src="{{ risorsa('js/crea-gioco.js') }}" defer></script>
</x-layout>
