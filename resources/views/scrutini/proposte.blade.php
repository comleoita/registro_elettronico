@php
    $chiuso = $scrutinio->chiuso();
    $scala = \App\Support\Valutazione::scala($cattedra->classe->ordine, $cattedra->materia->tipo);
    $giudizi = ! isset($scala[1]);
@endphp
<x-layout :titolo="'Voti proposti: '.$cattedra->materia_gruppo.' '.$cattedra->classe->nome" :percorso="['Scrutini' => route('scrutini.index')]">
    <p>{{ $scrutinio->periodo->nome }}. La proposta parte dalla media arrotondata all'intero (da 0,5 in su per eccesso) e si può cambiare. Per le insufficienze indica la modalità di recupero{{ $scrutinio->differibile() ? ' e la prova con cui verificarlo, se il giudizio viene sospeso' : '' }}.@unless ($giudizi) Segna 6* quando la sufficienza è raggiunta con un lieve aiuto: la casella si propone da sola se la media è sotto il 6.@endunless</p>
    @if ($elementi)<div class="alert alert-info">Come coordinatore proponi il voto di educazione civica partendo dai voti dei colleghi. Nella seduta il Consiglio lo discute e lo delibera.</div>@endif
    @if ($chiuso)<div class="alert alert-info">Lo scrutinio è chiuso: le proposte non si possono modificare.</div>@endif
    <form method="post" action="{{ route('scrutini.proposte', [$cattedra, $scrutinio->periodo]) }}">@csrf
        <x-tabella :colonne="['Studente', ...($elementi ? ['Voti dei docenti'] : []), 'Media', 'Voto proposto', 'Ore di assenza', 'Recupero', ...($scrutinio->differibile() && ! $giudizi ? ['Prova'] : []), 'Carenze rilevate']" vuoto="Nessuno studente.">
            @foreach ($alunni as $a)
                @php($v = $voti[$a->id] ?? null)
                @php($m = $medie[$a->id] ?? null)
                <tr><td>{{ $a->nominativo }}</td>@if ($elementi)<td>{!! ($elementi[$a->id] ?? collect())->map(fn ($x) => e($x))->join('<br>') ?: '-' !!}</td>@endif<td @class(['insufficiente' => $m !== null && $m < 6])>{{ \App\Support\Valutazione::numero($m) }}</td>
                    <td><select @class(['campo-corto' => ! $giudizi]) name="righe[{{ $a->id }}][proposto]" aria-label="Voto proposto per {{ $a->nominativo }}" @disabled($chiuso)><option value=""></option>@foreach ($scala as $k => $n)<option value="{{ $k }}" @selected(($v?->proposto ?? ($v || $m === null ? null : max(array_key_last($scala), \App\Support\Valutazione::arrotonda($m)))) === $k)>{{ $n }}</option>@endforeach</select>@unless ($giudizi)<label class="aiuto-voto"><input type="hidden" name="righe[{{ $a->id }}][aiuto]" value="0"><input type="checkbox" name="righe[{{ $a->id }}][aiuto]" value="1" @checked($v?->proposto ? $v->aiuto : ($m !== null && $m < 6 && \App\Support\Valutazione::arrotonda($m) === 6)) @disabled($chiuso)> 6*</label>@endunless @if (! $v?->proposto && $m !== null)<br><small class="text-secondary">da salvare</small>@endif</td>
                    <td><input class="form-control campo-corto" type="number" min="0" name="righe[{{ $a->id }}][ore_assenza]" value="{{ $v?->ore_assenza ?? $ore[$a->id] ?? 0 }}" aria-label="Ore di assenza di {{ $a->nominativo }}" @disabled($chiuso)></td>
                    <td><select name="righe[{{ $a->id }}][recupero]" aria-label="Recupero per {{ $a->nominativo }}" @disabled($chiuso)><option value=""></option>@foreach (config('registro.tipi_recupero') as $k => $n)<option value="{{ $k }}" @selected($v?->recupero === $k)>{{ $n }}</option>@endforeach</select></td>
                    @if ($scrutinio->differibile() && ! $giudizi)<td><select name="righe[{{ $a->id }}][prova]" aria-label="Prova di recupero per {{ $a->nominativo }}" @disabled($chiuso)><option value=""></option>@foreach (config('registro.tipi_prova') as $k => $n)<option value="{{ $k }}" @selected($v?->prova === $k)>{{ $n }}</option>@endforeach</select></td>@endif
                    <td><textarea class="form-control" rows="1" name="righe[{{ $a->id }}][carenze]" aria-label="Carenze di {{ $a->nominativo }}" @disabled($chiuso)>{{ $v?->carenze }}</textarea></td></tr>
            @endforeach
        </x-tabella>
        @unless ($chiuso)<button class="btn btn-primary">Salva le proposte</button>@endunless
    </form>
</x-layout>
