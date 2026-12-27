@use('App\Models\Modulo')
@php($modifica = $modulo->exists)
<x-layout :titolo="$modifica ? $modulo->nome : 'Nuovo modulo'" :percorso="['Tipi di modulo' => route('moduli.tipi.index')]">
    <form method="post" action="{{ $modifica ? route('moduli.tipi.update', $modulo) : route('moduli.tipi.store') }}">@csrf @if ($modifica) @method('put') @endif
        <x-scheda titolo="Descrizione"><div class="row"><x-campo nome="nome" etichetta="Titolo" :valore="$modulo->nome" maxlength="120" col="col-12" required /><x-area nome="istruzioni" etichetta="Istruzioni per chi compila" :valore="$modulo->istruzioni" righe="6" data-editor="breve" /></div></x-scheda>
        <x-scheda titolo="Chi lo usa"><div class="row">
            @foreach (['invia' => ['Chi può inviarlo', $modulo->orario() ? array_intersect_key(Modulo::INVIA, ['genitori' => 1, 'maggiorenni' => 1]) : ($modulo->personale() ? array_intersect_key(Modulo::INVIA, ['docenti' => 1]) : ($modulo->evacuazione() ? array_intersect_key(Modulo::INVIA, ['docenti' => 1, 'coordinatori' => 1]) : Modulo::INVIA))], 'gestisce' => ['Chi lo gestisce', Modulo::GESTISCE]] as $k => [$titolo, $voci])
                <fieldset class="col-md-6 domanda"><legend>{{ $titolo }}</legend>@foreach ($voci as $v => $n)<label><input type="checkbox" name="{{ $k }}[]" value="{{ $v }}" @checked(in_array($v, old($k, $modulo->$k), true))> <span>{{ $n }}</span></label>@endforeach</fieldset>
            @endforeach
            <p class="small text-secondary mb-0">Il dirigente vede e gestisce sempre tutte le richieste. Coordinatore e docenti vedono solo quelle della propria classe.</p>
        </div></x-scheda>
        @if ($modulo->orario())
            @php($regole = $modulo->regoleOrario())
            <x-scheda titolo="Approvazione e preavviso">
            @if (auth()->user()->dirigente())
                @if ($modulo->codice === 'deroga')<p>Entrate e uscite permanenti si protocollano sempre e le approva sempre l'ufficio dirigenza. Puoi aggiungere i docenti.</p>@endif
                <div class="row">
                @if ($modulo->codice !== 'deroga')<x-spunta nome="protocolla" etichetta="Protocolla richiesta e risposta" :valore="old('nome') !== null ? old('protocolla') : $regole['protocolla']" />
                <x-spunta nome="ufficio" etichetta="Serve l'approvazione dell'ufficio dirigenza" :valore="old('nome') !== null ? old('ufficio') : $regole['ufficio']" />@endif
                <x-scelta nome="docenti" etichetta="Docenti che devono approvare" :opzioni="Modulo::DOCENTI" :valore="$regole['docenti']" col="col-12" />
                <x-campo nome="preavviso" etichetta="Preavviso minimo" tipo="number" min="0" max="60" :valore="$regole['preavviso']" col="col-6 col-md-3" aiuto="0: nessuno." /><x-scelta nome="unita" etichetta="Conta in" :opzioni="['giorni' => 'Giorni', 'ore' => 'Ore']" :valore="$regole['unita']" col="col-6 col-md-3" />
                </div><p class="small text-secondary mb-0">La richiesta è accolta quando hanno approvato tutti; basta un rifiuto per respingerla. La dirigenza può sempre decidere senza attendere. {{ $modulo->codice === 'deroga' ? '' : 'Se non scegli né ufficio né docenti, decide una qualsiasi delle persone che gestiscono il modulo.' }}</p>
            @else<p class="mb-0">{{ $modulo->regoleTesto() ?: 'Decide una qualsiasi delle persone che gestiscono il modulo.' }} {{ $regole['protocolla'] ? 'Richiesta e risposta si protocollano.' : 'Non si protocolla.' }} Queste regole le cambia il dirigente.</p>@endif
            </x-scheda>
        @endif
        <x-scheda titolo="Domande">
            @if ($modulo->orario())<p>Studente, {{ $modulo->codice === 'deroga' ? 'periodo, giorni' : 'giorno' }} e ora sono già previsti. Qui aggiungi le altre domande.</p>@elseif ($modulo->personale())<p>Giorni e ore sono già previsti. Se la richiesta è accolta, il docente risulta assente e le sue ore vanno coperte.</p>@elseif ($modulo->evacuazione())<p>Classe e giorno sono già previsti.</p>@endif
            @include('moduli.costruttore', ['nome' => 'campi', 'campi' => $modulo->campi, 'tipi' => \App\Support\Campi::MODULO, 'registro' => $modulo->orario()])
        </x-scheda>
        <x-scheda titolo="Allegati e regole"><div class="row">
            <x-campo nome="allegati_richiesti" etichetta="Allegati da chiedere" :valore="$modulo->allegati_richiesti" maxlength="300" col="col-12" aiuto="Per esempio: copia del certificato. Vuoto: nessun allegato." />
            <x-spunta nome="allegati_obbligatori" etichetta="Allegato obbligatorio" :valore="old('nome') !== null ? old('allegati_obbligatori') : $modulo->allegati_obbligatori" />
            <x-spunta nome="unica" etichetta="Una sola richiesta all'anno" :valore="old('nome') !== null ? old('unica') : $modulo->unica" />
            @unless ($modulo->codice)<x-spunta nome="pratica" etichetta="Richiede una decisione (accolta o respinta)" :valore="old('nome') !== null ? old('pratica') : $modulo->pratica" />@endunless
            @if ($modulo->codice === 'generica')<x-spunta nome="pratica" etichetta="Richiede una decisione (accolta o respinta)" :valore="$modulo->pratica" />@endif
            <x-spunta nome="attivo" etichetta="Attivo: si può compilare" :valore="old('nome') !== null ? old('attivo') : $modulo->attivo" />
        </div></x-scheda>
        <button class="btn btn-primary">Salva</button>
    </form>
</x-layout>
