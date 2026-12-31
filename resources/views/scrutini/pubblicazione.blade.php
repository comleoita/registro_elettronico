@php
    $stati = ['chiusi' => 'Chiusi, da pubblicare', 'pubblicati' => 'Già pubblicati', 'aperti' => 'Non ancora chiusi'];
@endphp
<x-layout titolo="Pubblica gli scrutini" :percorso="['Scrutini' => route('scrutini.index')]">
    <p>Genitori e studenti delle classi scelte vedono la pagella e la comunicazione dei recuperi, e ricevono un avviso.</p>
    <form class="row">
        <x-scelta nome="periodo" etichetta="Periodo" :opzioni="$periodi->pluck('nome', 'id')" :valore="$periodo?->id" col="col-md-3" data-invia />
        <x-scelta nome="stato" etichetta="Scrutini" :opzioni="collect($stati)->map(fn ($n, $k) => $n.' ('.($conta[$k] ?? 0).')')" :valore="$stato" col="col-md-4" data-invia />
        <x-scelta nome="anno" etichetta="Classi" :opzioni="$anni->mapWithKeys(fn ($a) => [$a => 'Solo '.['', 'prime', 'seconde', 'terze', 'quarte', 'quinte'][$a]])" :valore="request('anno')" vuoto="Tutte" col="col-md-3" data-invia />
        @if ($ordini->count() > 1)<x-scelta nome="ordine" etichetta="Ordine di scuola" :opzioni="$ordini->mapWithKeys(fn ($o) => [$o => etichetta('ordini', $o)])" :valore="request('ordine')" vuoto="Tutti" col="col-md-2" data-invia />@endif
    </form>
    @if ($righe->isEmpty())<p>Nessuna classe con questi filtri.</p>
    @elseif ($stato === 'aperti')
        <x-scheda titolo="Da chiudere prima di pubblicare"><ul class="mb-0">@foreach ($righe as $r)<li>@if ($r['scrutinio'])<a href="{{ route('scrutini.show', $r['scrutinio']) }}">{{ $r['classe']->nome_completo }}</a>: in corso @else{{ $r['classe']->nome_completo }}: non aperto @endif</li>@endforeach</ul></x-scheda>
    @else
        <form method="post" action="{{ route('scrutini.pubblicazione') }}" data-attesa="{{ $stato === 'chiusi' ? 'Pubblicazione' : 'Aggiornamento' }}" data-conferma="{{ $stato === 'chiusi' ? 'Pubblicare gli scrutini delle classi scelte? Genitori e studenti ricevono subito un avviso.' : 'Nascondere alle famiglie i documenti delle classi scelte?' }}">@csrf
            <input type="hidden" name="azione" value="{{ $stato === 'chiusi' ? 'pubblica' : 'nascondi' }}">
            <x-scheda :titolo="$periodo->nome">
                <div data-gruppo-caselle><p class="mb-1"><strong>Classi</strong> <button type="button" class="btn btn-link btn-xs p-0" data-tutti>Tutte o nessuna</button></p>
                    <div class="scelta-alunni">@foreach ($righe as $r)<label><input type="checkbox" name="scrutini[]" value="{{ $r['scrutinio']->id }}" @checked($stato === 'chiusi')> {{ $r['classe']->nome }}</label>@endforeach</div></div>
                <button class="btn btn-primary btn-sm mt-3">{{ $stato === 'chiusi' ? 'Pubblica alle famiglie' : 'Nascondi alle famiglie' }}</button>
            </x-scheda>
        </form>
    @endif
</x-layout>
