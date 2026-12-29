{{-- Elenco di mobilità. $conto: stima del contributo, solo per chi segue i conti --}}
<x-tabella :colonne="array_filter(['Mobilità', 'Dove', 'Quando', 'Persone', $conto && $conto['mobilita'] ? 'Contributo stimato' : null, 'Stato'])" vuoto="Nessuna mobilità.">
    @foreach ($mobilita as $m)<tr><td><a href="{{ route('erasmus.mobilita.show', $m) }}"><strong>{{ $m->titolo }}</strong></a><small class="d-block text-secondary">{{ $m::TIPI[$m->tipo][0] }}</small></td><td>{{ $m->dove }}@if ($m->partner)<small class="d-block text-secondary">{{ $m->partner->nome }}</small>@endif</td><td>{{ $m->periodo }}</td><td>{{ $m->partecipanti_count }}</td>
        @if ($conto && $conto['mobilita'])<td>{{ isset($conto['mobilita'][$m->id]) ? number_format($conto['mobilita'][$m->id], 2, ',', '.').' €' : '-' }}</td>@endif<td><span class="stato stato-era-{{ $m->stato }}">{{ $m::STATI[$m->stato] }}</span></td></tr>@endforeach
</x-tabella>
