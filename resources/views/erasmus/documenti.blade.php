{{-- Documenti di un progetto, una mobilità, una persona o una candidatura. $di, $cosa, $documenti, $carica, $tipi --}}
@use('App\Models\Erasmus\Documento')
@php($tipi ??= Documento::TIPI[$cosa])
@php($protocolla = modulo('protocollo') && auth()->user()->vedeErasmus() && array_intersect(array_keys($tipi), Documento::DA_PROTOCOLLARE))
<x-scheda :titolo="$titolo ?? 'Documenti caricati'">@if ($carica)<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#carica-{{ $cosa }}">Carica</button></x-slot:azioni> @endif
    <x-tabella :colonne="['Documento', 'Caricato', '']" vuoto="Nessun documento.">
        @foreach ($documenti as $d)<tr><td><a href="{{ route('erasmus.documenti.show', $d) }}">{{ $d->nome }}</a><small class="d-block text-secondary">{{ $d->descrizione }}</small>@if (in_array($d->tipo, Documento::DA_PROTOCOLLARE, true))@include('protocollo.inriga', ['di' => $d])@endif</td><td>{{ $d->created_at->format('d/m/Y') }}<small class="d-block text-secondary">{{ $d->autore?->nominativo }}</small></td>
            <td>@if (auth()->user()->vedeErasmus() || $d->autore_id === auth()->id())<x-azione :url="route('erasmus.documenti.destroy', $d)" metodo="delete" conferma="Eliminare il documento?" classe="btn btn-link btn-xs text-danger p-0">Elimina</x-azione>@endif</td></tr>@endforeach
    </x-tabella></x-scheda>
@if ($carica)<x-modale id="carica-{{ $cosa }}" titolo="Carica un documento" :azione="route('erasmus.documenti.store', [$cosa, $di->id])" salva="Carica" file><x-scelta nome="tipo" etichetta="Che cosa carichi" :opzioni="$tipi" col="col-12" required /><x-campo nome="file" etichetta="File" tipo="file" accept=".pdf,.jpg,.jpeg,.png,.p7m" col="col-12" aiuto="PDF, JPG, PNG o .p7m, al massimo 10 MB." required />
    @if ($protocolla)<x-spunta nome="protocolla" etichetta="Registra nel protocollo i documenti ufficiali" valore="1" col="col-12" aiuto="Vale per convenzioni, accordi, contratti, programmi e rapporti." />@endif</x-modale>@endif
