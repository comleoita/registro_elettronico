<x-layout titolo="Conferma l'importazione" :percorso="['Importa da LAMPSchool' => route('lampschool.index'), $i->nome_anno => route('lampschool.mostra', $i)]">
    @php($giorno = $i->fino->format('d/m/Y'))
    <x-scheda titolo="Che cosa si cancella dal registro">
        @if ($togliere)<p>Queste registrazioni dell'anno {{ $i->nome_anno }}, dall'inizio fino al {{ $giorno }}, si cancellano e sono sostituite da quelle di LAMPSchool:</p><ul>@foreach ($togliere as $k => $n)<li>{{ $k }}: <strong>{{ $n }}</strong></li>@endforeach</ul>
        @else<p>Per l'anno {{ $i->nome_anno }}, fino al {{ $giorno }}, il registro non contiene lezioni, voti, presenze, note o scrutini da cancellare.</p>@endif
        <p class="mb-0">Restano le persone, le classi, l'agenda, le circolari, il protocollo, i PDF già archiviati e gli altri anni scolastici.</p>
    </x-scheda>
    <form method="post" action="{{ route('lampschool.avvia', $i) }}" data-conferma="Ultima conferma: cancellare i dati del registro fino al {{ $giorno }} e copiare quelli di LAMPSchool?">@csrf
        <x-scheda titolo="Conferma"><div class="row">
            <x-spunta nome="capito" :etichetta="'Ho capito che i dati del registro fino al '.$giorno.' si cancellano'" col="col-12 mb-3" required />
            @if ($automatica)<p>Prima di cominciare il registro fa da solo una copia di sicurezza.</p>@else<x-spunta nome="copia_fatta" etichetta="Ho una copia recente del database del registro" col="col-12 mb-3" required />@endif
            <x-campo nome="data" etichetta="Scrivi di nuovo la data" tipo="date" required /></div>
            <button class="btn btn-danger">Cancella e importa</button> <a class="btn btn-outline-primary" href="{{ route('lampschool.mostra', $i) }}">Torna alle scelte</a></x-scheda>
    </form>
</x-layout>
