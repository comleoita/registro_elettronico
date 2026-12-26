<x-layout titolo="Indirizzi di studio">
    <p>Per ogni indirizzo il quadro orario ministeriale indica le materie di ciascun anno, le ore e le classi di concorso ammesse. Si sceglie nella scheda della classe.</p>
    @foreach ($gruppi as $nome => $lista)
        <details class="scheda pannello" @if ($lista->sum('classi_count')) open @endif><summary class="h5 mb-0">{{ $nome }} ({{ $lista->count() }})</summary><div class="pt-3">
            <x-tabella :colonne="['Indirizzo', 'Classi prime', 'Classi', '']">
                @foreach ($lista as $i)<tr><td><a href="{{ route('indirizzi.show', $i) }}">{{ $i->nome }}</a>@if ($i->personalizzato) <span class="badge bg-primary">della scuola</span>@endif @if ($i->da_verificare) <span class="badge bg-warning">da verificare</span>@endif</td><td>{{ $i->coorte_da ? "dal {$i->coorte_da}" : ($i->coorte_a ? "fino al {$i->coorte_a}" : 'tutte') }}</td><td>{{ $i->classi_count ?: '' }}</td>
                    <td><x-azione :url="route('indirizzi.duplica', $i)" classe="btn btn-link btn-xs">Duplica</x-azione></td></tr>@endforeach
            </x-tabella></div></details>
    @endforeach
</x-layout>
