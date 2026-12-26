@use('App\Models\DocumentoDidattico')
@php($dirigenza = auth()->user()->dirigenza())
<x-layout titolo="Quadro delle consegne">
    @if ($classi->count() > 1)<form class="row"><x-scelta nome="classe" etichetta="Classe" :opzioni="$classi->mapWithKeys(fn ($c) => [$c->id => $c->nome_completo])" :valore="$scelta?->id" vuoto="Tutte le classi" data-invia /></form>@endif
    @if ($daEsaminare->isNotEmpty())
        <x-scheda :titolo="'Da esaminare ('.$daEsaminare->count().')'"><x-tabella :colonne="['Documento', 'Docente', 'Consegnato il']">
            @foreach ($daEsaminare as $d)<tr><td><a href="{{ route('documenti.show', $d) }}">{{ $d->titolo }}</a></td><td>{{ $d->autore?->nominativo }}</td><td>@giorno($d->consegnato_il)</td></tr>@endforeach
        </x-tabella></x-scheda>
    @endif
    @if ($scelta)
        @php($q = $quadro->first())
        <x-scheda :titolo="'Classe '.$scelta->nome"><x-tabella :colonne="['Materia', 'Docente', ...array_values(DocumentoDidattico::perCattedra())]" vuoto="Nessuna cattedra assegnata.">
            @foreach ($q['righe'] as $r)<tr><td>{{ $r['cattedra']->materia->nome }}</td><td>{{ $r['cattedra']->docente->nominativo }}</td>
                @foreach ($r['documenti'] as $t => $d)<td>@if ($d && ($dirigenza || $d->stato !== 'bozza'))<a href="{{ route('documenti.show', $d) }}">@include('documenti.stato', ['scadenza' => $scadenze[$t] ?? null])</a>@else @include('documenti.stato', ['scadenza' => $scadenze[$t] ?? null])@endif</td>@endforeach</tr>@endforeach
        </x-tabella>
        @if ($q['chiede_maggio'])<p class="mb-0">Documento del 15 maggio: @include('documenti.stato', ['d' => $q['maggio'], 'scadenza' => $scadenze['documento_maggio'] ?? null]) @if ($q['maggio'])<a href="{{ route('documenti.show', $q['maggio']) }}">Apri</a>@endif</p>@endif</x-scheda>
    @else
        <x-scheda titolo="Documenti consegnati"><x-tabella :colonne="['Classe', 'Coordinatore', ...array_values(DocumentoDidattico::TIPI)]" vuoto="Nessuna classe.">
            @foreach ($quadro as $q)<tr><td><a href="{{ route('documenti.quadro', ['classe' => $q['classe']->id]) }}">{{ $q['classe']->nome }}</a></td><td>{{ $q['classe']->coordinatore?->nominativo ?? 'da nominare' }}</td>
                @foreach ($q['conteggi'] as [$fatti, $totale])<td @class(['fw-bold' => $totale && $fatti === $totale])>{{ $totale ? "$fatti di $totale" : '-' }}</td>@endforeach</tr>@endforeach
        </x-tabella></x-scheda>
    @endif
    <x-scheda titolo="Scadenze e solleciti">
        @if ($dirigenza)<form method="post" action="{{ route('documenti.scadenze') }}">@csrf @method('put')<div class="row">@foreach (DocumentoDidattico::TIPI as $t => $n)<x-campo :nome="'date['.$t.']'" :etichetta="$n" tipo="date" :valore="$scadenze[$t] ?? null" col="col-md-3" />@endforeach</div><button class="btn btn-primary btn-sm mb-4">Salva le scadenze</button></form>@endif
        <x-tabella :colonne="['Documento', 'Scadenza', 'Chi manca']">
            @foreach (DocumentoDidattico::TIPI as $t => $n)<tr><td>{{ $n }}</td><td>{{ isset($scadenze[$t]) ? $scadenze[$t]->format('d/m/Y') : 'non fissata' }}</td><td><div class="d-flex flex-wrap gap-2"><x-esporta rotta="documenti.esporta" :parametri="['tipo' => $t]" /><x-azione :url="route('documenti.sollecita', $t)" conferma="Inviare un promemoria a tutti i docenti che devono ancora consegnare?" classe="btn btn-outline-primary btn-sm">Sollecita</x-azione></div></td></tr>@endforeach
        </x-tabella>
    </x-scheda>
</x-layout>
