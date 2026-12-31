<x-famiglia :alunno="$alunno" :classe="$classe" :sezione="$sezione" :sezioni="$sezioni">
    @if ($letture->isEmpty())<p class="text-secondary">Nessun documento pubblicato.</p>@else<p>Apri ogni documento e conferma di averlo letto. Ogni genitore e lo studente confermano per sé.</p>@endif
    @foreach ($letture as $d)
        @php($l = $d['lettura'])
        <x-scheda :titolo="$d['titolo'].' - '.$d['periodo']">
            <p class="text-secondary">{{ $d['tipo'] === 'recuperi' ? 'Materie insufficienti, carenze e modalità di recupero.' : ($d['tipo'] === 'pagellina' ? 'Voti e presenze a metà periodo. Non è la pagella.' : 'Documento di valutazione dello scrutinio.') }} Pubblicato il {{ $d['versione']->format('d/m/Y') }}.</p>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a class="btn btn-sm {{ $l?->confermata_il ? 'btn-outline-primary' : 'btn-primary' }}" href="{{ $d['url'] }}">Apri il PDF</a>
                @if ($l?->confermata_il)<span>Lettura confermata il {{ $l->confermata_il->format('d/m/Y') }} alle {{ $l->confermata_il->format('H:i') }}.</span>
                @else<x-azione :url="route('famiglia.conferma', $alunno)" :dati="['tipo' => $d['tipo'], 'id' => $d['id']]" classe="btn btn-outline-primary btn-sm" aria-label="Confermo di aver letto: {{ $d['titolo'] }}, {{ $d['periodo'] }}">Confermo di aver letto</x-azione>@endif
            </div>
        </x-scheda>
    @endforeach
    @if ($recuperi->isNotEmpty())<x-scheda titolo="Recuperi in corso d'anno"><p>Insufficienze da recuperare e prove già fatte in classe.</p><x-tabella :colonne="['Periodo', 'Materia', 'Voto di scrutinio', 'Prova', 'Voto della prova', 'Esito']">@foreach ($recuperi as $v)
        @php($r = $v->recuperoInCorso)
        <tr><td>{{ $v->scrutinio->periodo->nome }}</td><td>{{ $v->materia->nome }}</td><td>{{ \App\Support\Valutazione::finale($v->definitivo, $v->scrutinio->classe->ordine, $v->materia->tipo) }}</td><td>{{ $r ? $r->data->format('d/m/Y').($r->prova ? ', '.mb_strtolower(etichetta('tipi_prova', $r->prova)) : '') : '-' }}</td><td>{{ $r ? \App\Support\Valutazione::finale($r->voto, $v->scrutinio->classe->ordine, $v->materia->tipo) : '-' }}</td><td>{{ ! $r ? 'Da verificare' : ($r->recuperata() ? 'Recuperata' : 'Non recuperata') }}</td></tr>
    @endforeach</x-tabella></x-scheda>@endif
    @if ($prove->isNotEmpty())<x-scheda titolo="Prove di recupero"><x-tabella :colonne="['Data', 'Ore', 'Materia', 'Prova', 'Aula']">@foreach ($prove as $p)<tr><td>@giorno($p->data)</td><td>{{ $p->inizio }}-{{ $p->fine }}</td><td>{{ $p->materia->nome }}</td><td>{{ etichetta('tipi_prova', $p->tipo) }}</td><td>{{ $p->aula?->nome }}</td></tr>@endforeach</x-tabella></x-scheda>@endif
    @if ($archiviati->isNotEmpty())<x-scheda titolo="Pagelle degli anni passati">@foreach ($archiviati as $r)<p><a href="{{ route('archivio.scarica', $r) }}">Anno {{ $r->annoScolastico->nome }} (PDF)</a></p>@endforeach</x-scheda>@endif
</x-famiglia>
