<x-layout titolo="Protocollo">
    @if ($gestisce)<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-posta">Carica la posta</button><a class="btn btn-primary btn-sm" href="{{ route('protocollo.nuovo') }}">Protocolla</a></x-slot:azioni> @endif
    @include('protocollo.nav')
    @if ($emergenza)<div class="alert alert-{{ $emergenza->oltre() ? 'danger' : 'warning' }}">Il registro di emergenza è aperto dal {{ $emergenza->dal->format('d/m/Y H:i') }}{{ $emergenza->oltre() ? ': dopo 24 ore serve un\'autorizzazione per proseguire' : '' }}. <a href="{{ route('protocollo.impostazioni.conservazione') }}">Apri</a></div>@endif
    @if ($tornate->isNotEmpty())
        <x-scheda titolo="Da riassegnare"><ul class="da-fare righe-protocollo">@foreach ($tornate as $a)
            <li><div><a href="{{ route('protocollo.show', $a->registrazione) }}"><strong>{{ $a->registrazione->vede(auth()->user()) ? $a->registrazione->oggetto : 'Documento riservato' }}</strong></a><br><small class="text-secondary">Prot. {{ $a->registrazione->numero_completo }}, rifiutato da {{ $a->chi }}: {{ $a->rifiuto_motivo }}</small></div></li>
        @endforeach</ul></x-scheda>
    @endif
    @if ($gestisce && $attese->isNotEmpty())
        <x-scheda :titolo="'Da protocollare ('.$attese->total().')'"><form method="post" action="{{ route('protocollo.attese.insieme') }}" id="insieme">@csrf</form>
            <ul class="da-fare righe-protocollo">@foreach ($attese as $a)
                @php($vede = $a->vede(auth()->user()))
                <li>@if ($a->origine_type)<input type="checkbox" form="insieme" name="attese[]" value="{{ $a->id }}" aria-label="Scegli {{ $vede ? $a->oggetto : 'documento riservato' }}">@else<span class="posto"></span>@endif
                    <div><strong>{{ $vede ? $a->oggetto : 'Documento riservato' }}</strong><br><small class="text-secondary">@if ($vede && ! $a->origine_type && ($da = $a->dati['corrispondenti'][0] ?? null))Da {{ $da['nome'] }}{{ ($da['recapito'] ?? null) && $da['recapito'] !== $da['nome'] ? ' ('.$da['recapito'].')' : '' }}<br>@endif{{ $a->nome_tipo }}, {{ mb_strtolower(config('protocollo.versi')[$a->verso]) }}, {{ $a->created_at->format('d/m/Y H:i') }}{{ $a->stato === 'in_coda' ? ', numero in arrivo' : '' }}</small>
                        @if ($a->ritardo)<br><small class="text-danger">Da registrare subito: {{ $a->ritardo === 1 ? 'un giorno lavorativo' : $a->ritardo.' giorni lavorativi' }} di ritardo</small>@endif @if ($a->errore)<br><small class="text-danger">Non riuscito: {{ $a->errore }}</small>@endif
                        @if ($vede && ! $a->origine_type)@if ($a->dati['testo'] ?? null)<p class="inizio-testo">{{ Str::limit(Str::squish($a->dati['testo']), 140) }}</p>@else<br>@endif @foreach ($a->dati['documenti'] ?? [] as $n => $f)@if ($f['mime'] === 'message/rfc822')@include('protocollo.file-eml', ['nome' => $f['nome'], 'visualizza' => route('protocollo.attese.visualizza', [$a, $n]), 'scarica' => route('protocollo.attese.file', [$a, $n])])@else <a class="small me-2" href="{{ route('protocollo.attese.file', [$a, $n]) }}">{{ $f['nome'] }}</a>@endif @endforeach @endif</div>
                    <span class="comandi">@if ($vede)<a class="btn btn-primary btn-xs" href="{{ route('protocollo.nuovo', ['attesa' => $a->id]) }}">{{ $a->origine_type ? 'Controlla' : 'Protocolla' }}</a> <button type="button" class="btn btn-link btn-xs" data-modale="#modale-scarta" data-dati="{{ json_encode(['azione' => route('protocollo.attese.scarta', $a), 'titolo' => 'Non protocollare']) }}">Non serve</button>@endif</span></li>
            @endforeach</ul>
            @if ($attese->contains(fn ($a) => $a->origine_type))<div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-primary btn-sm" form="insieme">Protocolla i documenti scelti</button><button type="button" class="btn btn-outline-primary btn-sm" data-spunta-tutti="insieme">Scegli tutti</button></div>@endif
            {{ $attese->links() }}</x-scheda>
    @endif
    @if ($mie->isNotEmpty())
        <x-scheda titolo="Assegnati"><ul class="da-fare righe-protocollo">@foreach ($mie as $a)
            <li><div><a href="{{ route('protocollo.show', $a->registrazione) }}"><strong>{{ $a->registrazione->vede(auth()->user()) ? $a->registrazione->oggetto : 'Documento riservato' }}</strong></a><br><small class="text-secondary">Prot. {{ $a->registrazione->numero_completo }}, {{ mb_strtolower(\App\Models\Protocollo\Assegnazione::PER[$a->per]) }}{{ $a->user_id === auth()->id() ? '' : ', '.$a->chi }}{{ $a->presa_il ? ', in carico a '.$a->presaDa?->nominativo : '' }}</small>@if ($a->nota)<br><small>{{ $a->nota }}</small>@endif</div>
                <span class="comandi">@if (! $a->presa_il)<x-azione :url="route('protocollo.assegnazione', [$a, 'prendi'])">Prendi in carico</x-azione>@endif <x-azione :url="route('protocollo.assegnazione', [$a, 'concludi'])" classe="btn btn-primary btn-xs">Fatto</x-azione></span></li>
        @endforeach</ul></x-scheda>
    @endif
    @if ($scadenze->isNotEmpty())
        <x-scheda titolo="In attesa di risposta"><ul class="da-fare righe-protocollo">@foreach ($scadenze as $r)
            <li><div><a href="{{ route('protocollo.show', $r) }}">{{ $r->vede(auth()->user()) ? $r->oggetto : 'Documento riservato' }}</a><br><small @class(['text-danger' => $r->rispondere_entro < today(), 'text-secondary' => $r->rispondere_entro >= today()])>Prot. {{ $r->numero_completo }}, rispondere entro il {{ $r->rispondere_entro->format('d/m/Y') }}</small></div>
                <span class="comandi"><a class="btn btn-outline-primary btn-xs" href="{{ in_array($r->mezzo, ['email', 'pec'], true) ? route('protocollo.posta.show', $r) : route('protocollo.nuovo', ['risposta' => $r->id]) }}">Rispondi</a></span></li>
        @endforeach</ul></x-scheda>
    @endif
    @if ($gare->isNotEmpty())
        <x-scheda titolo="Gare in busta chiusa"><ul class="da-fare">@foreach ($gare as $g)<li><a href="{{ route('protocollo.gare') }}">{{ $g->gara }}</a>, {{ $g->buste == 1 ? 'una busta' : $g->buste.' buste' }}<br><small class="text-secondary">Offerte entro il {{ $g->scade_il->format('d/m/Y H:i') }}</small></li>@endforeach</ul></x-scheda>
    @endif
    @if ($raccomandate->isNotEmpty())
        <x-scheda titolo="Raccomandate senza ricevuta di ritorno"><ul class="da-fare">@foreach ($raccomandate as $x)<li><a href="{{ route('protocollo.show', $x->registrazione) }}">{{ $x->numero }}</a>, spedita il {{ $x->spedita_il->format('d/m/Y') }}</li>@endforeach</ul></x-scheda>
    @endif
    @if ($tornate->isEmpty() && $gare->isEmpty() && $raccomandate->isEmpty() && (! $gestisce || $attese->isEmpty()) && $mie->isEmpty() && $scadenze->isEmpty())<x-scheda><p class="mb-0">Niente da fare: tutto è protocollato.</p></x-scheda>@endif
    @if ($gestisce)
        <x-modale id="modale-posta" titolo="Carica la posta" :azione="route('protocollo.attese.carica')" salva="Carica" file>
            <x-campo nome="posta[]" etichetta="Messaggi o file" tipo="file" col="col-12" multiple required aiuto="Dei messaggi salvati dalla posta (.eml), anche PEC, mittente, oggetto e allegati si leggono da soli. Massimo 20 MB per file." /></x-modale>
        <x-modale id="modale-scarta" titolo="Non protocollare" azione="" metodo="delete" salva="Togli dall'elenco"><x-campo nome="motivo" etichetta="Perché non va protocollato" maxlength="300" col="col-12" required aiuto="Il motivo resta nel registro delle attività. I file della posta vengono eliminati." /></x-modale>
    @endif
</x-layout>
