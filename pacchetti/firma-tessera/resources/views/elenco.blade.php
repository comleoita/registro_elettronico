@extends(config('firma-tessera.layout'))

@section('titolo', 'Documenti da firmare')

@section('contenuto')
    @if (session('firma-tessera'))<p class="avviso" role="status">{{ session('firma-tessera') }}</p>@endif
    @if ($errors->any())<p class="avviso errore" role="alert">{{ $errors->first() }}</p>@endif
    @if (! $fiscale)<p class="avviso errore">Nel tuo account manca il codice fiscale: serve per riconoscere la tua firma.</p>@endif

    @if ($daFirmare->isEmpty())
        <p>Nessun documento da firmare.</p>
    @else
        <form method="post" action="{{ route('firma-tessera.computer') }}" id="firma-insieme">@csrf</form>
        <ul>
            @foreach ($daFirmare as $f)
                <li>
                    <input type="checkbox" name="firme[]" value="{{ $f->id }}" form="firma-insieme" aria-label="Scegli {{ $f->documento->titolo }}" checked>
                    <a href="{{ route('firma-tessera.file', $f->id) }}"><strong>{{ $f->documento->titolo }}</strong></a>
                    <small>{{ $f->documento->dettaglio }} {{ $f->nota }}</small>
                    <details>
                        <summary>Firma con un altro programma o rifiuta</summary>
                        <form method="post" action="{{ route('firma-tessera.carica', $f->id) }}" enctype="multipart/form-data">@csrf
                            <label>PDF firmato o file .p7m <input type="file" name="file" accept=".pdf,.p7m" required></label>
                            <button>Controlla e salva</button>
                        </form>
                        <form method="post" action="{{ route('firma-tessera.rifiuta', $f->id) }}">@csrf
                            <label>Motivo <input name="motivo" maxlength="300" required></label>
                            <button>Rifiuta la firma</button>
                        </form>
                    </details>
                </li>
            @endforeach
        </ul>
        <button class="bottone" form="firma-insieme">Firma con la tessera</button>
        <p><small>Apri i documenti prima di firmarli.</small></p>
    @endif

    @if ($firmate->isNotEmpty())
        <h2>Firmati</h2>
        <ul>
            @foreach ($firmate as $f)
                <li>
                    <a href="{{ route('firma-tessera.file', $f->id) }}"><strong>{{ $f->documento->titolo }}</strong></a>
                    <small>{{ $f->documento->dettaglio }} firmato il {{ $f->firmata_il->format('d/m/Y H:i') }}{{ $f->certificato['revoca'] === 'valido' ? '' : '. Revoca non controllata' }}</small>
                </li>
            @endforeach
        </ul>
        @if ($firmate->hasPages())<p>
            @if ($firmate->previousPageUrl())<a href="{{ $firmate->previousPageUrl() }}">Più recenti</a>@endif
            @if ($firmate->nextPageUrl())<a href="{{ $firmate->nextPageUrl() }}">Precedenti</a>@endif
        </p>@endif
    @endif
@endsection
