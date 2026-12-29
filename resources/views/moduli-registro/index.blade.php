<x-layout titolo="Moduli del registro">
    <p>Scegli quali parti usa la scuola. Un modulo disattivo sparisce per tutti, ma i dati restano: se lo riattivi ritrovi tutto.</p>
    @if ($mancano)<div class="alert alert-warning">Sul sito {{ count($mancano) === 1 ? 'manca l\'indirizzo del pulsante' : 'mancano gli indirizzi dei pulsanti' }} {{ implode(' e ', $mancano) }}. <a href="{{ route('gestione-sito.registro') }}#indirizzi">Scrivili ora</a></div>@endif
    <section class="scheda moduli-registro">
        @foreach ($moduli as $k => $m)
            <div class="riga-ordinabile" id="modulo-{{ $k }}"><x-icona :nome="$m['icona']" classe="icon-primary" />
                <div class="flex-grow-1"><h2 class="h6 mb-1">{{ $m['nome'] }} <span class="badge {{ $m['acceso'] ? 'bg-success' : 'bg-secondary' }}">{{ $m['acceso'] ? 'ATTIVO' : 'DISATTIVO' }}</span>@if ($m['sviluppo']) <span class="badge bg-warning">IN SVILUPPO</span>@endif</h2>
                    <p class="small mb-0">{{ $m['testo'] }}@if ($k === 'sito' && $m['acceso'] && ! $inLinea) Non è ancora in linea: si pubblica da <a href="{{ route('gestione-sito.index') }}">Sito web</a>.@endif</p>
                    @if ($m['blocco'])<p class="small text-secondary mb-0">{{ $m['blocco'] }}</p>@endif</div>
                @if ($m['manca'])<span class="small text-secondary">Richiede {{ $m['manca'] }}</span>
                @elseif (! $m['acceso'] && $m['sviluppo'])<button type="button" class="btn btn-primary btn-sm" data-modale="#attiva-{{ $k }}">Attiva<span class="visually-hidden"> {{ $m['nome'] }}</span></button>
                @elseif (! $m['acceso'])<x-azione :url="route('impostazioni.moduli.imposta', $k)" metodo="put" :dati="['acceso' => 1]" classe="btn btn-primary btn-sm">Attiva<span class="visually-hidden"> {{ $m['nome'] }}</span></x-azione>
                @elseif (! $m['blocco'])<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#disattiva-{{ $k }}">Disattiva<span class="visually-hidden"> {{ $m['nome'] }}</span></button>@endif
            </div>
        @endforeach
    </section>
    @if ($esclusi)<p class="small text-secondary mt-3">Non compare: {{ implode(', ', $esclusi) }}. Riguarda solo la secondaria di II grado, che questa scuola non ha. Il tipo di scuola si cambia da <a href="{{ route('impostazioni.plessi') }}">Plessi</a>.</p>@endif
    @foreach ($moduli as $k => $m)@if (! $m['acceso'] && $m['sviluppo'] && ! $m['manca'])
        <x-modale :id="'attiva-'.$k" :titolo="'Attivare '.$m['nome'].'?'" :azione="route('impostazioni.moduli.imposta', $k)" metodo="put" salva="Attiva comunque">
            <input type="hidden" name="acceso" value="1">
            <div class="col-12"><div class="alert alert-warning"><strong>{{ \App\Support\ModuliRegistro::AVVISO }}</strong></div><p class="mb-0">Può contenere errori e problemi di sicurezza: provalo solo con dati inventati. Puoi disattivarlo quando vuoi.</p></div>
        </x-modale>
    @endif @endforeach
    @foreach ($moduli as $k => $m)@if ($m['acceso'] && ! $m['blocco'])
        <x-modale :id="'disattiva-'.$k" :titolo="'Disattivare '.$m['nome'].'?'" :azione="route('impostazioni.moduli.imposta', $k)" metodo="put" salva="Disattiva">
            <input type="hidden" name="acceso" value="0">
            <div class="col-12"><p>Che cosa cambia:</p><ul>@foreach ($m['conseguenze'] as $x)<li>{{ $x }}</li>@endforeach</ul><p class="mb-0">Non si cancella nulla: puoi riattivarlo quando vuoi.</p></div>
        </x-modale>
    @endif @endforeach
</x-layout>
