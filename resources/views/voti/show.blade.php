@php
    $scala = \App\Support\Valutazione::scala($cattedra->classe->ordine, $cattedra->materia->tipo);
    $scelte = \App\Support\GrigliaVoti::scelte($scala);
    $tipi = config('registro.tipi_voto');
    $io = auth()->user();
    $scrive = collect($griglie)->contains('scrive', true);
    $modifica = $scrive || $io->dirigente();
@endphp
<x-layout :titolo="$cattedra->materia_gruppo.' - '.$cattedra->classe->nome" :percorso="['Voti' => route('voti.index')]">
    <x-slot:azioni><x-esporta rotta="voti.esporta" :parametri="['cattedra' => $cattedra->id]" /></x-slot:azioni>
    @if ($cattedra->civica())<p>Tutti i docenti della classe mettono voti di educazione civica e correggono i propri. Passa sopra un voto per vedere chi l'ha messo.</p>@endif
    @if ($alunni->isEmpty())<p>Nessuno studente iscritto.</p>@else
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
        <div class="griglia-cerca"><label for="filtra-studente">Filtra per studente</label><input type="search" class="form-control" id="filtra-studente" data-filtra="#griglia-voti" autocomplete="off"></div>
        @if ($scrive)<p class="small mb-0">Premi una casella vuota per un voto, il numero della colonna per tutta la classe.</p>@endif
    </div>
    <div class="table-responsive griglia-voti" tabindex="0" role="region" aria-label="Valutazioni"><table id="griglia-voti">
        <thead>
            <tr><th scope="col" rowspan="3" class="chi">Studente</th>@foreach ($griglie as ['griglia' => $gr])<th scope="colgroup" colspan="{{ $gr->totale() + 1 }}" class="periodo">{{ $gr->periodo->nome }}</th>@endforeach</tr>
            <tr>@foreach ($griglie as ['griglia' => $gr]) @foreach ($tipi as $t => $n)<th scope="colgroup" colspan="{{ $gr->colonne($t) }}" class="tipo">{{ $n }}</th>@endforeach<th scope="col" rowspan="2" class="media">Media</th>@endforeach</tr>
            <tr>@foreach ($griglie as ['griglia' => $gr, 'scrive' => $aperto, 'data' => $giorno]) @foreach ($tipi as $t => $n) @for ($c = 1; $c <= $gr->colonne($t); $c++)
                @php($p = $gr->prova($t, $c))
                @php($info = $p ? $p->data->format('d/m/Y').($p->descrizione ? ' - '.$p->descrizione : '') : null)
                <th scope="col" @class(['prima' => $c === 1, 'pari' => $c % 2 === 0])>@if ($aperto)<button type="button" data-colonna="{{ json_encode(['tipo' => $t, 'colonna' => $c, 'nome' => $n, 'data' => $p?->data->format('Y-m-d') ?? $giorno, 'descrizione' => (string) $p?->descrizione, 'peso' => $p?->peso ?? 100, 'min' => $gr->periodo->inizio->format('Y-m-d'), 'max' => $gr->periodo->fine->format('Y-m-d'), 'voti' => $alunni->mapWithKeys(fn ($a) => [$a->id => $gr->voto($a->id, $t, $c)?->testo])->filter()->all() ?: (object) []]) }}" title="{{ $info ?? 'Inserisci i voti di tutta la classe' }}"><span class="visually-hidden">{{ $n }}, colonna </span>{{ $c }}</button>@else<span title="{{ $info }}">{{ $c }}</span>@endif</th>
            @endfor @endforeach @endforeach</tr>
        </thead>
        <tbody>
        @foreach ($alunni as $a)
            <tr data-nome="{{ mb_strtolower($a->nominativo) }}"><th scope="row" class="chi"><span class="numero">{{ $loop->iteration }}</span><span>{{ $a->nominativo }}@if ($a->data_nascita)<small>{{ $a->data_nascita->format('d/m/Y') }}</small>@endif</span>@include('osservazioni.pulsante', ['alunno' => $a])</th>
            @foreach ($griglie as ['griglia' => $gr, 'scrive' => $aperto, 'data' => $giorno])
                @foreach ($tipi as $t => $n) @for ($c = 1; $c <= $gr->colonne($t); $c++)
                    @php($v = $gr->voto($a->id, $t, $c))
                    <td @class(['prima' => $c === 1, 'pari' => $c % 2 === 0])>@if ($v)
                        @php($puo = $modifica && $io->modificaVoto($v) && ($aperto || $io->dirigente()))
                        <x-voto :voto="$v" :link="$puo ? route('voti.edit', $v) : null" :dati="$puo ? $v->perModale() : null" :autore="$v->classe_id !== $cattedra->classe_id ? 'preso in '.$v->classe->nome.', '.$v->docente?->nominativo : ($cattedra->civica() ? $v->docente?->nominativo : null)" />
                    @elseif ($aperto)<button type="button" class="vuota" data-cella="{{ $a->id }}|{{ $t }}|{{ $c }}|{{ $giorno }}" aria-label="Aggiungi: {{ $a->nominativo }}, {{ $n }} {{ $c }}">+</button>@endif</td>
                @endfor @endforeach
                @php($m = $gr->media($a->id))
                <td @class(['media', 'insufficiente' => \App\Support\Valutazione::insufficiente($m, $cattedra->classe->ordine, $cattedra->materia->tipo)])>{{ $m === null ? '' : \App\Support\Valutazione::mediaTesto($m, $cattedra->classe->ordine, $cattedra->materia->tipo) }}</td>
            @endforeach</tr>
        @endforeach
        </tbody>
    </table></div>
    <details class="my-3"><summary>Legenda</summary><ul class="small mt-2 mb-0">
        <li>Verde: sufficiente. Rosso: insufficiente. Bordo tratteggiato: non fa media (peso 0 o voto recuperato).</li>
        @if (collect($griglie)->contains(fn ($x) => $x['griglia']->daAltreClassi()))<li>I voti presi in un'altra classe prima del trasferimento stanno nelle ultime colonne e contano nella media.</li>@endif
        <li>{{ collect(config('registro.codici_voto'))->map(fn ($n, $k) => "$k: ".mb_strtolower($n))->join('; ') }}.</li>
        @if ($modifica && ! $io->dirigente())<li>Un voto si può modificare entro {{ \App\Models\Voto::giorniModifica() }} giorni dall'inserimento; dopo può intervenire solo il dirigente.</li>@endif
        @foreach ($griglie as ['griglia' => $gr, 'chiuso' => $chiuso])@if ($chiuso)<li>{{ $gr->periodo->nome }}: scrutinio chiuso, i voti non si modificano.</li>@endif @endforeach
    </ul></details>
    @if ($modifica)@include('voti.modale', ['scala' => $scala])@endif
    @if ($scrive)
        <x-modale id="modale-nuovo-voto" titolo="Nuovo voto" :azione="route('voti.store', $cattedra)" salva="Conferma">
            <p class="col-12 fw-semibold" data-testo="prova"></p><input type="hidden" name="alunno_id" value="{{ old('alunno_id') }}"><input type="hidden" name="tipo" value="{{ old('tipo') }}"><input type="hidden" name="colonna" value="{{ old('colonna') }}">
            <x-scelta nome="voto" etichetta="Voto" :opzioni="$scelte" vuoto="Scegli" col="col-6" /><x-campo nome="data" etichetta="Data" tipo="date" max="{{ today()->format('Y-m-d') }}" col="col-6" required />
            <x-spunta nome="senza_voto" etichetta="Senza voto: solo un'annotazione, non fa media" :valore="old('senza_voto')" col="col-12 mb-4" />
            <x-campo nome="descrizione" etichetta="Prova o argomento" col="col-8" /><x-campo nome="peso" etichetta="Peso %" tipo="number" min="0" max="100" valore="100" col="col-4" required />
            <x-area nome="commento" etichetta="Nota per la famiglia" righe="2" /><x-area nome="nota_interna" etichetta="Nota interna" righe="2" aiuto="La vedono solo i docenti della materia, il coordinatore e la dirigenza." />
        </x-modale>
        <x-modale id="modale-colonna" titolo="Voti della classe" :azione="route('voti.store', $cattedra)" salva="Salva i voti" larga>
            <input type="hidden" name="tipo" value="{{ old('tipo') }}"><input type="hidden" name="colonna" value="{{ old('colonna') }}">
            <x-campo nome="data" etichetta="Data" tipo="date" max="{{ today()->format('Y-m-d') }}" col="col-md-4" required /><x-campo nome="descrizione" etichetta="Prova o argomento" col="col-md-5" /><x-campo nome="peso" etichetta="Peso %" tipo="number" min="0" max="100" valore="100" col="col-md-3" required aiuto="0: non fa media." />
            <div class="col-12"><table class="table table-sm align-middle voti-classe"><thead><tr><th scope="col">Studente</th><th scope="col">Voto</th><th scope="col">Nota per la famiglia</th></tr></thead><tbody>
                @foreach ($alunni as $a)<tr data-alunno="{{ $a->id }}"><td>{{ $loop->iteration }}. {{ $a->nominativo }}</td><td><select name="voti[{{ $a->id }}]" aria-label="Voto di {{ $a->nominativo }}"><option value=""></option>@foreach ($scelte as $k => $n)<option value="{{ $k }}" @selected((string) old("voti.{$a->id}") === (string) $k)>{{ isset(config('registro.codici_voto')[$k]) ? "$k - $n" : $n }}</option>@endforeach</select><strong data-gia hidden></strong></td>
                    <td><input class="form-control form-control-sm" name="commenti[{{ $a->id }}]" value="{{ old("commenti.{$a->id}") }}" maxlength="1000" aria-label="Nota per la famiglia di {{ $a->nominativo }}"></td></tr>@endforeach
            </tbody></table><p class="small text-secondary mb-0">Lascia vuoto chi non ha svolto la prova. I voti già presenti si cambiano dalla loro casella.</p></div>
        </x-modale>
    @endif
    @endif
    @include('osservazioni.modale', ['classe' => $cattedra->classe])
</x-layout>
