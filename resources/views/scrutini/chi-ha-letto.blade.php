@php($conAccesso = $righe->where('accesso', true))
<p><strong>{{ $conAccesso->filter(fn ($r) => $r['lettura']?->confermata_il)->count() }} su {{ $conAccesso->count() }}</strong> hanno confermato la lettura.</p>
<x-tabella :colonne="['Studente', 'Persona', 'Aperto', 'Confermato']">
    @foreach ($righe as $r)<tr><td>{{ $r['alunno']->nominativo }}</td><td>{{ $r['nome'] }}<br><small class="text-secondary">{{ $r['chi'] }}</small></td>
        @if (! $r['accesso'])<td colspan="2" class="text-secondary">Senza accesso al registro: consegna una copia su carta.</td>
        @else<td>{{ $r['lettura']?->aperta_il->format('d/m/Y H:i') ?? 'No' }}</td><td>{{ $r['lettura']?->confermata_il?->format('d/m/Y H:i') ?? 'No' }}</td>@endif</tr>@endforeach
</x-tabella>
