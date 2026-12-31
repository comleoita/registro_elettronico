@php
    $t = $c->tipo();
    $vista = fn (string $v, array $d = []) => view("sito.parti.$v", $d + ['c' => $c])->render();
    $elenco = fn ($lista, $el = null) => $lista->isEmpty() ? '' : $vista('collegati', ['lista' => $lista, 'elemento' => $el]);
    $uno = fn (string $campo) => $elenco(collect([$c->collegato($campo)])->filter());
    $contatti = $c->dato('telefono') || $c->dato('email') || $c->dato('pec') ? $vista('contatti') : '';
    $testo = fn (string $k) => $c->dato($k) ? '<p>'.e($c->dato($k)).'</p>' : '';
    // Titolo => [testo già pulito, attributo per gli strumenti di controllo].
    $s = match ($c->tipo) {
        'servizio' => ['Cos\'è' => [$c->testo, 'service-what-is'], 'A cosa serve' => [$c->dato('scopo'), 'used-for'],
            'Come si accede al servizio' => [$c->dato('accesso').($c->dato('link') && ! $c->dato('sospeso') ? '<p><a class="btn btn-primary" data-element="service-generic-access" href="'.e(str_starts_with($c->dato('link'), '/') ? url($c->dato('link')) : $c->dato('link')).'">'.e($c->dato('link_nome') ?: 'Vai al servizio').'</a></p>' : ''), null],
            'Cosa serve' => [$c->dato('occorrente'), 'service-needed'], 'Tempi e scadenze' => [$c->dato('scadenze'), 'service-calendar-text'], 'Casi particolari' => [$c->dato('casi'), null],
            'Contatti' => [$contatti, 'service-more-info'], 'Ufficio responsabile' => [$uno('struttura'), 'structures'], 'Dove' => [$uno('sede'), null]],
        'percorso' => ['Cos\'è' => [$c->testo, 'service-what-is'], 'A cosa serve' => [$c->dato('scopo'), 'used-for'], 'Quadro orario' => [($i = $c->indirizzoStudi()) && app(\App\Services\Sito::class)->mostra('quadri') ? $vista('quadro', ['i' => $i]) : '', null], 'Come si accede' => [$c->dato('accesso'), null], 'Contatti' => [$contatti, null], 'Struttura responsabile' => [$uno('struttura'), 'structures'], 'Sede' => [$uno('sede'), null]],
        'luogo' => ['Descrizione' => [$c->testo, null], 'Indirizzo' => [($ind = trim($c->dato('indirizzo').' '.$c->dato('citta'))) ? '<p>'.e(implode(', ', array_filter([$c->dato('indirizzo'), $c->dato('citta')]))).'<br><a href="https://www.openstreetmap.org/search?query='.e(rawurlencode($ind)).'" data-element="location-link">Apri nella mappa</a></p>' : '', null], 'Modalità di accesso' => [$c->dato('accesso'), null], 'Orario per il pubblico' => [$c->dato('orari'), null], 'Posti' => [$testo('posti'), null], 'Contatti' => [$contatti, null], 'Fa parte di' => [$uno('parte_di'), null], 'Gestito da' => [$uno('struttura'), null], 'Spazi' => [$elenco($c->citatoDa('luogo', 'parte_di')), null], 'Strutture in questa sede' => [$elenco($c->citatoDa('struttura', 'sede')), 'structures']],
        'struttura' => ['Cosa fa' => [$c->testo, null], 'Responsabile' => [$uno('responsabile'), null], 'Persone' => [$elenco($c->collegati('persone')), null], 'Servizi' => [$elenco($c->citatoDa('servizio', 'struttura'), 'service-link'), null], 'Orario di ricevimento' => [$c->dato('orari'), null], 'Contatti' => [$contatti, null], 'Sede' => [$uno('sede'), null], 'Documenti' => [$elenco($c->citatoDa('documento', 'struttura')->take(6)), null]],
        'persona' => ['Ruolo' => [$testo('ruolo'), null], 'Incarico' => [$testo('incarico'), null], 'Materie insegnate' => [$testo('materie'), null], 'Biografia' => [$c->testo, null], 'Orario di ricevimento' => [$testo('orari'), null], 'Contatti' => [$contatti, null], 'Responsabile di' => [$elenco($c->citatoDa('struttura', 'responsabile')), null], 'Fa parte di' => [$elenco($c->citatoDa('struttura', 'persone')), null], 'Progetti' => [$elenco($c->citatoDa('progetto', 'persone')), null]],
        'documento' => ['Descrizione' => [$c->testo, null]],
        'progetto' => ['Descrizione' => [$c->testo, null], 'Obiettivi' => [$c->dato('obiettivi'), null], 'Periodo' => [$c->periodo ? '<p>'.e($c->periodo).'</p>' : '', null], 'Classi e partecipanti' => [$testo('partecipanti'), null], 'Risultati' => [$c->dato('risultati'), null], 'Organizzato da' => [$elenco($c->collegati('persone')), null], 'Luogo' => [$uno('luogo'), null]],
        'scheda' => ['Obiettivi' => [$c->dato('obiettivi'), null], 'Materia' => [$testo('materia'), null], 'Classi a cui si rivolge' => [$testo('classi'), null], 'Tempo necessario' => [$testo('durata'), null], 'Cosa serve' => [$c->dato('occorrente'), null], 'Attività' => [$c->testo, null], 'Verifica dell\'apprendimento' => [$c->dato('verifica'), null]],
        'evento' => ['Quando' => ['<p>'.e($c->periodo).'</p>', null], 'Descrizione' => [$c->testo, null], 'Luogo' => [$uno('luogo').$testo('dove'), null], 'A chi è rivolto' => [$testo('destinatari'), null], 'Costo' => [$testo('costo'), null], 'Partecipa' => [$c->dato('link') ? '<p><a class="btn btn-primary" href="'.e($c->dato('link')).'">Prenota o partecipa</a></p>' : '', null], 'Contatti' => [$contatti, null]],
        default => [],
    };
    if ($c->dato('video')) { $s['Video'] = [$vista('video', ['url' => $c->dato('video')]), null]; }
    if ($c->galleria->isNotEmpty()) { $s['Foto'] = [$vista('galleria', ['foto' => $c->galleria]), null]; }
    if ($c->allegati->isNotEmpty() || $c->dato('protocollo') || $c->tipo === 'documento') {
        $s['Documenti'] = [($c->allegati->isNotEmpty() ? $vista('file', ['file' => $c->allegati]) : '').($c->tipo === 'documento' && $c->dato('link') ? '<p><a href="'.e($c->dato('link')).'">Apri il documento</a></p>' : ''), null];
    }
    if ($c->tipo === 'documento') { $s['Informazioni'] = [$vista('atto'), null]; $s['Ufficio responsabile'] = [$uno('struttura'), null]; }
    if ($figli->isNotEmpty()) { $s['In questa sezione'] = [$elenco($figli), null]; }
    $s = array_filter($s, fn ($x) => trim((string) $x[0]) !== '');
    // Notizie e pagine hanno un testo unico, senza titoletto né indice.
    $libero = in_array($c->tipo, ['notizia', 'pagina'], true);
    $note = (string) $c->id === (string) impostazione('sito_pagina_note');
    $su = $c->tipo === 'pagina' ? collect() : null;
    for ($p = $c->genitore, $n = 0; $su !== null && $p && $n < 5; $p = $p->genitore, $n++) { $su->prepend($p->url, $p->titolo); }
    $percorso = $su !== null ? $su->all() : [$t['plurale'] => url($t['percorso'])];
    if ($c->tipo === 'servizio') { $percorso = []; }
    $condividi = ['Facebook' => 'https://www.facebook.com/sharer/sharer.php?u=', 'WhatsApp' => 'https://wa.me/?text=', 'Telegram' => 'https://t.me/share/url?url=', 'LinkedIn' => 'https://www.linkedin.com/sharing/share-offsite/?url='];
