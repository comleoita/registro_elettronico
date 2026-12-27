@props(['corso', 'scheda' => null, 'gestisce' => false, 'titolo' => null, 'percorso' => []])
{{-- Cornice delle pagine di un corso: fascia colorata, schede e il pulsante per aggiungere contenuti. --}}
@php
    $famiglia = auth()->user()->famiglia();
    $schede = ['show' => 'Bacheca', 'lezioni' => 'Lezioni', 'compiti' => 'Compiti', 'persone' => 'Persone', 'valutazioni' => 'Valutazioni'];
@endphp
<x-layout :titolo="$titolo ?? $corso->nome" :percorso="['Classe virtuale' => route('corsi.index')] + ($titolo ? [$corso->nome => route('corsi.show', $corso)] : []) + $percorso">
    @isset($azioni)<x-slot:azioni>{{ $azioni }}</x-slot:azioni> @elseif ($gestisce && $scheda)
        <x-slot:azioni>
            <div class="dropdown corso-aggiungi">
                <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">Aggiungi <x-icona nome="expand" classe="icon-xs icon-white" /></button>
                <div class="dropdown-menu dropdown-menu-end"><div class="link-list-wrapper"><ul class="link-list">
                    @foreach ([['circolari', 'Annuncio', route('corsi.show', $corso).'#nuovo-annuncio'], ['materiali', 'Lezione o materiale', route('corsi.aggiungi', [$corso, 'materiale'])], ['compiti', 'Compito', route('corsi.aggiungi', [$corso, 'compito'])], ['consultazioni', 'Quiz', route('corsi.aggiungi', [$corso, 'quiz'])], ['archivio-registri', 'Riusa da un altro corso', route('corsi.riusa', $corso)]] as [$i, $n, $url])
                        <li><a class="dropdown-item list-item" href="{{ $url }}"><x-icona :nome="$i" classe="icon-primary icona-voce" /><span>{{ $n }}</span></a></li>
                    @endforeach
                </ul></div></div>
            </div>
        </x-slot:azioni>
    @endif
    <div class="corso-testa" style="--tinta: {{ $corso->tinta }}">
        <strong>{{ $corso->sottotitolo }}</strong>
        <span>{{ $corso->docenti()->reject(fn ($d) => $d->sostegno)->map(fn ($d) => $d->user->nominativo)->take(4)->join(', ') }}</span>
        @if ($corso->descrizione)<small>{{ $corso->descrizione }}</small>@endif
        @if ($gestisce && $scheda)<button type="button" class="btn btn-link btn-xs" data-modale="#modale-corso">Personalizza</button>@endif
    </div>
    <nav class="corso-schede" aria-label="Sezioni del corso"><ul>
        @foreach ($schede as $k => $n)<li><a href="{{ route('corsi.'.$k, $corso) }}" @if ($scheda === $k) aria-current="page" @endif>{{ $n }}</a></li>@endforeach
    </ul></nav>
    @unless ($corso->scrivibile())
        <div class="alert alert-info">{{ $corso->archiviato_il ? 'Il corso è archiviato' : 'Il corso è dell\'anno scolastico '.$corso->annoScolastico->nome }}: si può solo consultare.</div>
    @endunless
    {{ $slot }}
    @if ($gestisce && $scheda)
        <x-modale id="modale-corso" titolo="Personalizza il corso" :azione="route('corsi.aggiorna', $corso)" metodo="put">
            <x-campo nome="titolo" etichetta="Nome" :valore="$corso->titolo" col="col-12" maxlength="120" :required="$corso->libero()" :aiuto="$corso->libero() ? null : 'Vuoto: il nome della materia.'" />
            <x-campo nome="descrizione" etichetta="Descrizione breve" :valore="$corso->descrizione" col="col-12" maxlength="255" />
            <fieldset class="col-12 mb-4"><legend class="h6">Colore</legend><div class="corso-colori">
                @foreach ([210 => 'Blu', 185 => 'Turchese', 150 => 'Verde', 95 => 'Verde chiaro', 45 => 'Ocra', 22 => 'Arancione', 0 => 'Rosso', 325 => 'Rosa', 275 => 'Viola'] as $t => $n)
                    <label style="--tinta: {{ $t }}" title="{{ $n }}"><input type="radio" name="colore" value="{{ $t }}" @checked($corso->colore === $t)><span class="visually-hidden">{{ $n }}</span></label>
                @endforeach
            </div></fieldset>
            <x-spunta nome="commenti" etichetta="Gli studenti possono commentare gli annunci" :valore="$corso->commenti" col="col-12" />
        </x-modale>
    @endif
</x-layout>
