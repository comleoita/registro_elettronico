<x-layout titolo="Messaggi dal sito">
    <form class="d-flex flex-wrap align-items-end gap-3 mb-3">
        @if ($moduli->count() > 1)<x-scelta nome="modulo" etichetta="Modulo" :opzioni="$moduli" :valore="$scelto" vuoto="Tutti" col="" />@endif
        <x-scelta nome="vista" etichetta="Mostra" :opzioni="['aperti' => 'Da gestire', 'tutti' => 'Tutti']" :valore="$tutti ? 'tutti' : 'aperti'" col="" />
        <button class="btn btn-outline-primary btn-sm mb-4">Filtra</button>
    </form>
    <x-tabella :colonne="['Da', 'Modulo', 'Messaggio', 'Arrivato', 'Stato']" :vuoto="$tutti ? 'Nessun messaggio.' : 'Nessun messaggio da gestire.'">@foreach ($messaggi as $m)<tr>
        <td><a href="{{ route('messaggi-sito.mostra', $m) }}">{{ $m->nome }}</a></td><td>{{ $m->contatto->titolo }}@if ($m->argomento)<br><span class="small text-secondary">{{ $m->argomento }}</span>@endif</td>
        <td>{{ \Illuminate\Support\Str::limit($m->testo, 90) }}</td><td>{{ $m->created_at->format('d/m/Y H:i') }}</td><td>{{ $m->gestito_il ? 'Gestito' : 'Da gestire' }}</td></tr>@endforeach</x-tabella>
    {{ $messaggi->links() }}
</x-layout>
