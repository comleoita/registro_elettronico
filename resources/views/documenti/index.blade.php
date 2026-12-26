@use('App\Models\DocumentoDidattico')
@php($insegnante = auth()->user()->insegnante())
<x-layout :titolo="$insegnante ? 'I tuoi documenti' : 'Documenti pubblicati'">
    @if (! $insegnante)
        <x-scheda><x-tabella :colonne="['Documento', 'Pubblicato il', '']" vuoto="Nessun documento pubblicato.">
            @foreach ($documenti->sortBy('titolo') as $d)<tr><td><a href="{{ route('documenti.show', $d) }}">{{ $d->titolo }}</a></td><td>@giorno($d->pubblicato_il)</td><td>@if ($d->testo)<a href="{{ route('documenti.pdf', $d) }}">PDF</a>@endif</td></tr>@endforeach
        </x-tabella></x-scheda>
    @else
        <x-scheda titolo="Per ogni cattedra">
            <x-tabella :colonne="['Classe e materia', ...array_values(DocumentoDidattico::perCattedra())]" vuoto="Nessuna cattedra assegnata.">
                @foreach ($cattedre as $c)
                    <tr><td><strong>{{ $c->classe->nome }}</strong><br>{{ $c->materia->nome }}@if (! DocumentoDidattico::dovutoDa($c))<br><small class="text-secondary">facoltativi</small>@endif</td>
                        @foreach (DocumentoDidattico::perCattedra() as $t => $n)
                            @php($d = $documenti[DocumentoDidattico::chiave($t, $c->id)] ?? null)
                            <td>@include('documenti.stato', ['scadenza' => DocumentoDidattico::dovutoDa($c) ? ($scadenze[$t] ?? null) : null])<div class="mt-1">@if ($d)<a href="{{ route('documenti.show', $d) }}" aria-label="Apri {{ $d->titolo }}">Apri</a>@else<x-azione :url="route('documenti.store')" :dati="['tipo' => $t, 'cattedra_id' => $c->id]" classe="btn btn-link btn-xs p-0" aria-label="Inizia {{ $n }}, {{ $c->materia->nome }}, {{ $c->classe->nome }}">Inizia</x-azione>@endif</div></td>
                        @endforeach</tr>
                @endforeach
            </x-tabella>
            @if ($scadenze)<p class="small text-secondary mb-0">Scadenze: @foreach ($scadenze as $t => $g){{ DocumentoDidattico::TIPI[$t] }} {{ $g->format('d/m/Y') }}{{ $loop->last ? '.' : '; ' }}@endforeach</p>@endif
        </x-scheda>
        @if ($quinte->isNotEmpty())
            <x-scheda titolo="Documento del 15 maggio">
                <p>Lo prepara il coordinatore con il contributo di ogni docente della classe.</p>
                <x-tabella :colonne="['Classe', 'Stato', 'Il tuo contributo', '']">
                    @foreach ($quinte as $c)
                        @php($d = $documenti[DocumentoDidattico::chiave('documento_maggio', $c->id)] ?? null)
                        @php($sue = $cattedre->where('classe_id', $c->id))
                        <tr><td>{{ $c->nome }}@if (auth()->user()->coordina($c)) <span class="badge bg-secondary">coordini</span>@endif</td><td>@include('documenti.stato', ['scadenza' => $scadenze['documento_maggio'] ?? null])</td>
                            <td>{{ $sue->isEmpty() ? '-' : $sue->filter(fn ($k) => isset($contributi[$k->id]))->count().' di '.$sue->count() }}</td>
                            <td>@if ($d)<a href="{{ route('documenti.show', $d) }}">Apri</a>@else<x-azione :url="route('documenti.store')" :dati="['tipo' => 'documento_maggio', 'classe_id' => $c->id]" classe="btn btn-link btn-xs p-0">Inizia</x-azione>@endif</td></tr>
                    @endforeach
                </x-tabella>
            </x-scheda>
        @endif
    @endif
</x-layout>
