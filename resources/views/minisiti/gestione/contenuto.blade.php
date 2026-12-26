@php($nuovo = ['pagina' => 'Nuova pagina', 'notizia' => 'Nuova notizia', 'home' => ''][$c->tipo])
<x-layout :titolo="$c->exists ? $c->titolo : $nuovo" :percorso="['Minisiti' => route('gestione-minisiti.index'), $m->nome => route('gestione-minisiti.show', $m)]">
    <x-slot:azioni>@if ($c->exists)<a class="btn btn-outline-primary btn-sm" href="{{ route('minisito', [$m->slug, $c->percorso ?: null]) }}">{{ $c->inLinea() && $m->visibile() ? 'Vedi' : 'Anteprima' }}</a>@endif</x-slot:azioni>
    @include('minisiti.gestione.nav')
    @if ($c->proposta)<div class="alert alert-warning"><p><strong>Modifiche proposte da {{ $c->proponente?->nominativo ?? 'una persona non più presente' }}.</strong> Qui sotto vedi il testo proposto; i visitatori vedono ancora quello precedente. @if ($c->tipo !== 'home')<a href="{{ route('minisito', [$m->slug, $c->percorso, 'proposta' => 1]) }}">Anteprima delle modifiche</a>@endif</p>
        @if ($pubblica)<div class="d-flex gap-2"><x-azione :url="route('gestione-minisiti.contenuti.proposta', [$m, $c])" :dati="['esito' => 'approva']" classe="btn btn-primary btn-sm">Pubblica le modifiche</x-azione><x-azione :url="route('gestione-minisiti.contenuti.proposta', [$m, $c])" :dati="['esito' => 'scarta']" conferma="Scartare le modifiche proposte?" classe="btn btn-outline-danger btn-sm">Scarta</x-azione></div>@endif</div>
    @elseif ($c->stato === 'da_approvare')<div class="alert alert-info">Inviato da {{ $c->redattore?->nominativo ?? $c->autore?->nominativo }}: aspetta l'approvazione. @if ($pubblica)<div class="d-flex gap-2 mt-2"><x-azione :url="route('gestione-minisiti.contenuti.stato', [$m, $c])" :dati="['stato' => 'pubblicato']" classe="btn btn-primary btn-sm">Pubblica</x-azione><x-azione :url="route('gestione-minisiti.contenuti.stato', [$m, $c])" :dati="['stato' => 'bozza']" classe="btn btn-outline-primary btn-sm">Rimanda in bozza</x-azione></div>@endif</div>@endif
    <form method="post" action="{{ $c->exists ? route('gestione-minisiti.contenuti.aggiorna', [$m, $c]) : route('gestione-minisiti.contenuti.crea', [$m, $c->tipo]) }}">
        @csrf @if ($c->exists) @method('put')<input type="hidden" name="letto" value="{{ $c->updated_at?->timestamp }}">@endif
        <div class="row"><div class="col-lg-8"><x-scheda><div class="row">
            @if ($c->tipo === 'home')<input type="hidden" name="titolo" value="{{ $c->titolo }}"><p class="col-12">Nome, descrizione e copertina si cambiano in Aspetto. Sotto il testo compaiono da sole le ultime notizie e le pagine.</p>
            @else<x-campo nome="titolo" etichetta="Titolo" :valore="$f->titolo" col="col-12" maxlength="200" required />
                <x-area nome="sommario" etichetta="Descrizione breve" :valore="$f->sommario" righe="2" maxlength="400" aiuto="Una o due frasi: compare negli elenchi." />@endif
            <x-area nome="testo" etichetta="Testo" :valore="$f->testo" righe="14" data-editor="sito" :data-elenchi="url('gestione-minisiti/'.$m->id.'/elenchi')" :data-carica="route('gestione-minisiti.carica', $m)" :data-raccolta="route('gestione-minisiti.scegli', $m)" />
        </div></x-scheda></div>
        <div class="col-lg-4"><x-scheda titolo="Pubblicazione"><div class="row">
            @if ($c->exists && $c->tipo !== 'home')<p class="col-12">Stato: <strong>{{ ['bozza' => 'Bozza', 'da_approvare' => 'Da approvare', 'pubblicato' => 'In linea'][$c->stato] }}</strong></p>@endif
            @if ($c->tipo === 'pagina' && $pubblica)<x-campo nome="ordine" etichetta="Posizione negli elenchi" tipo="number" min="0" max="9999" :valore="$c->ordine ?? 0" col="col-12" aiuto="I numeri più bassi vengono prima." />@endif
            <div class="col-12 d-grid gap-2"><button class="btn btn-primary" name="azione" value="pubblica">{{ $pubblica ? ($c->stato === 'pubblicato' ? 'Salva' : 'Pubblica') : 'Invia per la pubblicazione' }}</button>@if ($c->stato !== 'pubblicato')<button class="btn btn-outline-primary" name="azione" value="bozza">Salva la bozza</button>@endif</div>
        </div></x-scheda>
        @if ($c->tipo !== 'home')<x-scheda titolo="Immagine di copertina"><div class="row"><x-scegli-immagine nome="copertina_id" etichetta="Dalle immagini del minisito" :valore="$f->copertina_id" :da="route('gestione-minisiti.scegli', $m)" /></div></x-scheda>@endif
        </div></div>
    </form>
    <div class="d-flex flex-wrap gap-2 mb-4">
        @if ($pubblica && $c->inLinea() && $c->tipo !== 'home')<x-azione :url="route('gestione-minisiti.contenuti.stato', [$m, $c])" :dati="['stato' => 'bozza']" conferma="Togliere il contenuto dalla linea? Resta come bozza." classe="btn btn-outline-primary btn-sm">Riporta in bozza</x-azione>@endif
        @if ($elimina)<x-azione :url="route('gestione-minisiti.contenuti.elimina', [$m, $c])" metodo="delete" conferma="Spostare il contenuto nel cestino?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>@endif
    </div>
    @if ($c->exists && ($versioni = $c->versioni()->with('autore')->limit(20)->get())->isNotEmpty())<details class="scheda pannello"><summary>Versioni precedenti del testo</summary><ul class="da-fare mt-3">@foreach ($versioni as $v)<li class="d-flex justify-content-between gap-3"><span>Fino al {{ $v->created_at->format('d/m/Y H:i') }}, di {{ $v->autore?->nominativo ?? 'autore non indicato' }}: {{ \Illuminate\Support\Str::limit(strip_tags($v->testo), 100) }}</span>@if ($pubblica)<x-azione :url="route('gestione-minisiti.contenuti.versione', [$m, $c])" :dati="['versione' => $v->id]" conferma="Tornare a questo testo?">Ripristina</x-azione>@endif</li>@endforeach</ul></details>@endif
</x-layout>
