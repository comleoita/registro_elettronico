{{-- Documenti del fascicolo: $alunno e $documenti già filtrati per chi guarda. --}}
@php($u = auth()->user())
@php($gestisce = $u->gestisceFascicolo($alunno))
<x-scheda titolo="Fascicolo: PEI, PDP e altri documenti">
    @if ($u->caricaNelFascicolo($alunno))<x-slot:azioni><button type="button" class="btn btn-primary btn-sm" data-modale="#modale-carica">Carica un documento</button></x-slot:azioni> @endif
    <x-tabella :colonne="['Documento', 'File', '']" vuoto="Nessun documento.">
        @foreach ($documenti as $d)
            <tr><td>{{ $d->titolo }}<br><small class="text-secondary">{{ collect([etichetta('tipi_documento', $d->tipo), $d->created_at?->format('d/m/Y'), $d->riservato ? 'riservato' : null, $d->visibile_famiglia ? 'visibile alla famiglia' : null])->filter()->join(' - ') }}</small>@include('protocollo.inriga', ['di' => $d])</td>
                <td>@foreach ($d->allegati as $f)<a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a><br>@endforeach</td>
                <td>@if ($gestisce)<button type="button" class="btn btn-link btn-xs" data-modale="#modale-fascicolo" data-dati="{{ json_encode(['azione' => route('fascicoli.update', [$alunno, $d->id]), 'campi' => ['titolo' => $d->titolo, 'visibile_famiglia' => $d->visibile_famiglia, 'riservato' => $d->riservato]]) }}">Modifica</button>@endif
                    @if ($u->dirigenza() || $u->responsabileBes() || $d->autore_id === $u->id)<x-azione :url="route('alunni.eliminaDocumento', [$alunno, $d->id])" metodo="delete" conferma="Eliminare il documento e i suoi file? Non si possono recuperare." classe="btn btn-link btn-xs">Elimina</x-azione>@endif</td></tr>
        @endforeach
    </x-tabella>
    <p class="small text-secondary">I file sono conservati cifrati e ogni lettura resta nel registro delle attività. PEI e PDP li vedono solo dirigenza, consiglio di classe, responsabile BES e, se lo scegli, la famiglia.@if ($u->segreteria()) La segreteria può depositarli ma non leggerli.@endif</p>
</x-scheda>
@if ($gestisce)<x-modale id="modale-fascicolo" titolo="Modifica il documento" azione="" metodo="put"><x-campo nome="titolo" etichetta="Titolo" maxlength="160" col="col-12" required /><x-spunta nome="riservato" etichetta="Riservato (PEI e PDP lo sono sempre)" col="col-12" /><x-spunta nome="visibile_famiglia" etichetta="Visibile alla famiglia" col="col-12" /></x-modale>@endif
@if ($u->caricaNelFascicolo($alunno))<x-modale id="modale-carica" titolo="Carica un documento" :azione="route('alunni.documento', $alunno)" salva="Carica" file>
    <x-scelta nome="tipo" etichetta="Tipo" :opzioni="config('registro.tipi_documento')" col="col-12" /><x-campo nome="titolo" etichetta="Titolo" maxlength="160" col="col-12" required />
    <x-campo nome="allegati[]" etichetta="File (massimo 10 MB ciascuno)" tipo="file" col="col-12" multiple required />
    <x-spunta nome="riservato" etichetta="Riservato (PEI e PDP lo sono sempre)" :valore="true" col="col-12" /><x-spunta nome="visibile_famiglia" etichetta="Visibile alla famiglia" col="col-12" />
</x-modale>@endif
