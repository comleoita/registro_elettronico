<x-layout titolo="Scuola e plessi">
    <x-scheda titolo="Tipo di scuola">
        @can('dirigenza')
        <form method="post" action="{{ route('impostazioni.plessi.tipo') }}">@csrf @method('put')<div class="row">
            <x-scelta nome="istituto_tipo" etichetta="Tipo di scuola" :opzioni="array_map(fn ($t) => $t[0], config('registro.tipi_scuola'))" :valore="\App\Support\TipoScuola::attuale()" vuoto="Da scegliere" col="col-lg-8" required />
        </div><p class="small text-secondary">Decide quali ordini, indirizzi e materie si trovano negli elenchi. Pagelle, voti o giudizi e scrutini seguono l'ordine di ogni classe.</p><button class="btn btn-primary btn-sm">Salva</button></form>
        @else<p class="mb-0">{{ config('registro.tipi_scuola')[\App\Support\TipoScuola::attuale()][0] ?? 'Da scegliere' }}. Lo cambia la dirigenza.</p>@endcan
    </x-scheda>
    <x-scheda titolo="Plessi">
        <p>Servono se la scuola ha più edifici. Classi e aule indicano il proprio plesso; un docente può lavorare in più di uno.</p>
        @foreach ($plessi as $p)<details class="scheda riga-apribile"><summary>{{ $p->nome }} <small class="text-secondary">{{ collect([collect($p->ordini)->map(fn ($o) => etichetta('ordini', $o))->join(', '), $p->comune, $p->classi_count.($p->classi_count === 1 ? ' classe' : ' classi'), $p->responsabile ? 'responsabile '.$p->responsabile->nominativo : null])->filter()->join(' · ') }}</small></summary>
            <form method="post" action="{{ route('impostazioni.plessi.update', $p) }}" class="pt-4">@csrf @method('put') @include('impostazioni.plesso')</form>
            @if (! $p->classi_count && ! $p->aule_count)<x-azione :url="route('impostazioni.plessi.destroy', $p)" metodo="delete" classe="btn btn-link btn-sm text-danger mt-2" conferma="Eliminare il plesso {{ $p->nome }}?">Elimina</x-azione>@endif
        </details>@endforeach
        <details class="scheda riga-apribile" @if ($plessi->isEmpty()) open @endif><summary>Aggiungi un plesso</summary><form method="post" action="{{ route('impostazioni.plessi.store') }}" class="pt-4">@csrf @include('impostazioni.plesso', ['p' => null])</form></details>
    </x-scheda>
</x-layout>
