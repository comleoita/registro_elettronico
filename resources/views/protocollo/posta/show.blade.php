@php($oggetto = $ultimo ? preg_replace('/^((re|r|risposta)\s*:\s*)+/iu', '', $ultimo->oggetto) : $aperta->oggetto)
<x-layout :titolo="$oggetto" :percorso="['Protocollo' => route('protocollo.index'), 'Posta' => route('protocollo.posta', $aperta->verso === 'uscita' ? 'inviata' : 'ricevuta')]">
    @if ($ultimo && $caselle)<x-slot:azioni><a class="btn btn-primary btn-sm" href="#rispondi">Rispondi</a></x-slot:azioni> @endif
    @foreach ($messaggi as ['r' => $r, 'spedito' => $m, 'testo' => $testo])
        <x-scheda :class="'messaggio messaggio-'.$r->verso">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3"><div><strong>{{ $r->verso === 'uscita' ? 'A: ' : '' }}{{ $r->controparte ?: 'Mittente sconosciuto' }}</strong>@if ($r->fiscali)<small class="fiscale">{{ $r->fiscali }}</small>@else<br>@endif<small class="text-secondary">{{ ($q = $r->arrivata_il ?? $r->registrata_il)->format($q->format('Hi') === '0000' ? 'd/m/Y' : 'd/m/Y H:i') }}{{ $r->mezzo === 'pec' ? ', PEC' : '' }}</small></div>
                <a class="numero-messaggio" href="{{ route('protocollo.show', $r) }}">Prot. {{ $r->numero_completo }}{{ $r->annullata_il ? ' (annullato)' : '' }}</a></div>
            @if ($m)<div class="testo-email">{!! $m->testo !!}</div>@elseif ($testo)<p class="testo-libero mb-0">{{ $testo }}</p>@else<p class="mb-0 text-secondary">Il testo è nei file della registrazione.</p>@endif
            @php($file = $r->documenti->reject(fn ($d) => $m ? $d->principale || $d->nota : $d->mime === 'message/rfc822'))
            @if ($file->isNotEmpty())<ul class="allegati-email">@foreach ($file as $d)<li><a href="{{ route('protocollo.documento', $d) }}">{{ $d->nome }}</a> <small class="text-secondary">{{ $d->peso }}</small></li>@endforeach</ul>@endif
            @if ($m)<ul class="invii-email">@foreach ($m->invii as $i)<li><span class="stato stato-posta-{{ $i->stato }}">{{ \App\Models\Protocollo\Invio::STATI[$i->stato] }}</span> {{ $i->indirizzo }}@if ($quando = $i->esito_il ?? $i->inviato_il) <small class="text-secondary">{{ $quando->format('d/m/Y H:i') }}</small>@endif @if ($i->errore)<br><small class="text-danger">{{ $i->errore }}</small>@endif @if ($i->ripetibile() && ! $r->annullata_il)<x-azione :url="route('protocollo.posta.riprova', $i)">Riprova</x-azione>@endif</li>@endforeach</ul>@endif
        </x-scheda>
    @endforeach
    @if ($ultimo && $caselle)
        <form method="post" action="{{ route('protocollo.posta.invia') }}" enctype="multipart/form-data" id="rispondi">@csrf<input type="hidden" name="risposta" value="{{ $ultimo->id }}">
            <x-scheda titolo="Rispondi"><div class="row pt-3">@include('protocollo.posta.campi', ['oggetto' => \Illuminate\Support\Str::limit("Re: $oggetto", 240), 'da' => $ultimo->mezzo === 'pec' && isset($caselle['pec']) ? 'pec' : array_key_first($caselle), 'voce' => $ultimo->voce_id, 'riservata' => $ultimo->eRiservata()])</div></x-scheda>
            <button class="btn btn-primary">Protocolla e invia</button> <span class="small text-secondary ms-2">Prende un numero in uscita, collegato al messaggio.</span></form>
    @elseif (! $caselle)<div class="alert alert-info">Per rispondere da qui va configurato l'invio in Impostazioni, Posta elettronica.</div>@endif
</x-layout>
