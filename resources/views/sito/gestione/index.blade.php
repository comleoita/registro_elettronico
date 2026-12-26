<x-layout titolo="Sito web">
    <x-slot:azioni><a class="btn btn-outline-primary btn-sm" href="{{ route('sito.home') }}">Apri il sito</a></x-slot:azioni>
    @include('sito.gestione.nav')
    <div @class(['alert', $attivo ? 'alert-success' : 'alert-warning'])>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <span>@if ($attivo)<strong>Il sito è in linea.</strong> Chi apre {{ url('/') }} senza accesso vede il sito.@else<strong>Il sito è spento.</strong> Puoi prepararlo con calma: per ora lo vede solo chi lo cura.@endif</span>
            @can('dirigente')<x-azione :url="route('gestione-sito.attiva')" metodo="put" :dati="['attivo' => $attivo ? 0 : 1]" :conferma="$attivo ? 'Spegnere il sito? I visitatori troveranno solo la pagina di accesso.' : 'Mettere in linea il sito? Lo vedrà chiunque.'" :classe="$attivo ? 'btn btn-outline-primary btn-sm' : 'btn btn-primary btn-sm'">{{ $attivo ? 'Spegni' : 'Metti in linea' }}</x-azione>@else @if (! $attivo)<span class="small">Lo mette in linea il dirigente scolastico.</span>@endif @endcan
        </div>
    </div>
    <ul class="scorciatoie">
        @foreach (['notizia' => 'Una novità con testo, foto e allegati', 'evento' => 'Una data nel calendario', 'documento' => 'Regolamenti, modulistica, carte della scuola', 'pagina' => 'Una pagina libera del sito', 'progetto' => 'Un progetto delle classi'] as $t => $n)
            <li><a href="{{ route('gestione-sito.contenuti.nuovo', $t) }}"><x-icona :nome="config('sito.tipi')[$t]['icona']" classe="icon-primary" /><strong>{{ config('sito.tipi')[$t]['articolo'] }}</strong><span>{{ $n }}</span></a></li>
        @endforeach
        <li><a href="{{ route('circolari.create') }}"><x-icona nome="circolari" classe="icon-primary" /><strong>Nuova circolare</strong><span>Con "Al sito web" va anche sul sito</span></a></li>
    </ul>
    <div class="row">
        <div class="col-lg-6">
            @if ($daApprovare->isNotEmpty())<x-scheda titolo="Da approvare"><ul class="da-fare">@foreach ($daApprovare as $c)<li><a href="{{ route('gestione-sito.contenuti.modifica', $c) }}">{{ $c->titolo }}</a> <span class="small text-secondary">di {{ $c->autore?->nominativo ?? 'utente eliminato' }}</span></li>@endforeach</ul></x-scheda>@endif
            <x-scheda titolo="Per completare il sito">@if ($daCompletare)<ul class="da-fare">@foreach ($daCompletare as $x)<li><a href="{{ $x['url'] }}">{{ $x['testo'] }}</a></li>@endforeach</ul>@else<p class="mb-0">Non manca nulla di obbligatorio.</p>@endif</x-scheda>
        </div>
        <div class="col-lg-6">
            <x-scheda titolo="Ultime modifiche"><ul class="da-fare">@foreach ($recenti as $c)<li><a href="{{ route('gestione-sito.contenuti.modifica', $c) }}">{{ $c->titolo }}</a> <span class="small text-secondary">{{ $c->tipo('nome') }}, {{ mb_strtolower(config('sito.stati')[$c->stato]) }}, {{ $c->updated_at->format('d/m/Y H:i') }}</span></li>@endforeach</ul></x-scheda>
            @if ($viste->isNotEmpty())<x-scheda titolo="Più lette"><ul class="da-fare">@foreach ($viste as $c)<li><a href="{{ $c->url }}">{{ $c->titolo }}</a> <span class="small text-secondary">{{ $c->visite }} {{ $c->visite === 1 ? 'visita' : 'visite' }}</span></li>@endforeach</ul></x-scheda>@endif
        </div>
    </div>
</x-layout>
