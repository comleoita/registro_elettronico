<x-layout titolo="Avvisi">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('avvisi.index', $vista === 'nuovi' ? ['vista' => 'tutti'] : []) }}">{{ $vista === 'nuovi' ? 'Mostra anche i letti' : 'Solo da leggere' }}</a>
        <x-azione :url="route('avvisi.letti')" classe="btn btn-primary btn-sm">Segna tutti come letti</x-azione>
    </x-slot:azioni>
    @if ($avvisi->isEmpty())<p>{{ $vista === 'nuovi' ? 'Non hai avvisi da leggere.' : 'Non hai ancora ricevuto avvisi.' }}</p>@endif
    <ul class="avvisi">
        @foreach ($avvisi as $a)
            <li @class(['nuovo' => ! $a->letto_il])>
                <div><a href="{{ route('avvisi.apri', $a) }}">{{ $a->titolo }}</a>@if (! $a->letto_il)<span class="visually-hidden"> (da leggere)</span>@endif
                    @if ($a->testo)<div>{{ $a->testo }}</div>@endif
                    <small>{{ $a->created_at->format('d/m/Y H:i') }}</small></div>
                @if (! $a->letto_il)<x-azione :url="route('avvisi.letti')" :dati="['avvisi[]' => $a->id]" classe="btn btn-link btn-xs">Segna come letto</x-azione> @endif
            </li>
        @endforeach
    </ul>
    {{ $avvisi->links('pagine') }}
    <p class="small"><a href="{{ route('profilo.show') }}#avvisi">Scegli quali avvisi ricevere per email o Telegram</a></p>
</x-layout>
