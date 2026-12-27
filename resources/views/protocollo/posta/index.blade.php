<x-layout titolo="Posta" :percorso="['Protocollo' => route('protocollo.index')]">
    <x-slot:azioni>@if ($legge)<x-azione :url="route('protocollo.posta.aggiorna')" classe="btn btn-outline-primary btn-sm">Leggi la posta</x-azione>@endif @if ($spedisce)<a class="btn btn-primary btn-sm" href="{{ route('protocollo.posta.scrivi') }}">Scrivi</a>@endif</x-slot:azioni>
    @include('protocollo.nav')
    @unless ($spedisce && $legge)<div class="alert alert-info">@if (! $legge && ! $spedisce)Le caselle della scuola non sono ancora collegate.@elseif (! $legge)La posta in arrivo non è ancora collegata.@else L'invio non è ancora configurato.@endif @if (auth()->user()->can('dirigenza'))<a href="{{ url('/impostazioni/posta') }}">Apri Posta elettronica</a>@else Lo configura la dirigenza da Impostazioni, Posta elettronica.@endif</div>@endunless
    <div class="posta-cartelle" role="group" aria-label="Cartelle">@foreach (['arrivo' => 'Da protocollare'.($nuovi ? " ($nuovi)" : ''), 'ricevuta' => 'Ricevute', 'inviata' => 'Inviate'] as $k => $n)<a @class(['btn btn-sm', 'btn-primary' => $cartella === $k, 'btn-outline-primary' => $cartella !== $k]) href="{{ route('protocollo.posta', $k) }}" @if ($cartella === $k) aria-current="page" @endif>{{ $n }}</a>@endforeach</div>
    <form class="cerca-protocollo mb-3"><label class="visually-hidden" for="cerca-posta">Cerca nella posta</label><input type="search" class="form-control" id="cerca-posta" name="q" value="{{ request('q') }}" placeholder="{{ $cartella === 'arrivo' ? 'Oggetto' : 'Numero, oggetto o nome' }}"><button class="btn btn-primary btn-sm">Cerca</button></form>
    <x-scheda>
        <ul class="da-fare righe-protocollo">@forelse ($righe as $r)
            @php($vede = $r->vede(auth()->user()))
            @if ($cartella === 'arrivo')
                @php($da = $r->dati['corrispondenti'][0] ?? [])
                <li><div>@if ($vede)<a href="{{ route('protocollo.nuovo', ['attesa' => $r->id]) }}"><strong>{{ $r->oggetto }}</strong></a><br><small class="text-secondary">{{ $da['nome'] ?? '' }}, {{ $r->created_at->format('d/m/Y H:i') }}{{ ($r->dati['mezzo'] ?? '') === 'pec' ? ', PEC' : '' }}</small>@if ($r->dati['testo'] ?? null)<p class="inizio-testo">{{ Str::limit(Str::squish($r->dati['testo']), 140) }}</p>@endif @else<strong>Documento riservato</strong>@endif</div></li>
            @else
                <li><div>@if ($vede)<a href="{{ route('protocollo.posta.show', $r) }}"><strong>{{ $r->oggetto }}</strong></a>@else<strong>Riservato</strong>@endif<br><small class="text-secondary">{{ $vede ? $r->controparte.', ' : '' }}prot. {{ $r->numero_completo }}, {{ $r->registrata_il->format('d/m/Y H:i') }}{{ $r->mezzo === 'pec' ? ', PEC' : '' }}</small>@if ($vede && $r->fiscali)<small class="fiscale">{{ $r->fiscali }}</small>@endif</div>
                    <span class="comandi">@if ($r->annullata_il)<span class="badge bg-danger">Annullato</span>@elseif ($cartella === 'ricevuta' && $r->risposta_il)<span class="stato">Risposto</span>@elseif ($invii->has($r->id))@foreach ($invii[$r->id]->invii->countBy('stato') as $s => $n)<span class="stato stato-posta-{{ $s }}">{{ \App\Models\Protocollo\Invio::STATI[$s] }}{{ $n > 1 ? " ($n)" : '' }}</span>@endforeach @endif</span></li>
            @endif
        @empty<li>{{ request('q') ? 'Nessun messaggio trovato.' : 'Nessun messaggio.' }}</li>@endforelse</ul>{{ $righe->links() }}
    </x-scheda>
</x-layout>
