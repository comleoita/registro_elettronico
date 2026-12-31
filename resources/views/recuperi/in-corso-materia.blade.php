@php
    $ordine = $scrutinio->classe->ordine;
    $modificabile = $scrivibili !== [];
@endphp
<x-layout :titolo="'Recuperi: '.$materia->nome.' '.$scrutinio->classe->nome" :percorso="['Scrutini' => route('scrutini.index'), 'Recuperi in corso d\'anno' => route('recuperi.in-corso')]">
    <p>{{ $scrutinio->periodo->nome }}.@if ($modificabile) Scrivi il voto della prova; senza data vale quella di oggi. Per togliere una prova svuota tutta la riga. Genitori e studenti vedono prova, voto ed esito quando lo scrutinio è pubblicato; la nota resta alla scuola.@endif</p>
    @if ($finito)<div class="alert alert-info">Lo scrutinio finale è chiuso: i recuperi non si possono modificare.</div>@endif
    <form method="post" action="{{ route('recuperi.in-corso.materia', [$scrutinio, $materia]) }}">@csrf @method('PUT')
        <x-tabella :colonne="['Studente', 'Voto di scrutinio', 'Recupero', 'Data', 'Prova', 'Voto della prova', 'Esito', 'Nota interna']">
            @foreach ($voti as $v)
                @php($r = $v->recuperoInCorso)
                @php($nome = "righe[$v->id]")
                <tr><td>{{ $v->alunno->nominativo }}@if ($v->carenze)<br><small class="text-secondary">{{ $v->carenze }}</small>@endif</td><td class="insufficiente">{{ \App\Support\Valutazione::finale($v->definitivo, $ordine, $materia->tipo) }}</td><td>{{ etichetta('tipi_recupero', $v->recupero) ?: '-' }}</td>
                    @if (in_array($v->id, $scrivibili, true))
                        <td><input class="form-control" type="date" name="{{ $nome }}[data]" max="{{ today()->format('Y-m-d') }}" value="{{ old("righe.$v->id.data", $r?->data?->format('Y-m-d')) }}" aria-label="Data della prova di {{ $v->alunno->nominativo }}"></td>
                        <td><select name="{{ $nome }}[prova]" aria-label="Tipo di prova di {{ $v->alunno->nominativo }}"><option value=""></option>@foreach (config('registro.tipi_prova') as $k => $n)<option value="{{ $k }}" @selected(old("righe.$v->id.prova", $r?->prova) === $k)>{{ $n }}</option>@endforeach</select></td>
                        <td><select name="{{ $nome }}[voto]" aria-label="Voto della prova di {{ $v->alunno->nominativo }}"><option value=""></option>@foreach ($scala as $k => $n)<option value="{{ $k }}" @selected((string) old("righe.$v->id.voto", $r?->voto) === (string) $k)>{{ $n }}</option>@endforeach</select></td>
                    @else
                        <td>{{ $r?->data?->format('d/m/Y') ?? '-' }}</td><td>{{ etichetta('tipi_prova', $r?->prova) ?: '-' }}</td><td>{{ $r ? \App\Support\Valutazione::finale($r->voto, $ordine, $materia->tipo) : '-' }}</td>
                    @endif
                    <td>@if ($r){{ $r->recuperata() ? 'Recuperata' : 'Non recuperata' }}<br><small class="text-secondary">{{ $r->autore?->nominativo }}</small>@else<small class="text-secondary">Da verificare</small>@endif</td>
                    <td>@if (in_array($v->id, $scrivibili, true))<textarea class="form-control" rows="1" maxlength="500" name="{{ $nome }}[nota]" aria-label="Nota per {{ $v->alunno->nominativo }}">{{ old("righe.$v->id.nota", $r?->nota) }}</textarea>@else{{ $r?->nota ?? '-' }}@endif</td></tr>
            @endforeach
        </x-tabella>
        @if ($modificabile)<button class="btn btn-primary">Salva i recuperi</button>@endif
    </form>
</x-layout>
