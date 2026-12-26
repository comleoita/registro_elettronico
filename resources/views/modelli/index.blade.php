<x-layout titolo="Modelli dei documenti">
    <p>Testi di partenza di attestati, convocazioni, verbali e delibere. Ogni modifica conserva la versione precedente e l'originale si può sempre ripristinare.</p>
    @foreach (\App\Models\Modello::TIPI as $tipo => [$nome])
        @if (isset($modelli[$tipo]))<x-scheda :titolo="$nome"><x-tabella :colonne="['Modello', 'Ultima modifica', 'Copie', '']">
            @foreach ($modelli[$tipo] as $m)<tr><td><a href="{{ route('modelli.edit', $m) }}">{{ $m->nome }}</a>@if ($m->di_sistema) <span class="badge bg-secondary">fornito</span>@endif</td><td>{{ $m->updated_at?->format('d/m/Y H:i') }}</td><td>{{ $m->versioni_count }}</td>
                <td class="text-end"><x-azione :url="route('modelli.duplica', $m)">Duplica</x-azione>@if (! $m->di_sistema) <x-azione :url="route('modelli.destroy', $m)" metodo="delete" conferma="Eliminare il modello?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif</td></tr>@endforeach
        </x-tabella></x-scheda>@endif
    @endforeach
</x-layout>