@endphp
<x-sito.pagina :titolo="$c->titolo" :sezione="$c->sezione" :percorso="$percorso" :descrizione="$c->abstract" :immagine="$c->copertina?->indirizzo" :privata="$c->visibilita !== 'tutti' || $anteprima" :aggiornata="$c->updated_at" :contenuto="$c">
    @if ($anteprima)<div class="container"><p class="sito-nascosto">{{ $c->scaduto() ? 'Contenuto scaduto: i visitatori non lo vedono.' : 'Anteprima: non è ancora visibile sul sito.' }}</p></div>@endif
    <x-sito.testata :titolo="$c->titolo" :elemento="$c->tipo === 'servizio' ? 'service-title' : null">
        @if ($c->sommario)<p class="lead" @if ($c->tipo === 'servizio') data-element="service-description" @endif>{{ $c->sommario }}</p>@endif
        <p class="small mb-2">@if ($c->categoria)<span @if ($c->tipo === 'servizio') data-element="service-type" @endif>{{ $c->categoria }}</span>@endif @if ($c->tipo === 'notizia') - {{ $c->data->locale('it')->translatedFormat('j F Y') }}@endif @if ($c->tipo === 'progetto' && $c->dato('stato')) - {{ $c->dato('stato') }}@endif @if ($c->visibilita !== 'tutti')<span class="badge bg-secondary">{{ config('sito.visibilita')[$c->visibilita] }}</span>@endif</p>
        @if ($c->dato('sospeso'))<div class="alert alert-warning">Servizio sospeso: {{ $c->dato('sospeso') }}</div>@endif
        <div class="sito-azioni non-stampare"><button type="button" data-stampa><x-sito.icona nome="print" /> Stampa</button><details><summary><x-sito.icona nome="share" /> Condividi</summary><ul><li><button type="button" data-copia>Copia l'indirizzo</button></li><li><a href="mailto:?subject={{ rawurlencode($c->titolo) }}&amp;body={{ rawurlencode($c->url) }}">Email</a></li>@foreach ($condividi as $n => $url)<li><a href="{{ $url.rawurlencode($c->url) }}" rel="noopener">{{ $n }}</a></li>@endforeach</ul></details>
            @if (auth()->user() && $c->cura(auth()->user()))<a href="{{ route('gestione-sito.contenuti.modifica', $c) }}">Modifica</a>@endif</div>
        <x-slot:lato>@if ($c->argomenti->isNotEmpty())<h2 class="h6">Argomenti</h2>@include('sito.parti.argomenti', ['argomenti' => $c->argomenti])@endif</x-slot:lato>
    </x-sito.testata>
    @if ($c->copertina)<div class="container"><img class="sito-figura" src="{{ $c->copertina->indirizzo }}" alt="{{ $c->copertina->descrizione }}"></div>@endif
    <div class="container py-4"><div class="row">
        @if (! $libero && count($s) > 2)<nav class="col-lg-3 sito-indice non-stampare" aria-label="Indice della pagina" data-element="page-index"><h2 class="h6">Indice</h2><ul>@foreach (array_keys($s) as $n)<li><a href="#{{ \Illuminate\Support\Str::slug($n) }}">{{ $n }}</a></li>@endforeach</ul></nav>@endif
        <div @class([! $libero && count($s) > 2 ? 'col-lg-9' : 'col-lg-10'])>
            @if ($libero && $c->testo)<div class="sito-testo" @if ($note) data-element="legal-notes-body" @endif>{!! \App\Support\VideoEsterno::nelTesto($c->testo) !!}</div>@endif
            @foreach ($s as $n => [$html, $el])<section class="sito-sezione" id="{{ \Illuminate\Support\Str::slug($n) }}"><h2>{{ $n }}</h2><div class="sito-testo" @if ($el) data-element="{{ $el }}" @endif>{!! \App\Support\VideoEsterno::nelTesto($html) !!}</div></section>@endforeach
        </div>
    </div></div>
    @if ($aree->isNotEmpty())@include('sito.parti.aree')@endif
    @include('sito.contatti.blocco', ['moduli' => \App\Models\Sito\Contatto::visibili()->whereHas('pagine', fn ($q) => $q->whereKey($c->id))->get()])
</x-sito.pagina>
