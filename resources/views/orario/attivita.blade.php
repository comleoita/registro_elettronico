<x-layout titolo="Suddivisione delle ore" :percorso="['Orario' => route('orari')]">
    @include('orario.passi')
    @if (! $classe)<p>Nessuna classe nell'anno in corso.</p>@else
    <div class="d-flex flex-wrap gap-2 mb-4">@foreach ($classi as $c)<a @class(['btn btn-xs', $c->is($classe) ? 'btn-primary' : 'btn-outline-primary']) href="{{ route('orario.attivita', ['classe' => $c->id]) }}">{{ $c->nome }}</a>@endforeach</div>
    <x-scheda :titolo="$classe->nome"><form method="post" action="{{ route('orario.attivita.salva', $classe) }}">@csrf @method('put')
        <x-tabella :colonne="['Materia', 'Docente', 'Ore', 'Suddivisione', 'Ore in laboratorio o palestra', 'Gruppo in parallelo']" vuoto="Nessuna cattedra.">
            @foreach ($cattedre as $c)
                @php($civica = $c->materia->tipo === 'civica')
                @php($libero = in_array($c->tipo, ['sostegno', 'potenziamento']) || $c->materia->tipo === 'sostegno')
                @php($locali = isset($problema->cattedre[$c->id]) ? $problema->localiPer($c) : collect())
                <tr><td>{{ $c->materia_gruppo }}@if ($c->tipo !== 'titolare') <span class="badge bg-secondary">{{ etichetta('tipi_cattedra', $c->tipo) }}</span>@endif</td><td>{{ $c->docente->nominativo }}</td><td>{{ $c->ore_settimanali }}</td>
                    @if ($civica || $libero)<td colspan="3" class="text-secondary">{{ $civica ? 'Si svolge nelle ore delle altre materie.' : 'Si colloca nelle ore in cui la classe ha lezione.' }}</td>@else
                    <td><input class="form-control campo-blocchi" name="righe[{{ $c->id }}][blocchi]" value="{{ old("righe.{$c->id}.blocchi", $c->blocchi) }}" placeholder="{{ implode('+', \App\Services\Orario\Problema::blocchi($c->ore_settimanali, null, count($problema->giorni))) }}" aria-label="Suddivisione di {{ $c->materia->nome }}"></td>
                    <td>@if ($locali->isNotEmpty() && $c->tipo !== 'compresenza')<input class="form-control campo-ore d-inline-block" type="number" min="0" max="{{ $c->ore_settimanali }}" name="righe[{{ $c->id }}][ore_speciali]" value="{{ old("righe.{$c->id}.ore_speciali", $c->ore_speciali) }}" placeholder="{{ $problema->oreSpeciali($c) }}" aria-label="Ore in laboratorio di {{ $c->materia->nome }}"> <small>{{ $locali->pluck('nome')->join(', ') }}</small>@endif</td>
                    <td><input class="form-control campo-blocchi" name="righe[{{ $c->id }}][gruppo_parallelo]" value="{{ old("righe.{$c->id}.gruppo_parallelo", $c->gruppo_parallelo) }}" maxlength="20" aria-label="Gruppo di {{ $c->materia->nome }}"></td>@endif</tr>
            @endforeach
        </x-tabella>
        <p class="small text-secondary">Suddivisione: 2+1+1 significa due ore di seguito e due ore singole in giorni diversi. Gruppo in parallelo: le cattedre con lo stesso codice, anche di classi diverse, si svolgono insieme (seconde lingue, attività alternative, classi unite). Nelle classi articolate le materie dei gruppi si abbinano da sole, e così religione, attività alternativa e studio assistito della stessa classe. Le compresenze seguono la cattedra del titolare.</p>
        <button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>@endif
</x-layout>
