<x-layout :titolo="$i->host" :percorso="$m ? ['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m), 'Importa' => $rotta('')] : ['Sito web' => route('gestione-sito.index'), 'Importa il vecchio sito' => $rotta('')]">
    @include($m ? 'minisiti.gestione.nav' : 'sito.gestione.nav')
    <p class="text-secondary">{{ $fonte }} · {{ $i::STATI[$i->stato] }}</p>
    @if ($i->messaggio)<div class="alert alert-warning" role="status">{{ $i->messaggio }}</div>@endif

    @if ($i->inCorso())
        <x-scheda :titolo="$i::STATI[$i->stato]"><div data-importazione="{{ $rotta('avanza', $i) }}" data-token="{{ csrf_token() }}">
            <progress class="w-100" max="{{ max(1, $conteggi['totale']) }}" @if ($i->stato === 'copia') value="{{ $conteggi['fatte'] }}" @endif aria-label="Avanzamento"></progress>
            <p class="mb-1 mt-2" data-stato role="status">{{ $i->stato === 'analisi' ? $conteggi['trovate'].' contenuti trovati finora' : $conteggi['fatte'].' di '.$conteggi['totale'] }}</p>
            <p class="small text-secondary">Puoi chiudere questa pagina: se le operazioni automatiche del registro sono attive il lavoro prosegue, altrimenti riprende quando la riapri. Un sito grande può richiedere più di mezz'ora.</p>
        </div>
        <x-azione :url="$rotta('ferma', $i)" classe="btn btn-outline-primary btn-sm" conferma="Fermare qui? Quello che è già stato copiato resta.">Ferma</x-azione></x-scheda>
    @else
        @if ($tipi->isEmpty())
            <x-scheda titolo="Nessun contenuto trovato"><p>Il sito non mostra pagine che si possano copiare.</p></x-scheda>
        @else
        <x-scheda :titolo="$i->stato === 'finita' ? 'Copia finita' : 'Che cosa copiare'">
            @if ($i->stato === 'finita')<p>{{ $tipi->sum('fatte') }} contenuti copiati{{ $conteggi['errori'] ? ', '.$conteggi['errori'].' non riusciti' : '' }}. Puoi copiare anche quelli rimasti fuori o ritentare quelli non riusciti: ciò che c'è già non si ripete.</p>@endif
            <form method="post" action="{{ $rotta('avvia', $i) }}">@csrf
                <fieldset class="mb-3"><legend class="h6">Contenuti trovati</legend><div class="row">
                    @foreach ($tipi as $k => $t)<x-spunta nome="tipi[]" :val="$k" :etichetta="($tipiDi[$k] ?? $k).' ('.$t->n.')'" :valore="in_array($k, old('tipi', $i->scelte['tipi'] ?? $tipi->keys()->reject(fn ($x) => $x === 'documento')->all()), true)" col="col-sm-6 col-lg-4" :aiuto="$t->fatte ? $t->fatte.' già copiati' : null" />@endforeach
                </div></fieldset>
                <div class="row">
                    <x-campo nome="dal" :etichetta="$m ? $tipiDi['notizia'].' solo dal' : 'Notizie ed eventi solo dal'" tipo="date" :valore="$i->scelte['dal'] ?? null" aiuto="Vuoto: tutti. Le pagine si copiano sempre." />
                    <x-scelta nome="stato" etichetta="Dopo la copia" :opzioni="['bozza' => 'Restano bozze, da controllare', 'pubblicato' => 'Si pubblicano subito']" :valore="$i->scelte['stato'] ?? 'bozza'" />
                </div>
                @if ($m?->giornalino())<x-spunta nome="rubriche" etichetta="Crea le rubriche che mancano" :valore="(bool) old('rubriche', $i->scelte['rubriche'] ?? true)" col="col-12" aiuto="Prendono il nome dalle categorie dell'altro sito, al massimo 15 in tutto. Senza spunta si usano solo quelle che ci sono già." />@endif
                <button class="btn btn-primary">{{ $i->stato === 'finita' ? 'Copia ciò che manca' : 'Inizia la copia' }}</button>
            </form>
        </x-scheda>
        @endif
        @if ($esempi->isNotEmpty())
            <x-scheda titolo="Alcuni contenuti trovati"><x-tabella :colonne="['Titolo', 'Tipo', 'Data']">
                @foreach ($esempi as $v)<tr><td><a href="{{ $v->url }}" target="_blank" rel="noopener noreferrer">{{ $v->titolo }}</a></td><td>{{ $m ? ($v->tipo === 'pagina' ? 'Pagina' : ($m->giornalino() ? 'Articolo' : 'Notizia')) : config("sito.tipi.{$v->tipo}.nome") }}</td><td class="text-nowrap">{{ $v->data?->format('d/m/Y') }}</td></tr>@endforeach
            </x-tabella></x-scheda>
        @endif
        @if ($avvisi->total())
            <x-scheda titolo="Da controllare"><p>Qui qualcosa non è stato copiato: aprili e sistemali a mano.</p><x-tabella :colonne="['Contenuto', 'Che cosa manca']">
                @foreach ($avvisi as $v)<tr><td>@if ($c = $v->nuovo())<a href="{{ $m ? route('gestione-minisiti.contenuti.modifica', [$m, $c]) : route('gestione-sito.contenuti.modifica', $c) }}">{{ $c->titolo }}</a>@else{{ $v->titolo }}@endif<br><small><a href="{{ $v->url }}" target="_blank" rel="noopener noreferrer">Vedi nell'altro sito</a></small></td><td>{{ $v->nota }}</td></tr>@endforeach
            </x-tabella>{{ $avvisi->links() }}</x-scheda>
        @endif
        <div class="d-flex flex-wrap gap-2">
            @if ($i->stato === 'finita' && $tipi->sum('fatte'))
                <a class="btn btn-outline-primary btn-sm" href="{{ $m ? route('gestione-minisiti.show', $m) : route('gestione-sito.contenuti') }}">Apri i contenuti</a>
                <x-azione :url="$rotta('pubblica', $i)" classe="btn btn-outline-primary btn-sm" conferma="Pubblicare tutte le bozze di questa importazione? {{ $m ? 'Si vedranno quando il minisito è in linea.' : 'Saranno visibili a chiunque.' }}">Pubblica tutte le bozze</x-azione>
            @endif
            <x-azione :url="$rotta('cerca', $i)" classe="btn btn-outline-primary btn-sm">{{ $i->messaggio ? 'Riprendi la ricerca' : 'Cerca di nuovo' }}</x-azione>
            <x-azione :url="$rotta('elimina', $i)" metodo="delete" classe="btn btn-outline-danger btn-sm" conferma="Annullare l'importazione? I contenuti copiati si eliminano per sempre, tranne quelli che avete modificato.">Annulla l'importazione</x-azione>
        </div>
    @endif
</x-layout>
