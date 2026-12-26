<x-layout titolo="Timbro sui PDF" :percorso="['Protocollo' => route('protocollo.index'), 'Impostazioni' => route('protocollo.impostazioni.index')]">
    <form method="post" action="{{ route('protocollo.impostazioni.timbro') }}" data-timbro>@csrf <input type="hidden" name="_method" value="put">
        <div class="row"><div class="col-lg-6">
            <x-scheda titolo="Timbro"><div class="row">
                <x-scelta nome="posizione" etichetta="Posizione" :opzioni="\App\Services\Segnatura::POSIZIONI" :valore="$t['posizione']" col="col-12" />
                <x-campo nome="corpo" etichetta="Grandezza" tipo="number" :valore="$t['corpo']" min="6" max="16" step="0.5" col="col-6" required />
                <x-campo nome="colore" etichetta="Colore" tipo="color" :valore="$t['colore']" col="col-6" />
                <x-campo nome="distanza" etichetta="Distanza dal bordo (mm)" tipo="number" :valore="$t['distanza']" min="2" max="25" col="col-6" required />
                <x-scelta nome="pagine" etichetta="Dove" :opzioni="['prima' => 'Solo prima pagina', 'tutte' => 'Tutte le pagine']" :valore="$t['pagine']" col="col-6" />
                <x-spunta nome="cornice" etichetta="Con la cornice" :valore="$t['cornice']" col="col-12" />
            </div></x-scheda>
            <x-scheda titolo="Codici di verifica"><div class="row"><x-spunta nome="contrassegno" etichetta="Aggiungi i codici QR in fondo all'ultima pagina" :valore="\App\Services\Contrassegno::attivo()" col="col-12" /></div>
                <p class="small text-secondary mb-0">Chi ha una copia stampata inquadra un codice e la confronta con l'originale. Dei documenti riservati si vedono solo numero, data e impronta. Il registro deve essere raggiungibile da internet.</p></x-scheda>
            <button class="btn btn-primary" data-salva>Salva</button>
            <button class="btn btn-outline-primary" formaction="{{ route('protocollo.impostazioni.timbro.prova') }}" formmethod="post" name="_method" value="post">Scarica una prova</button>
        </div><div class="col-lg-6">
            <x-scheda titolo="Esempio"><svg class="foglio-esempio" viewBox="0 0 210 297" role="img" aria-label="Esempio della prima pagina con il timbro" data-foglio>
                <rect width="210" height="297" class="foglio" />
                <g data-pagina><circle cx="105" cy="21" r="6" class="segno" /><rect x="65" y="31" width="80" height="4" class="segno" /><rect x="80" y="38" width="50" height="2.4" class="segno" /><rect x="14" y="46" width="182" height=".6" class="segno" />
                @foreach ([58, 72, 80, 88, 96, 104, 120, 128, 136, 144, 160, 168, 176] as $i => $y)<rect x="14" y="{{ $y }}" width="{{ $i === 0 ? 60 : 182 - ($i * 37 % 60) }}" height="2.6" class="segno" />@endforeach
                <rect x="120" y="215" width="70" height="2.6" class="segno" /></g>
                <g data-codici hidden>@for ($i = 0; $i < 5; $i++)<g transform="translate({{ 41 + $i * 27 }} 270)"><rect width="19" height="19" class="codice" /><path d="M2 2h5v5H2zM12 2h5v5h-5zM2 12h5v5H2zM9 3h2v4H9zM9 9h8v2H9zM12 13h3v4h-3zM3 9h4v1H3z" class="vuoto" /></g>@endfor</g>
                <g data-gruppo-timbro><rect data-cornice /><text data-testo-timbro text-anchor="middle" dominant-baseline="central">{{ $riga }}</text></g>
            </svg></x-scheda>
        </div></div>
    </form>
</x-layout>
