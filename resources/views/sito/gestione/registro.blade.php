<x-layout titolo="Dati presi dal registro" :percorso="['Sito web' => route('gestione-sito.index')]">
    @include('sito.gestione.nav')
    <form method="post" action="{{ route('gestione-sito.registro') }}">@csrf @method('put')
        @if ($indirizzi)<x-scheda titolo="Indirizzi di albo e trasparenza" id="indirizzi">
            <p>Il protocollo del registro è spento, quindi questi due pulsanti del sito devono portare al servizio che usa ora la scuola.</p>
            <div class="row">@foreach ($indirizzi as $k => [$nome, $url, $atti])<x-campo :nome="'esterni['.$k.']'" :etichetta="$nome" tipo="url" :valore="$url" placeholder="https://" maxlength="500" :aiuto="$url ? null : ($atti ? 'Finché è vuoto il sito mostra gli atti già pubblicati dal registro: '.$atti.'.' : 'Finché è vuoto la pagina del sito resta senza atti.')" />@endforeach</div>
        </x-scheda>@endif
        <x-scheda titolo="Che cosa mostra il sito">
            @foreach ($parti as $k => [$nome, $aiuto, $si])@continue(in_array($k, \App\Services\Sito::CON_MODULO, true) && ! modulo($k))<div class="riga-ordinabile"><div class="flex-grow-1"><strong>{{ $nome }}</strong><br><span class="small text-secondary">{{ $aiuto }}@if ($k === 'circolari') Ora sono {{ $circolari }}.@elseif ($k === 'attivita') Ora sono {{ $attivita }}.@endif</span></div><x-spunta :nome="'parti['.$k.']'" etichetta="Mostra" :valore="$si" col="" :aria-label="'Mostra '.$nome" /></div>@endforeach
            <button class="btn btn-primary mt-4">Salva</button>
        </x-scheda>
    </form>
    <x-scheda titolo="Schede da creare"><p>Crea le schede che mancano per laboratori, palestre, percorsi di studio, dirigente e organi collegiali. Quelle già presenti non cambiano.</p><x-azione :url="route('gestione-sito.importa')" classe="btn btn-outline-primary btn-sm">Aggiungi dal registro</x-azione></x-scheda>
</x-layout>
