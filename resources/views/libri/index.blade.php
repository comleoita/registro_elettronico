@use('App\Models\ElencoLibri')
@php($u = auth()->user()) @php($euro = fn ($v) => $v === null ? '-' : number_format($v, 2, ',', '.').' €')
<x-layout titolo="Libri di testo">
    <x-slot:azioni>
        @if ($u->dirigenza() && $daDeliberare->isNotEmpty())<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-delibera">Registra la delibera</button> @endif
        @if ($u->dirigenza() && $daApprovare->isNotEmpty())<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-approva">Registra l'approvazione</button> @endif
        @if ($u->gestione()) <x-azione :url="route('libri.prepara', ['anno' => $anno])" classe="btn btn-outline-primary btn-sm">Prepara gli elenchi</x-azione> <x-esporta rotta="libri.esporta" :parametri="['anno' => $anno]" /> @else <a class="btn btn-outline-primary btn-sm" href="{{ route('libri.catalogo') }}">Catalogo dei libri</a> @endif
    </x-slot:azioni>
    <link rel="stylesheet" href="{{ risorsa('css/libri.css') }}">
    <form class="row align-items-end"><x-scelta nome="anno" etichetta="Anno scolastico" :opzioni="$anni" :valore="$anno" col="col-md-3" data-invia />@if ($mie)<x-scelta nome="tutte" etichetta="Classi" :opzioni="['0' => 'Le tue', '1' => 'Tutte']" :valore="(int) request()->boolean('tutte')" col="col-md-3" data-invia />@endif
        @if ($u->gestione())<div class="col-md-6 mb-4"><a href="{{ route('libri.riepilogo', ['formato' => 'xlsx', 'anno' => $anno]) }}">Riepilogo della spesa in Excel</a>, <a href="{{ route('libri.riepilogo', ['formato' => 'pdf', 'anno' => $anno]) }}">in PDF</a></div>@endif</form>
    @if ($elenchi->isEmpty())
        <x-scheda titolo="Non ci sono ancora elenchi per il {{ $anni[$anno] }}">
            @if ($u->gestione())<p>Con <strong>Prepara gli elenchi</strong> ogni classe riceve il suo, con i libri dell'anno prima già riportati. Se è la prima volta, puoi partire dagli elenchi già comunicati al Ministero.</p><a class="btn btn-outline-primary btn-sm" href="{{ route('libri.importa') }}">Importa dal Ministero</a>
            @else<p class="mb-0">La segreteria deve ancora prepararli.</p>@endif
        </x-scheda>
    @else
    <x-tabella :colonne="['Classe', 'Libri', 'Spesa', 'Tetto', 'Esito', 'Stato']">
        @foreach ($elenchi as $e)
            <tr><td><a href="{{ route('libri.show', $e) }}"><strong>{{ $e->nome }}</strong></a><br><small class="text-secondary">{{ $e->indirizzo }}</small></td><td>{{ $e->adozioni->count() }}@if ($n = $e->adozioni->where('nuova', true)->count())<br><small class="text-secondary">{{ $n === 1 ? '1 nuovo' : $n.' nuovi' }}</small>@endif</td>
                <td>@foreach ($conti[$e->id] as $c)<div>{{ $euro($c->spesa) }}@if ($c->gruppo) <small class="text-secondary">{{ $c->gruppo }}</small>@endif</div>@endforeach</td><td>@foreach ($conti[$e->id] as $c)<div>{{ $euro($c->tetto) }}</div>@endforeach</td>
                <td>@foreach ($conti[$e->id] as $c)<div class="spesa-testo-{{ $c->esito }}">{{ $e->adozioni->isEmpty() ? 'Da compilare' : ['entro' => 'Entro il tetto', 'motivare' => $e->stato === 'deliberata' ? 'Sopra il tetto' : 'Da motivare', 'oltre' => 'Oltre il massimo', 'senza' => $e->ordine === 'primaria' ? 'Senza tetto' : 'Tetto da indicare'][$c->esito] }}</div>@endforeach</td>
                <td><span class="badge {{ $e->stato === 'deliberata' ? 'bg-success' : 'bg-secondary' }}">{{ ElencoLibri::STATI[$e->stato] }}</span>@if ($e->stato === 'deliberata' && ! $e->pubblico())<br><small class="spesa-testo-motivare">Manca il consiglio di istituto</small>@endif</td></tr>
        @endforeach
    </x-tabella>@endif
    @if ($u->dirigenza())
        @foreach ([['delibera', 'Delibera del collegio dei docenti', 'deliberato_il', 'Data del collegio', $daDeliberare, 'Le classi scelte non si modificano più e compaiono a famiglie e sito. Chi supera il tetto aspetta l\'approvazione del consiglio di istituto.'], ['approva', 'Approvazione del consiglio di istituto', 'approvato_il', 'Data del consiglio', $daApprovare, 'Riguarda le classi che superano il tetto di spesa.']] as [$k, $titolo, $campo, $data, $classi, $aiuto])
            @if ($classi->isNotEmpty())<x-modale id="modale-{{ $k }}" :titolo="$titolo" :azione="route('libri.'.$k)" salva="Registra" larga><p class="col-12">{{ $aiuto }}</p>
                <x-campo :nome="$campo" :etichetta="$data" tipo="date" :valore="today()" required /><x-campo :nome="$k === 'delibera' ? 'delibera' : 'approvazione'" etichetta="Numero della delibera" maxlength="40" />
                <fieldset class="col-12"><legend class="h6">Classi</legend><div class="scelta-classi">@foreach ($classi as $e)<x-spunta nome="elenchi[]" :etichetta="$e->nome" :val="$e->id" valore="1" col="" />@endforeach</div></fieldset></x-modale>@endif
        @endforeach
    @endif
</x-layout>
