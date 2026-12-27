@use('App\Http\Api\OpenApi')
<x-layout titolo="Funzioni delle API" :percorso="['API' => route('impostazioni.api.index')]">
    <p>Tutto ciò che un'app può fare. Ogni operazione segue gli stessi permessi delle pagine del registro. La descrizione completa per gli sviluppatori è in <code>{{ route('api.descrizione') }}</code>, leggibile quando le API sono accese.</p>
    @foreach ($gruppi as $k => $g)
        <details class="scheda riga-apribile"><summary>{{ $g['nome'] }} <small>{{ count($rotte[$k]) }} funzioni</small></summary><p class="pt-3">{{ $g['descrizione'] }}</p>
            <x-tabella :colonne="['Operazione', 'Indirizzo', 'Per']">
                @foreach ($rotte[$k] as $r)<tr><td>{{ $r['titolo'] }}@if ($r['note'])<br><small class="text-secondary">{{ $r['note'] }}</small>@endif</td><td><code class="chiave">{{ $r['metodo'] }} /{{ $r['percorso'] }}</code></td><td>{{ OpenApi::permesso($r['permesso']) }}</td></tr>@endforeach
            </x-tabella></details>
    @endforeach
</x-layout>
