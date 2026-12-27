@use('App\Models\Certificato')
<x-layout titolo="Certificati">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('certificati.create') }}">Nuovo certificato</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('certificati.esami') }}">Esami di Stato</a> <x-esporta rotta="certificati.esporta" /></x-slot:azioni>
    <form class="row align-items-end"><x-campo nome="q" etichetta="Nome, codice fiscale o numero" :valore="request('q')" col="col-md-4" /><x-scelta nome="registro" etichetta="Registro" :opzioni="Certificato::REGISTRI" :valore="request('registro')" vuoto="Tutti" col="col-md-3" data-invia /><x-scelta nome="tipo" etichetta="Certificato" :opzioni="Certificato::TIPI" :valore="request('tipo')" vuoto="Tutti" col="col-md-3" data-invia /><x-scelta nome="anno" etichetta="Anno" :opzioni="$anni" :valore="request('anno')" vuoto="Tutti" col="col-md-2" data-invia /></form>
    <x-tabella :colonne="['Numero', 'Certificato', 'Intestatario', 'Protocollo', '']" vuoto="Nessun certificato.">
        @foreach ($certificati as $c)
            @php($email = $c->alunno ? ($c->alunno->maggiorenne() ? $c->alunno->email : $c->alunno->genitori->pluck('email')->filter()->first()) : ($c->docente?->email ?: $c->user?->email))
            <tr><td><strong>{{ $c->numero_completo }}</strong><br><small class="text-secondary">{{ $c->registro === 'studio' ? 'Studio' : 'Servizio' }}, {{ $c->emesso_il->format('d/m/Y') }}</small></td>
                <td>{{ $c->titolo }}@if ($c->annullato_il)<br><span class="badge bg-danger">Annullato</span> <small>{{ $c->annullamento_motivo }}</small>@endif</td>
                <td>{{ $c->intestatario }}@if ($c->codice_fiscale)<small class="fiscale">{{ $c->codice_fiscale }}</small>@endif</td><td>@include('protocollo.inriga', ['di' => $c])</td>
                <td class="text-end"><a class="btn btn-outline-primary btn-xs" href="{{ route('certificati.pdf', $c) }}">Scarica</a>
                    @unless ($c->annullato_il)@if ($caselle)<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-invia" data-dati="{{ json_encode(['azione' => route('certificati.invia', $c), 'titolo' => "Invia a {$c->intestatario}", 'campi' => ['a' => $email]]) }}">Invia</button>@endif
                    <button type="button" class="btn btn-link btn-xs" data-modale="#modale-annulla" data-dati="{{ json_encode(['azione' => route('certificati.annulla', $c), 'titolo' => "Annulla il certificato {$c->numero_completo}"]) }}">Annulla</button>@endunless</td></tr>
        @endforeach
    </x-tabella>{{ $certificati->links('pagine') }}
    @if ($caselle)<x-modale id="modale-invia" titolo="Invia il certificato" azione="" salva="Protocolla e invia">
        @if (count($caselle) > 1)<x-scelta nome="casella" etichetta="Da" :opzioni="$caselle" valore="peo" col="col-12" />@else<input type="hidden" name="casella" value="{{ array_key_first($caselle) }}">@endif
        <x-campo nome="a" etichetta="A" tipo="email" col="col-12" required /><x-area nome="messaggio" etichetta="Messaggio" righe="5" required :valore="'In allegato il certificato richiesto.'.PHP_EOL.PHP_EOL.'Cordiali saluti'.PHP_EOL.'La segreteria'" />
    </x-modale>@endif
    <x-modale id="modale-annulla" titolo="Annulla il certificato" azione="" salva="Annulla il certificato"><p class="col-12">Il numero resta nel registro e non si riusa. Anche il protocollo viene annullato.</p><x-campo nome="motivo" etichetta="Motivo" col="col-12" required maxlength="300" /></x-modale>
</x-layout>
