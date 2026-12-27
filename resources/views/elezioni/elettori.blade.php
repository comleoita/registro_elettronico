@php($modificabile = in_array($fase, ['candidature', 'voto'], true))
<x-layout titolo="Elettori" :percorso="['Elezioni' => route('elezioni.index'), $e->titolo => route('elezioni.show', $e)]">
    <x-slot:azioni>@if ($modificabile && $e->conSeggio())<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-seggio">Impostazioni del seggio</button> <button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-elettore">Aggiungi elettore</button>@endif </x-slot:azioni>
    @if ($codice = session('codice_voto'))<div class="alert alert-info"><p class="mb-1">Codice per <strong>{{ $codice[0] }}</strong>, si vede solo adesso:</p><p class="codice-voto">{{ $codice[1] }}</p><p><button type="button" class="btn btn-primary btn-sm" data-stampa-tagliando="#tagliando">Stampa</button> @if ($codice[2]['scade'])<span class="ms-2">Vale fino alle {{ $codice[2]['scade'] }}.</span>@endif</p><p class="mb-0">Si vota da un computer della scuola alla pagina <a href="{{ route('elezioni.seggio') }}">{{ route('elezioni.seggio') }}</a>, dopo aver controllato il documento.</p></div>
        <template id="tagliando" data-carta="{{ $seggio['carta'] }}" @if ($seggio['stampa']) data-subito @endif><h1>ELEZIONI <span>del {{ $codice[2]['data'] }}</span></h1><p class="votazione">{{ $codice[2]['votazione'] }}</p><p>{{ $codice[0] }}</p><p>{{ $codice[2]['ruolo'] }}</p><p class="codice"><span>{{ $codice[1] }}</span></p><p><em>Inserisci questo codice nell'urna</em></p></template>
    @endif
    <x-scheda>
        <form method="get" class="row align-items-end"><x-scelta nome="elenco" etichetta="Elenco" :opzioni="$e->collegi->mapWithKeys(fn ($x) => [$x->id => $x->nome])" :valore="$c->id" col="col-md-5" data-invia /><x-campo nome="q" etichetta="Nome" :valore="$q" col="col-md-5" /><div class="col-md-2 mb-4"><button class="btn btn-outline-primary w-100">Cerca</button></div></form>
        <x-tabella :colonne="array_filter(['Elettore', '', $mostraVoto ? 'Voto' : null, $modificabile ? 'Azioni' : null], fn ($x) => $x !== null)" vuoto="Nessun elettore.">@foreach ($elettori as $x)<tr>
            <td>@if ($x->escluso)<s>{{ $x->nome }}</s><br><small>Non vota: {{ $x->escluso }}</small>@elseif ($x->ha_votato)<em>{{ $x->nome }}</em>@else{{ $x->nome }}@endif</td>
            <td><small>{{ $x->nota }}@if (! $x->user_id && ! $x->escluso) <span class="stato stato-in_firma">Senza credenziali</span>@endif</small></td>
            @if ($mostraVoto)<td>{{ $x->ha_votato ? 'Ha votato' : 'Non ha votato' }}</td>@endif
            @if ($modificabile)<td>@if ($x->ha_votato)<button type="button" class="btn btn-secondary btn-xs" disabled>Ha già votato</button>
                @elseif ($fase === 'voto' && ! $x->escluso && $e->conSeggio())<x-azione :url="route('elezioni.elettori.codice', $x)" conferma="Preparare un codice per far votare {{ $x->nome }} a scuola?" classe="btn btn-outline-primary btn-xs">Codice</x-azione>
                @elseif ($fase === 'candidature' && $x->escluso)<x-azione :url="route('elezioni.elettori.escludi', $x)" :dati="['riammetti' => 1]" classe="btn btn-outline-primary btn-xs">Riammetti</x-azione>
                @elseif ($fase === 'candidature')<button type="button" class="btn btn-link btn-xs" data-modale="#modale-escludi" data-dati="{{ json_encode(['azione' => route('elezioni.elettori.escludi', $x), 'titolo' => $x->nome]) }}">Togli</button>@endif</td>@endif
        </tr>@endforeach</x-tabella>
        {{ $elettori->links() }}
        <p class="small mb-0">{{ $fase === 'candidature' ? 'L\'elenco segue le anagrafiche fino all\'apertura del voto.' : '' }}</p>
    </x-scheda>
    @if ($modificabile)
        @if ($e->conSeggio())<x-modale id="modale-elettore" titolo="Aggiungi elettore" :azione="route('elezioni.elettori.aggiungi', $c)" salva="Aggiungi"><p class="col-12">Per chi ha diritto al voto ma non è nel registro, per esempio un collaboratore scolastico. Voterà a scuola con un codice. Elenco: {{ $c->nome }}.</p><x-campo nome="nome" etichetta="Cognome e nome" maxlength="150" col="col-12" required /><x-campo nome="nota" etichetta="Nota" maxlength="150" col="col-12" /></x-modale>
        <x-modale id="modale-seggio" titolo="Impostazioni del seggio" :azione="route('elezioni.seggio.opzioni', $e)" metodo="put" :apri="$fase === 'voto' && $e->seggio === null && ! session('codice_voto')">
            <x-scelta nome="codice" etichetta="Codice per votare" :opzioni="config('elezioni.codici')" :valore="$seggio['codice']" col="col-12" :aiuto="'Quello a voce vale '.config('elezioni.minuti_codice_a_voce').' minuti, perché è più facile da indovinare.'" />
            <x-campo nome="carta" etichetta="Larghezza della carta, in millimetri" tipo="number" min="40" max="210" :valore="$seggio['carta']" col="col-12" aiuto="Le stampanti termiche usano di solito 58 o 80." required />
            <x-spunta nome="stampa" etichetta="Apri subito la stampa quando preparo un codice" :valore="$seggio['stampa']" col="col-12" />
        </x-modale>@endif
        <x-modale id="modale-escludi" titolo="Togli" :azione="route('elezioni.elettori', $e)" salva="Togli dall'elenco"><x-campo nome="motivo" etichetta="Perché non può votare" maxlength="200" col="col-12" required /></x-modale>
    @endif
</x-layout>
