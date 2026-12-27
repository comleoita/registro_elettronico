@php($modificabile = in_array($fase, ['candidature', 'voto'], true))
<x-layout titolo="Elettori" :percorso="['Elezioni' => route('elezioni.index'), $e->titolo => route('elezioni.show', $e)]">
    <x-slot:azioni>@if ($modificabile && $e->conSeggio())<div class="dropdown d-inline-block"><button class="btn btn-outline-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Stampa schede monouso vuote <x-icona nome="expand" classe="icon-xs icon-primary" /></button>
            <div class="dropdown-menu"><div class="link-list-wrapper"><ul class="link-list">@foreach (config('elezioni.fogli') as $f => $m)<li><a class="dropdown-item list-item" href="{{ route('elezioni.tagliandi', [$e, $f]) }}"><span>Foglio {{ strtoupper($f) }}, {{ $m['colonne'] * $m['righe'] }} schede</span></a></li>@endforeach</ul></div></div></div> <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-seggio">Impostazioni del seggio</button> <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-elettore">Aggiungi elettore</button>@endif </x-slot:azioni>
    @if ($codice = session('codice_voto'))<div class="alert alert-info"><p class="mb-1">Codice per <strong>{{ $codice[0] }}</strong> ({{ $codice[2]['elenco'] }}), si vede solo adesso:</p><p class="codice-voto">{{ $codice[1] }}</p><p><button type="button" class="btn btn-primary btn-sm" data-stampa-tagliando="#tagliando">Stampa</button> @if ($codice[2]['scade'])<span class="ms-2">Vale fino alle {{ $codice[2]['scade'] }}.</span>@endif</p><p class="mb-0">Si vota da un computer della scuola alla pagina <a href="{{ route('elezioni.seggio') }}">{{ route('elezioni.seggio') }}</a>, dopo aver controllato il documento.</p></div>
        <template id="tagliando" data-carta="{{ $seggio['carta'] }}" @if ($seggio['stampa']) data-subito @endif><h1>ELEZIONI <span>del {{ $codice[2]['data'] }}</span></h1><p class="votazione">{{ $codice[2]['votazione'] }}</p><p>{{ $codice[0] }}</p><p>{{ $codice[2]['ruolo'] }}</p><p class="codice"><span>{{ $codice[1] }}</span></p><p><em>Inserisci questo codice nell'urna</em></p></template>
    @endif
    <x-scheda titolo="Cerca chi vota">
        <form method="post" action="{{ route('elezioni.elettori.trova', $e) }}" class="row align-items-end" data-tessera>@csrf
            <x-campo nome="cognome" etichetta="Cognome" :valore="$ricerca['cognome'] ?? ''" maxlength="80" col="col-md-3" autocomplete="off" />
            <x-campo nome="nome" etichetta="Nome" :valore="$ricerca['nome'] ?? ''" maxlength="80" col="col-md-3" autocomplete="off" />
            <x-campo nome="fiscale" etichetta="Codice fiscale" maxlength="40" col="col-md-4" autocomplete="off" autocapitalize="characters" spellcheck="false" :autofocus="$fase === 'voto'" />
            <div class="col-md-2 mb-4"><button class="btn btn-primary w-100">Cerca</button></div>
        </form>
        <p class="small mb-0">Con il lettore di codici a barre basta leggere la tessera sanitaria. La ricerca vale per tutte le classi.</p>
    </x-scheda>
    @if ($persone !== null)<x-scheda :titolo="$persone->count() === 1 ? 'Trovata una persona' : 'Persone trovate: '.$persone->count()"><x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.elettori', [$e, 'tutti' => 1]) }}">Vedi tutti gli elettori</a></x-slot:azioni>
        <x-tabella :colonne="array_filter(['Elettore', 'Vota per', $mostraVoto ? 'Voto' : null, $modificabile ? 'Azioni' : null], fn ($x) => $x !== null)" vuoto="Nessun elettore con questi dati in questa elezione.">@foreach ($persone->take($massimo) as $p)@foreach ($p['righe'] as $x)<tr>
            @if ($loop->first)<th scope="rowgroup" rowspan="{{ $p['righe']->count() }}" class="persona-elettore">@if ($p['righe']->every('ha_votato', true))<em>{{ $p['nome'] }}</em>@else{{ $p['nome'] }}@endif<small class="fiscale">{{ $p['fiscale'] ?? 'Senza codice fiscale' }}</small>
                @if ($p['righe']->count() > 1)<small class="d-block">Vota {{ $p['righe']->count() }} volte: un codice per ogni riga.</small>@endif
                @if ($p['dubbio'])<small class="d-block text-danger">Stesso nome di un'altra scheda: controlla che non sia la stessa persona.</small>@endif</th>@endif
            <td>@if ($x->ha_votato)<em>{{ $x->collegio->nome }}</em>@else{{ $x->collegio->nome }}@endif @if ($x->nota)<small class="d-block">{{ ucfirst($x->nota) }}</small>@endif @if ($x->escluso)<small class="d-block">Non vota: {{ $x->escluso }}</small>@endif @if ($x->documento_tipo)<small class="d-block">{{ $x->documento() }}</small>@endif</td>
            @if ($mostraVoto)<td>{{ $x->ha_votato ? 'Ha votato' : 'Non ha votato' }}</td>@endif
            @if ($modificabile)<td>@include('elezioni.azioni-elettore')</td>@endif
        </tr>@endforeach @endforeach</x-tabella>
        @if ($persone->count() > $massimo)<p class="small mb-0">Si vedono le prime {{ $massimo }}: scrivi anche il nome o usa il codice fiscale.</p>@endif
    </x-scheda>
    @else<x-scheda titolo="Tutti gli elettori">
        <form method="get" class="row"><x-scelta nome="elenco" etichetta="Elenco" :opzioni="$e->collegi->mapWithKeys(fn ($x) => [$x->id => $x->nome])" :valore="$c->id" col="col-md-5" data-invia /></form>
        <x-tabella :colonne="array_filter(['Elettore', '', $mostraVoto ? 'Voto' : null, $modificabile ? 'Azioni' : null], fn ($x) => $x !== null)" vuoto="Nessun elettore.">@foreach ($elettori as $x)<tr>
            <td>@if ($x->escluso)<s>{{ $x->nome }}</s><br><small>Non vota: {{ $x->escluso }}</small>@elseif ($x->ha_votato)<em>{{ $x->nome }}</em>@else{{ $x->nome }}@endif</td>
            <td><small>{{ $x->nota }}@if (! $x->user_id && ! $x->escluso) <span class="stato stato-in_firma">Senza credenziali</span>@endif @if ($x->documento_tipo)<span class="d-block">{{ $x->documento() }}</span>@endif</small></td>
            @if ($mostraVoto)<td>{{ $x->ha_votato ? 'Ha votato' : 'Non ha votato' }}</td>@endif
            @if ($modificabile)<td>@include('elezioni.azioni-elettore')</td>@endif
        </tr>@endforeach</x-tabella>
        {{ $elettori->links() }}
        <p class="small mb-0">{{ $fase === 'candidature' ? 'L\'elenco segue le anagrafiche fino all\'apertura del voto.' : '' }}</p>
    </x-scheda>@endif
    @if ($modificabile)
        @if ($e->conSeggio())<x-modale id="modale-elettore" titolo="Aggiungi elettore" :azione="route('elezioni.elettori.aggiungi', $c)" salva="Aggiungi"><p class="col-12">Per chi ha diritto al voto ma non è nel registro, per esempio un collaboratore scolastico. Voterà a scuola con un codice. Elenco: {{ $c->nome }}.</p><x-campo nome="nome" etichetta="Cognome e nome" maxlength="150" col="col-12" required /><x-campo nome="codice_fiscale" etichetta="Codice fiscale" maxlength="16" col="col-12" aiuto="Serve per trovare la persona con la tessera sanitaria." /><x-campo nome="nota" etichetta="Nota" maxlength="150" col="col-12" /></x-modale>
        <x-modale id="modale-seggio" titolo="Impostazioni del seggio" :azione="route('elezioni.seggio.opzioni', $e)" metodo="put" :apri="$fase === 'voto' && $e->seggio === null && ! session('codice_voto')">
            <x-scelta nome="codice" etichetta="Codice per votare" :opzioni="config('elezioni.codici')" :valore="$seggio['codice']" col="col-12" :aiuto="'Quello a voce vale '.config('elezioni.minuti_codice_a_voce').' minuti, perché è più facile da indovinare.'" />
            <x-campo nome="carta" etichetta="Larghezza della carta, in millimetri" tipo="number" min="40" max="210" :valore="$seggio['carta']" col="col-12" aiuto="Le stampanti termiche usano di solito 58 o 80." required />
            <x-spunta nome="stampa" etichetta="Apri subito la stampa quando preparo un codice" :valore="$seggio['stampa']" col="col-12" />
        </x-modale>
        @if ($e->chiede_documento)<x-modale id="modale-documento" titolo="Documento di identità" :azione="route('elezioni.elettori', $e)" salva="Prepara il codice">
            <p class="col-12">Documento di chi vota. <span data-testo="elenco"></span></p>
            <x-scelta nome="documento_tipo" etichetta="Tipo di documento" :opzioni="config('elezioni.documenti')" vuoto="Scegli" col="col-12" data-documento required />
            <div class="col-12" data-altro-documento><div class="row"><x-campo nome="documento_altro" etichetta="Quale documento" maxlength="100" col="col-12" aiuto="Esempio: passaporto." /></div></div>
            <x-campo nome="documento_numero" etichetta="Numero" maxlength="30" col="col-12" autocomplete="off" autocapitalize="characters" spellcheck="false" required />
        </x-modale>@endif
        @endif
        <x-modale id="modale-escludi" titolo="Togli" :azione="route('elezioni.elettori', $e)" salva="Togli dall'elenco"><x-campo nome="motivo" etichetta="Perché non può votare" maxlength="200" col="col-12" required /></x-modale>
    @endif
</x-layout>
