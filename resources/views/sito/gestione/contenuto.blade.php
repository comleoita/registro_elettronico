@php
    $t = $c->tipo();
    $chiuso = $c->trashed();
    $ora = fn ($d) => $d?->format('Y-m-d\TH:i');
    $orario = fn ($d) => $d && $d->format('H:i') !== '00:00' ? $d->format('H:i') : null;
@endphp
<x-layout :titolo="$c->exists ? $c->titolo : $t['articolo']" :percorso="$tutto ? ['Sito web' => route('gestione-sito.index'), $t['plurale'] => route('gestione-sito.contenuti', ['tipo' => $c->tipo])] : ['Le tue pagine' => route('gestione-sito.contenuti')]">
    <x-slot:azioni>
        @if ($c->exists && ! $c->trashed())<a class="btn btn-outline-primary btn-sm" href="{{ $c->url }}">{{ $c->inLinea() ? 'Vedi sul sito' : 'Anteprima' }}</a>
            @if ($c->tipo === 'pagina')<a class="btn btn-outline-primary btn-sm" href="{{ route('gestione-sito.contenuti.nuovo', ['pagina', 'genitore' => $c->id]) }}">Aggiungi sottopagina</a> @if ($tutto)<a class="btn btn-outline-primary btn-sm" href="{{ route('gestione-sito.aree', $c) }}">Riquadri</a>@endif @endif
        @endif
    </x-slot:azioni>
    @include('sito.gestione.nav')
    @if ($c->trashed())<div class="alert alert-warning">Il contenuto è nel cestino. <x-azione :url="route('gestione-sito.contenuti.ripristina', $c)">Ripristina</x-azione></div>@endif
    @if ($c->exists && $c->stato === 'pubblicato' && ($m = $c->mancanti()))<div class="alert alert-info">Il modello ministeriale chiede anche: {{ mb_strtolower(implode(', ', $m)) }}.</div>@endif
    <form method="post" enctype="multipart/form-data" action="{{ $c->exists ? route('gestione-sito.contenuti.aggiorna', $c) : route('gestione-sito.contenuti.crea', $c->tipo) }}" data-modulo-sito>
        @csrf @if ($c->exists) @method('put') @endif
        <fieldset @disabled($chiuso)><div class="row">
            <div class="col-lg-8">
                <x-scheda><div class="row">
                    <x-campo nome="titolo" :etichetta="$t['titolo'] ?? 'Titolo'" :valore="$c->titolo" col="col-12" maxlength="200" required />
                    <x-area nome="sommario" etichetta="Descrizione breve" :valore="$c->sommario" righe="2" maxlength="400" aiuto="Una o due frasi: compare negli elenchi e nella ricerca." />
                    @if (! empty($t['periodo']))
                        <x-campo nome="inizio_giorno" etichetta="{{ $c->tipo === 'evento' ? 'Quando' : 'Dal' }}" tipo="date" :valore="$c->inizio" col="col-6 col-md-3" :required="$c->tipo === 'evento'" />
                        <x-campo nome="inizio_ora" etichetta="Dalle" tipo="time" :valore="$orario($c->inizio)" col="col-6 col-md-3" />
                        <x-campo nome="fine_giorno" etichetta="Fino al" tipo="date" :valore="$c->fine" col="col-6 col-md-3" />
                        <x-campo nome="fine_ora" etichetta="Alle" tipo="time" :valore="$orario($c->fine)" col="col-6 col-md-3" />
                        @if ($c->tipo === 'evento')<fieldset class="col-12 mb-4"><legend class="small">Se dura più giorni, solo di</legend><div class="d-flex flex-wrap gap-3">@foreach (config('registro.giorni') + [7 => 'Domenica'] as $n => $g)<x-spunta nome="giorni[]" :etichetta="$g" :val="$n" :valore="in_array($n, array_map('intval', (array) old('giorni', $c->dato('giorni'))), true)" col="" />@endforeach</div></fieldset>@endif
                    @endif
                    <x-area nome="testo" :etichetta="$t['testo']" :valore="$c->testo" righe="14" data-editor="sito" :data-elenchi="url('gestione-sito/elenchi')" :data-carica="route('gestione-sito.immagini')" :data-raccolta="route('gestione-sito.scegli')" />
                </div></x-scheda>
                @if ($t['campi'])
                    <x-scheda titolo="Altre informazioni"><div class="row">
                        @foreach ($t['campi'] as $k => $f)
                            @php($et = $f['nome'].($f['serve'] ? ' (richiesto dal modello)' : ''))
                            @switch($f['tipo'])
                                @case('editor')<x-area :nome="'dati['.$k.']'" :etichetta="$et" :valore="$c->dato($k)" :aiuto="$f['aiuto']" data-editor="breve" :data-carica="route('gestione-sito.immagini')" :data-raccolta="route('gestione-sito.scegli')" />@break
                                @case('scelta')<x-scelta :nome="'dati['.$k.']'" :etichetta="$et" :opzioni="array_combine($f['opzioni'], $f['opzioni'])" :valore="$c->dato($k)" vuoto="Non indicato" />@break
                                @case('indirizzo')<x-scelta :nome="'dati['.$k.']'" :etichetta="$et" :opzioni="$indirizzi" :valore="$c->dato($k)" vuoto="Non mostrare" aiuto="Materie e ore arrivano dal registro." />@break
                                @case('contenuto')<x-scelta :nome="'dati['.$k.']'" :etichetta="$et" :opzioni="$legami[$f['con']]" :valore="$c->dato($k)" vuoto="Non indicato" />@break
                                @case('contenuti')<x-scelta :nome="'dati['.$k.'][]'" :etichetta="$et" :opzioni="$legami[$f['con']]" :valore="$c->dato($k)" multiple size="5" aiuto="Tieni premuto Ctrl per sceglierne più di una." />@break
                                @default<x-campo :nome="'dati['.$k.']'" :etichetta="$et" :tipo="['email' => 'email', 'date' => 'date', 'numero' => 'number'][$f['tipo']] ?? 'text'" :valore="$c->dato($k)" :aiuto="$f['aiuto']" />
                            @endswitch
                        @endforeach
                    </div></x-scheda>
                @endif
                <x-scheda titolo="Allegati e foto">
                    @foreach (['allegati' => ['Allegati', 'Descrizione'], 'galleria' => ['Galleria di foto', 'Che cosa mostra']] as $rel => [$nome, $et])
                        @if ($c->exists && $c->$rel->isNotEmpty())
                            <h3 class="h6">{{ $nome }}</h3>
                            <ul class="file-sito">@foreach ($c->$rel as $f)<li>@if ($f->immagine())<img src="{{ $f->miniatura }}" alt="" loading="lazy">@endif<div class="flex-grow-1"><label class="small" for="f{{ $f->id }}">{{ $et }} di <a href="{{ $f->indirizzo }}">{{ $f->nome }}</a> ({{ $f->peso }})</label><input class="form-control form-control-sm" id="f{{ $f->id }}" name="nomi[{{ $f->id }}]" value="{{ old("nomi.{$f->id}", $f->descrizione) }}" maxlength="250"></div><button class="btn btn-outline-danger btn-xs" form="togli-{{ $f->id }}">Elimina</button></li>@endforeach</ul>
                        @endif
                    @endforeach
                    <div class="row">
                        <x-campo nome="allegati[]" etichetta="Aggiungi allegati" tipo="file" multiple aiuto="Preferisci PDF accessibili, cioè creati dal programma di scrittura e non scansionati. Massimo 20 MB ciascuno." />
                        <x-campo nome="galleria[]" etichetta="Aggiungi foto" tipo="file" multiple accept="image/*" aiuto="Se si riconoscono studenti serve il consenso." />
                    </div>
                </x-scheda>
            </div>
            <div class="col-lg-4">
                <x-scheda titolo="Pubblicazione"><div class="row">
                    @if ($c->exists)<p class="col-12">Stato: <strong>{{ $c->scaduto() ? 'Scaduto' : config('sito.stati')[$c->stato] }}</strong></p>@endif
                    @if ($c->tipo === 'pagina')<x-scelta nome="genitore_id" etichetta="Sta dentro" :opzioni="$genitori" :valore="$c->genitore_id" :vuoto="$tutto || $genitori->isEmpty() ? 'Nessuna pagina' : null" col="col-12" />@endif
                    @if ($t['categorie'])<x-scelta nome="categoria" etichetta="Categoria" :opzioni="array_combine($t['categorie'], $t['categorie'])" :valore="$c->categoria" vuoto="Nessuna" col="col-12" />@endif
                    @if (empty($t['pubblico']))<x-scelta nome="visibilita" etichetta="Chi può leggere" :opzioni="config('sito.visibilita')" :valore="$c->visibilita" col="col-12" />@endif
                    <x-campo nome="argomenti" etichetta="Argomenti" :valore="$c->exists ? $c->argomenti->pluck('nome')->join(', ') : ''" col="col-12" aiuto="Separati da virgola, per esempio: orientamento, sport." list="argomenti-usati" autocomplete="off" />
                    <datalist id="argomenti-usati">@foreach ($argomenti as $a)<option value="{{ $a }}">@endforeach</datalist>
                    @if ($tutto)
                        @if ($c->tipo === 'documento' && auth()->user()->gestisceProtocollo())<p class="col-12 small">Gli atti per l'Albo online e per Amministrazione trasparente si pubblicano dal <a href="{{ route('protocollo.pubblicazioni') }}">protocollo</a>.</p>@endif
                        <x-campo nome="dal" etichetta="Visibile dal" tipo="datetime-local" :valore="$ora($c->dal)" col="col-12" aiuto="Vuoto: subito." />
                        <x-campo nome="al" etichetta="Visibile fino al" tipo="datetime-local" :valore="$ora($c->al)" col="col-12" aiuto="Vuoto: senza scadenza." />
                        <x-spunta nome="in_evidenza" etichetta="In evidenza" :valore="old('in_evidenza', $c->in_evidenza)" col="col-12 mb-4" />
                        @if (in_array($c->tipo, ['servizio', 'percorso', 'luogo', 'struttura', 'persona', 'pagina'], true))<x-campo nome="ordine" etichetta="Posizione negli elenchi" tipo="number" min="0" :valore="$c->ordine ?? 0" col="col-12" aiuto="I numeri più bassi vengono prima." />@endif
                    @endif
                    <div class="col-12 d-grid gap-2">
                        <button class="btn btn-primary" name="azione" value="pubblica">{{ $c->stato === 'pubblicato' ? 'Salva e aggiorna il sito' : ($tutto ? 'Pubblica' : 'Invia per la pubblicazione') }}</button>
                        @if ($c->stato !== 'pubblicato')<button class="btn btn-outline-primary" name="azione" value="bozza">Salva la bozza</button>@endif
                    </div>
                </div></x-scheda>
                <x-scheda titolo="Immagine di copertina"><div class="row">
                    <x-scegli-immagine nome="copertina_id" etichetta="Dalla raccolta" :valore="$c->copertina_id" :da="route('gestione-sito.scegli')" />
                    <x-campo nome="copertina" etichetta="Oppure carica" tipo="file" accept="image/*" col="col-12" />
                    <x-campo nome="copertina_testo" etichetta="Che cosa mostra" col="col-12" aiuto="Lo legge chi non può vedere l'immagine." />
                </div></x-scheda>
            </div>
        </div></fieldset>
    </form>
    @if ($c->exists)
        @foreach ($c->allegati->concat($c->galleria) as $f)<form method="post" id="togli-{{ $f->id }}" action="{{ route('gestione-sito.allegati.elimina', $f) }}" data-conferma="Eliminare {{ $f->nome }}?">@csrf @method('delete')</form>@endforeach
        @if (! $chiuso)
            <div class="d-flex flex-wrap gap-2 mb-4">
                @if ($tutto && $c->stato === 'pubblicato')<x-azione :url="route('gestione-sito.contenuti.stato', $c)" :dati="['stato' => 'bozza']" conferma="Togliere il contenuto dal sito? Resta come bozza." classe="btn btn-outline-primary btn-sm">Togli dal sito</x-azione>@endif
                @if ($tutto || $c->stato !== 'pubblicato')<x-azione :url="route('gestione-sito.contenuti.elimina', $c)" metodo="delete" conferma="Spostare il contenuto nel cestino?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>@endif
            </div>
        @endif
        @if ($personale->isNotEmpty())
            <details class="scheda pannello"><summary>Affida questa pagina ad altre persone{{ $c->curatori->isNotEmpty() ? ' ('.$c->curatori->count().')' : '' }}</summary>
                <form method="post" class="row mt-3" action="{{ route('gestione-sito.contenuti.curatori', $c) }}">@csrf @method('put')
                    <x-scelta nome="curatori[]" etichetta="Docenti e segretari" :opzioni="$personale" :valore="$c->curatori->modelKeys()" multiple size="8" col="col-12" aiuto="Modificano questa pagina e ne propongono altre al suo interno, senza il permesso Web. Tieni premuto Ctrl per sceglierne più di uno." />
                    <div class="col-12"><button class="btn btn-primary btn-sm">Salva</button></div></form></details>
        @endif
        @if ($c->versioni->isNotEmpty())
            <details class="scheda pannello"><summary>Versioni precedenti del testo ({{ $c->versioni->count() }})</summary><ul class="da-fare mt-3">@foreach ($c->versioni->take(20) as $v)<li class="d-flex justify-content-between gap-3"><span>{{ $v->created_at->format('d/m/Y H:i') }}: {{ \Illuminate\Support\Str::limit(strip_tags($v->testo), 100) }}</span>@if (! $chiuso)<x-azione :url="route('gestione-sito.contenuti.versione', $c)" :dati="['versione' => $v->id]" conferma="Tornare a questo testo?">Ripristina</x-azione>@endif</li>@endforeach</ul></details>
        @endif
    @endif
</x-layout>
