@use('App\Models\Inventario\Ricognizione')
@use('App\Models\Inventario\Rilievo')
@use('App\Models\Magazzino\Bene')
@use('App\Services\Magazzino')
<x-layout :titolo="Ricognizione::TIPI[$x->tipo]" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index'), 'Ricognizioni' => route('magazzino.inventario.ricognizioni.index')]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.ricognizioni.verbale', $x) }}">{{ $x->chiusa_il ? 'Verbale' : 'Bozza del verbale' }}</a>
        @can('tiene-inventario')
            @if (($conta['mancante'] ?? 0) + ($conta['inservibile'] ?? 0))<a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.nuovo', ['ricognizione' => $x->id]) }}">Prepara il discarico</a>@endif
            @if ($x->chiusa_il && modulo('protocollo') && $x->protocolli->isEmpty())<x-azione :url="route('magazzino.inventario.ricognizioni.protocolla', $x)" classe="btn btn-outline-primary btn-sm">Protocolla</x-azione>@endif
        @endcan
        @if ($scrive)<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-testata">Commissione e note</button> <button type="button" class="btn btn-primary btn-sm" data-modale="#modale-trovato">Bene non in elenco</button>@endif
    </x-slot:azioni>
    <p>Iniziata il @giorno($x->dal)@if ($x->chiusa_il), chiusa il @giorno($x->chiusa_il)@endif. <strong>{{ $fatti }} su {{ $totale }}</strong> controllati: {{ collect(Rilievo::ESITI)->filter(fn ($n, $k) => $conta[$k] ?? 0)->map(fn ($n, $k) => mb_strtolower($n).' '.$conta[$k])->join(', ') ?: 'nessuno' }}. @include('protocollo.inriga', ['di' => $x])</p>
    <progress class="w-100" max="{{ max(1, $totale) }}" value="{{ $fatti }}" aria-label="Beni controllati">{{ $fatti }} su {{ $totale }}</progress>
    @if ($ritardo)<div class="alert alert-warning">Sono passati {{ $ritardo }} giorni dalla cessazione: il passaggio di consegne va concluso entro 60.</div>@endif

    <form class="row align-items-end" role="search"><x-campo nome="q" etichetta="Codice letto, numero o nome" :valore="request('q')" col="col-md-4" autofocus autocomplete="off" /><x-scelta nome="aula" etichetta="Aula" :opzioni="$aule" :valore="request('aula')" vuoto="Tutte" col="col-md-3" data-invia /><x-scelta nome="mostra" etichetta="Mostra" :opzioni="['da' => 'Da controllare'] + Rilievo::ESITI" :valore="request('mostra')" vuoto="Tutti" col="col-md-3" data-invia /><div class="col-md-2 mb-4"><button class="btn btn-primary btn-sm">Cerca</button></div></form>
    @if ($scrive && request('aula'))<p><x-azione :url="route('magazzino.inventario.ricognizioni.trovati', $x)" :dati="['aula_id' => request('aula')]" conferma="Segnare come trovati tutti i beni ancora da controllare di questa aula?" classe="btn btn-outline-primary btn-sm">Segna tutti come trovati in questa aula</x-azione></p>@endif

    <ul class="inv-rilievi">
        @forelse ($rilievi as $r)
            <li id="r{{ $r->id }}">
                <div><strong>@if ($r->bene?->numero_inventario)Inv. {{ $r->bene->numero_inventario }} - @endif{{ $r->descrizione }}</strong>
                    <small class="d-block text-secondary">{{ implode(' - ', array_filter([$r->bene?->registro?->nome, $r->bene?->codice, $r->aula?->nome, $r->stato ? Bene::STATI[$r->stato] : null])) }}</small>
                    @if ($r->esito)<span class="stato">{{ Rilievo::ESITI[$r->esito] }}</span>@endif @if (! $scrive && $r->note) <small>{{ $r->note }}</small>@endif @if (! $scrive && $r->valore_nuovo !== null) <small>Nuovo valore {{ Magazzino::euro($r->valore_nuovo) }}</small>@endif</div>
                @if ($scrive)
                    <form method="post" action="{{ route('magazzino.inventario.ricognizioni.rileva', [$x, $r]) }}">@csrf<button class="visually-hidden" tabindex="-1">Salva</button>
                        @if ($r->esito !== 'non_iscritto')<div class="inv-esiti">@foreach (['trovato' => 'Trovato', 'mancante' => 'Mancante', 'inservibile' => 'Inservibile'] as $k => $n)<button class="btn btn-sm {{ $r->esito === $k ? 'btn-primary' : 'btn-outline-primary' }}" name="esito" value="{{ $k }}" aria-pressed="{{ $r->esito === $k ? 'true' : 'false' }}">{{ $n }}</button>@endforeach</div>@endif
                        @if ($x->tipo === 'rinnovo' && ! $r->bene?->registro?->concedente && ($r->bene || $r->esito !== 'non_iscritto'))<div class="row align-items-end mt-3"><x-campo nome="valore_nuovo" etichetta="Nuovo valore (€)" tipo="number" min="0" step="0.01" :valore="$r->valore_nuovo" col="col-7 col-md-4" :aiuto="'Ora '.Magazzino::euro($r->valore_prima)" /><div class="col-5 col-md-3 mb-4"><button class="btn btn-outline-primary btn-sm">Salva il valore</button></div></div>@endif
                        <details class="mt-2"><summary>Stato, aula e note</summary><div class="row mt-3"><x-scelta nome="stato" etichetta="Stato" :opzioni="Bene::STATI" :valore="$r->stato" vuoto="Non indicato" col="col-md-4" /><x-scelta nome="aula_id" etichetta="Dove si trova" :opzioni="$aule" :valore="$r->aula_id" vuoto="Nessuna aula" col="col-md-4" /><x-campo nome="note" etichetta="Note" :valore="$r->note" maxlength="300" col="col-md-4" /><div class="col-12"><button class="btn btn-outline-primary btn-sm">Salva</button></div></div></details>
                    </form>
                    @if ($r->esito === 'non_iscritto' && ! $r->bene_id)<p class="mt-2 mb-0"><a class="btn btn-primary btn-sm" href="{{ route('magazzino.inventario.iscrivi', ['rilievo' => $r->id]) }}">Iscrivi</a> <x-azione :url="route('magazzino.inventario.ricognizioni.togli', [$x, $r])" metodo="delete" conferma="Togliere dall'elenco?" classe="btn btn-link btn-xs">Togli</x-azione></p>@endif
                @endif
            </li>
        @empty
            <li>Nessun bene.</li>
        @endforelse
    </ul>{{ $rilievi->links('pagine') }}

    @if ($scrive)
        <x-scheda titolo="Chiusura">
            <div class="d-flex flex-wrap gap-2 mb-3"><x-azione :url="route('magazzino.inventario.ricognizioni.aggiungi', $x)" classe="btn btn-outline-primary btn-sm">Aggiungi i beni iscritti dopo l'inizio</x-azione>@if ($x->tipo === 'rinnovo')<x-azione :url="route('magazzino.inventario.ricognizioni.calcola', $x)" classe="btn btn-outline-primary btn-sm">Calcola i valori mancanti</x-azione>@endif</div>
            @if ($manca)<div class="alert alert-warning"><strong>Prima di chiudere manca</strong><ul class="mb-0">@foreach ($manca as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
            @if ($x->tipo === 'rinnovo')<div class="alert alert-info">Con il rinnovo si chiudono gli inventari della scuola e se ne aprono di nuovi: <strong>i numeri d'inventario cambiano e le etichette vanno ristampate</strong>.</div>@endif
            <form method="post" action="{{ route('magazzino.inventario.ricognizioni.chiudi', $x) }}" data-conferma="{{ $x->tipo === 'rinnovo' ? 'Rinnovare gli inventari? I numeri cambiano e non si torna indietro.' : 'Chiudere la ricognizione? Dopo non si modifica più.' }}">@csrf
                <div class="row align-items-end"><x-campo nome="data" etichetta="Data di chiusura" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required col="col-md-4" /><x-spunta nome="conferma" etichetta="Il controllo è finito" col="col-md-8" required />@if ($x->tipo === 'rinnovo')<x-spunta nome="conferma_numeri" etichetta="So che i numeri cambiano e le etichette vanno ristampate" col="col-12" required />@endif</div>
                <button class="btn btn-primary btn-sm" @disabled($manca)>{{ $x->tipo === 'rinnovo' ? 'Chiudi e rinnova gli inventari' : 'Chiudi la ricognizione' }}</button></form>
        </x-scheda>
        <x-modale id="modale-testata" titolo="Commissione e note" :azione="route('magazzino.inventario.ricognizioni.update', $x)" metodo="put" larga>
            @if ($x->tipo === 'consegne')
                @foreach (Ricognizione::INTERVENUTI as $k => $nome)<x-campo :nome="'intervenuti['.$k.']'" :etichetta="$nome" :valore="$x->intervenuti[$k] ?? null" maxlength="150" />@endforeach
                <x-campo nome="cessazione_il" etichetta="Il DSGA lascia l'ufficio il" tipo="date" :valore="$x->cessazione_il" :max="today()->format('Y-m-d')" />
            @else
                <x-campo nome="nomina" etichetta="Atto di nomina" :valore="$x->nomina" maxlength="200" col="col-12" /><x-area nome="commissione" etichetta="Commissione: un nome per riga, almeno tre" :valore="implode(PHP_EOL, $x->commissione ?? [])" />
            @endif
            <x-area nome="note" etichetta="Note per il verbale" :valore="$x->note" maxlength="2000" />
        </x-modale>
        <x-modale id="modale-trovato" titolo="Bene trovato e non in elenco" :azione="route('magazzino.inventario.ricognizioni.non-iscritto', $x)" salva="Aggiungi"><x-campo nome="descrizione" etichetta="Che cos'è" maxlength="300" required col="col-12" /><x-scelta nome="aula_id" etichetta="Dove si trova" :opzioni="$aule" :valore="request('aula')" vuoto="Nessuna aula" /><x-scelta nome="stato" etichetta="Stato" :opzioni="Bene::STATI" valore="buono" /><x-campo nome="note" etichetta="Note" maxlength="300" col="col-12" /></x-modale>
    @endif
</x-layout>
