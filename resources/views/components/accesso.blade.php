@props(['id' => 'p'])
{{-- Modi di entrare nel registro: nella pagina di accesso e nella finestra del sito. Le schede compaiono solo se c'è una scelta. --}}
@php
    $metodi = app(\App\Services\MetodiAccesso::class)->attivi();
    $testi = [
        'spid' => ['Entra con SPID', 'SPID è l\'identità digitale con cui cittadini e imprese accedono ai servizi della Pubblica Amministrazione. Usa le credenziali che hai avuto dal tuo gestore di identità.', 'https://www.spid.gov.it/', 'Se non hai SPID, puoi scoprire come ottenerlo.'],
        'cie' => ['Entra con la CIE', 'Usa la tua Carta d\'Identità Elettronica: dal telefono con l\'app CieID, oppure dal computer con un lettore e il PIN della carta.', 'https://www.cartaidentita.interno.gov.it/', 'Come usare la CIE.'],
        'cns' => ['Entra con CNS', 'Usa la Carta Nazionale dei Servizi, per esempio la Tessera Sanitaria già attivata. Serve un computer con il lettore di smart card, il programma della carta e il PIN.', 'https://www.agid.gov.it/it/piattaforme/carta-nazionale-servizi', 'Che cos\'è la CNS.'],
        'google' => ['Entra con Google', 'Usa l\'account Google che ti ha dato la scuola, non quello personale.', null, null],
    ];
    $ministero = impostazione('spid_modo') !== 'propria';
    $schede = ['registro' => 'Credenziali della scuola'] + $metodi;
@endphp
<link rel="stylesheet" href="{{ risorsa('css/accesso.css') }}">
@if ($metodi)
<p class="accesso-invito">Scegli la modalità di accesso che preferisci. In ogni caso entri nella stessa utenza.</p>
<ul class="nav nav-tabs accesso-schede" role="tablist">
    @foreach ($schede as $k => $n)<li class="nav-item" role="presentation"><button type="button" @class(['nav-link', 'active' => $loop->first]) id="{{ $id }}-scheda-{{ $k }}" data-bs-toggle="tab" data-bs-target="#{{ $id }}-{{ $k }}" role="tab" aria-controls="{{ $id }}-{{ $k }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (! $loop->first) tabindex="-1" @endif>{{ $n }}</button></li>@endforeach
</ul>
@endif
<div @class(['tab-content' => $metodi])>
    <div @class(['tab-pane fade show active' => $metodi]) id="{{ $id }}-registro" @if ($metodi) role="tabpanel" aria-labelledby="{{ $id }}-scheda-registro" @endif>
        <form method="post" action="{{ route('login') }}">@csrf
            <div class="row">
                <x-campo nome="username" etichetta="Nome utente, email o codice fiscale" col="col-12" required autocomplete="username" :autofocus="$id === 'p'" />
                <x-campo nome="password" etichetta="Password" tipo="password" col="col-12" required autocomplete="current-password" />
            </div>
            <div class="accesso-piede"><a href="{{ route('recupero.form') }}">Hai dimenticato la password?</a><button class="btn btn-primary">Accedi</button></div>
        </form>
        <p class="small text-secondary mt-3 mb-0">Le credenziali sono rilasciate dalla segreteria.</p>
    </div>
    @foreach ($metodi as $k => $n)
    <div class="tab-pane fade" id="{{ $id }}-{{ $k }}" role="tabpanel" aria-labelledby="{{ $id }}-scheda-{{ $k }}">
        <p>{{ $testi[$k][1] }}</p>
        @if ($ministero && in_array($k, ['spid', 'cie'], true))<p>Si apre la pagina del Ministero dell'Istruzione e del Merito: {{ $k === 'spid' ? 'lì scegli il tuo gestore SPID' : 'lì scegli la CIE' }}.</p>@endif
        @if ($testi[$k][2])<p>{{ $testi[$k][3] }} <a href="{{ $testi[$k][2] }}">Maggiori informazioni</a></p>@endif
        <div class="accesso-piede">
            @if ($k === 'spid')<a class="accesso-marchio accesso-spid" href="{{ route('accesso.esterno', $k) }}"><span class="simbolo"><img src="{{ risorsa('svg/accesso/spid-ico-circle-bb.svg') }}" alt=""></span><span class="testo">Entra con SPID</span></a>
            @elseif ($k === 'cie')<a class="accesso-marchio" href="{{ route('accesso.esterno', $k) }}"><img src="{{ risorsa('svg/accesso/entra-con-cie.svg') }}" alt="Entra con CIE" width="230" height="46"></a>
            @elseif ($k === 'cns')<a class="accesso-marchio accesso-cns" href="{{ route('accesso.esterno', $k) }}"><span class="simbolo"><img src="{{ risorsa('svg/accesso/cns.svg') }}" alt=""></span><span class="testo">Entra con CNS</span></a>
            @else<a class="btn btn-primary btn-icon" href="{{ route('accesso.esterno', $k) }}"><svg class="icon icon-white" aria-hidden="true"><use href="{{ risorsa('svg/registro.svg') }}#reg-accesso-esterno"></use></svg><span>{{ $testi[$k][0] }}</span></a>
            @endif
        </div>
    </div>
    @endforeach
</div>
