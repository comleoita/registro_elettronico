<x-layout titolo="Strutture e convenzioni" :percorso="auth()->user()->segreteria() ? [] : ['Scuola-lavoro (ex PCTO)' => route('scuola-lavoro.index')]">
    @if ($gestisce)<x-slot:azioni><button type="button" class="btn btn-primary btn-sm" data-modale="#struttura">Aggiungi una struttura</button></x-slot:azioni> @endif
    <form class="row align-items-end"><x-campo nome="q" etichetta="Cerca per nome, settore o luogo" :valore="request('q')" col="col-md-5" /><x-scelta nome="stato" etichetta="Convenzione" :opzioni="\App\Models\Fsl\Convenzione::STATI + ['senza' => 'Manca']" :valore="request('stato')" vuoto="Tutte" col="col-md-4" data-invia /><div class="col-md-3 mb-4"><button class="btn btn-outline-primary btn-sm">Cerca</button></div></form>
    <x-scheda><x-tabella :colonne="['Struttura', 'Convenzione', 'Posti liberi', 'Referente']" vuoto="Nessuna struttura trovata.">
        @foreach ($strutture as $s)<tr><td>@if ($gestisce)<a href="{{ route('scuola-lavoro.strutture.show', $s) }}">{{ $s->nome }}</a>@else{{ $s->nome }}@endif<small class="d-block text-secondary">{{ collect([\App\Models\Fsl\Struttura::TIPI[$s->tipo], $s->settore, $s->sede])->filter()->join(', ') }}</small></td>
            <td>@include('scuola-lavoro.convenzioni.stato', ['c' => $s->ultima])@if ($s->ultima && in_array($s->ultima->stato, ['attiva', 'in_scadenza', 'scaduta'], true))<small class="d-block">{{ $s->ultima->stato === 'scaduta' ? 'dal' : 'fino al' }} {{ $s->ultima->al->format('d/m/Y') }}</small>@endif</td>
            <td>{{ $s->liberi === null ? 'Non indicati' : "{$s->liberi} su {$s->posti}" }}</td><td>{{ $s->referente }}@if ($s->email)<small class="d-block"><a href="mailto:{{ $s->email }}">{{ $s->email }}</a></small>@endif @if ($s->telefono)<small class="d-block">{{ $s->telefono }}</small>@endif</td></tr>@endforeach
    </x-tabella>
    @unless (request()->boolean('tutte'))<p class="mb-0"><a href="{{ route('scuola-lavoro.strutture.index', ['tutte' => 1]) }}">Mostra anche quelle non più attive</a></p>@endunless</x-scheda>
    @if (auth()->user()->dirigenza())<x-scheda titolo="Firma online delle aziende">
        <p>Il legale rappresentante riceve un collegamento a scadenza, firma la convenzione con firma digitale, carta d'identità elettronica o CNS e la ricarica. Il registro controlla firma, codice fiscale e documento. La firma su carta resta possibile.</p>
        @php($accesa = impostazione('fsl_firma_online') === '1')
        <p>Ora è <strong>{{ $accesa ? 'attiva' : 'spenta' }}</strong>.</p>
        <x-azione :url="route('scuola-lavoro.firma-online')" metodo="put" :dati="['attiva' => $accesa ? 0 : 1]" :conferma="$accesa ? 'I collegamenti già creati non si apriranno più. Disattivare?' : null">{{ $accesa ? 'Disattiva' : 'Attiva' }}</x-azione></x-scheda>@endif
    @if ($gestisce)<x-modale id="struttura" titolo="Nuova struttura" :azione="route('scuola-lavoro.strutture.store')" larga>@include('scuola-lavoro.strutture.campi', ['s' => null])</x-modale>@endif
</x-layout>
