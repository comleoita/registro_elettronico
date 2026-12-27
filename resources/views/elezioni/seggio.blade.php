<x-layout titolo="Vota con il codice">
    <div class="row justify-content-center"><div class="col-md-8 col-lg-5"><x-scheda>
        <p>Scrivi il codice che ti ha dato la commissione elettorale.</p>
        <div class="tagliandi-esempio">@foreach ($esempi as $esempio)
            @unless ($loop->first)<span class="oppure">O</span>@endunless
            <svg class="tagliando-esempio" viewBox="0 0 200 150" role="img" aria-label="Esempio del tagliando: il codice da scrivere è quello in grande, come {{ $esempio }}">
                <path d="M10 4h180v138l-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5-9 5-9-5z" class="foglio" />
                <rect x="62" y="14" width="76" height="8" class="segno" /><rect x="52" y="27" width="96" height="8" class="segno" />
                <rect x="42" y="43" width="116" height="4" class="segno" /><rect x="64" y="51" width="72" height="4" class="segno" />
                <rect x="70" y="64" width="60" height="3" class="segno" /><rect x="80" y="71" width="40" height="3" class="segno" />
                <rect x="20" y="82" width="160" height="32" rx="3" class="evidenza" /><text x="100" y="98.5" text-anchor="middle" dominant-baseline="central">{{ $esempio }}</text>
                <rect x="55" y="124" width="90" height="3" class="segno" />
            </svg>
        @endforeach</div>
        <form method="post" action="{{ route('elezioni.seggio.codice') }}">@csrf
            <div class="row"><x-campo nome="codice" etichetta="Codice" col="col-12" required autofocus autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" /></div>
            <button class="btn btn-primary w-100">Continua</button>
        </form>
    </x-scheda></div></div>
</x-layout>
