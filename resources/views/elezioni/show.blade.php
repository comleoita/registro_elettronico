@php
    use App\Models\Elezioni\{Candidato, Lista, Nomina};
    $fasi = \App\Models\Elezioni\Elezione::FASI;
    $chiavi = array_keys($fasi);
    $qui = array_search($fase, $chiavi);
    $classe = $e->tipo === 'classe';
    $candidature = $fase === 'candidature' && $e->conListe();
    $daConvalidare = $e->collegi->sum(fn ($c) => $c->liste->where('stato', 'presentata')->count() + $c->candidati->where('stato', 'presentata')->count());
    $scrutinato = in_array($fase, ['scrutinata', 'proclamata'], true);
    $diversi = $scrutinato ? $e->collegi->reject->coincide() : collect();
@endphp
<x-layout :titolo="$e->titolo" :percorso="['Elezioni' => route('elezioni.index')]">
    <x-slot:azioni>
        @if ($e->manifesto_il || $conduce)<a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.documento', [$e, 'manifesto']) }}">Manifesto A3</a>@if (! $e->manifesto_il)<a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.documento', [$e, 'manifesto', 'formato' => 'a4']) }}">A4</a> @endif @endif
        @if ($conduce && $e->verbale)<a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.documento', [$e, 'verbale']) }}">Verbale</a>@endif
        @if ($fase === 'proclamata')<a class="btn btn-primary btn-sm" href="{{ route('elezioni.documento', [$e, 'eletti']) }}">Eletti A3</a>@endif
    </x-slot:azioni>
    @if ($fase === 'annullata')<div class="alert alert-warning">Elezione annullata. {{ $e->motivo_annullamento }}</div>
    @elseif ($conduce)<ol class="passi" aria-label="Fasi dell'elezione">@foreach ($fasi as $k => $n)<li @class(['fatto' => $loop->index < $qui, 'attuale' => $k === $fase]) @if ($k === $fase) aria-current="step" @endif>{{ $n }}</li>@endforeach</ol>@endif
    <p class="lead mb-2">{{ $e->chiude > now() ? 'Si vota' : 'Voto:' }} {{ $e->periodo }}. <span class="text-nowrap">{{ config('elezioni.modi.'.$e->modo_voto.'.nome') }}.</span></p>
    @if ($conduce && $e->manifesto_il)<x-protocollo :di="$e" :tipi="array_values(array_filter(['manifesto_elezione', $fase === 'proclamata' ? 'verbale_elezione' : null, $fase === 'proclamata' ? 'eletti_elezione' : null]))" />@endif
    @if ($diversi->isNotEmpty())<div class="alert alert-danger">Il numero delle schede non coincide con quello dei votanti in: {{ $diversi->map->nome->join(', ') }}. Gli eletti non si possono proclamare.</div>@endif

    @if ($fase === 'voto')@foreach ($io as $x)@php($c = $e->collegi->firstWhere('id', $x->collegio_id))
        <div class="alert {{ $x->ha_votato ? 'alert-success' : 'alert-info' }} d-flex flex-wrap justify-content-between align-items-center gap-2"><span><strong>{{ $c->nome }}.</strong> {{ $x->ha_votato ? 'Hai votato.' : ($c->diDiritto() || isset($c->esito['a_sorte']) ? 'Non serve votare: vedi il manifesto.' : ($c->candidati_ammessi ? ($e->online() ? 'Puoi votare.' : 'Si vota a scuola, al seggio.') : 'Non ci sono candidati.')) }}</span>@if ($e->online() && ! $x->ha_votato && $c->candidati_ammessi && ! $c->esito)<a class="btn btn-primary" href="{{ route('elezioni.vota', $x) }}">Vota</a>@endif</div>
    @endforeach @endif

    @if ($conduce && ! in_array($fase, ['proclamata', 'annullata'], true))<x-scheda titolo="Prossimo passo" class="prossimo-passo">
        @if ($fase === 'bozza')
            <p>Controlla date e posti. Quando la indici, {{ $classe ? 'il manifesto è pronto e prende il protocollo; gli elettori ricevono un avviso all\'apertura del voto' : 'si aprono le candidature e gli elettori ricevono un avviso' }}.</p>
            @unless ($e->regolamento)<div class="alert alert-warning">Il voto elettronico non è previsto espressamente dalle norme sulle elezioni scolastiche: la scuola deve disciplinarlo nel proprio regolamento. Scrivi il riferimento in <a href="{{ route('elezioni.edit', $e) }}">Altre scelte</a>.</div>@endunless
            @if ($senzaCredenziali)<div class="alert alert-warning">{{ $senzaCredenziali === 1 ? 'Un elettore non ha le credenziali e non potrà' : "$senzaCredenziali elettori non hanno le credenziali e non potranno" }} votare, perché si vota solo online. Crea le loro utenze oppure scegli anche il voto a scuola.</div>@endif
            @if ($dirige)<x-azione :url="route('elezioni.indici', $e)" conferma="Indire l'elezione? Poi date, posti e classi non si cambiano più." classe="btn btn-primary">Indici</x-azione> <a class="btn btn-outline-primary" href="{{ route('elezioni.edit', $e) }}">Modifica</a> <x-azione :url="route('elezioni.destroy', $e)" metodo="delete" conferma="Eliminare questa bozza?" classe="btn btn-link">Elimina</x-azione>@endif
        @elseif ($candidature && ! $e->manifesto_il)
            <p>{{ $daConvalidare ? ($daConvalidare === 1 ? 'C\'è una candidatura da convalidare.' : "Ci sono $daConvalidare candidature da convalidare.") : 'Le candidature si presentano dal '.$e->liste_dal->format('d/m/Y H:i').' al '.$e->liste_fino->format('d/m/Y H:i').'.' }} Poi si pubblica il manifesto.</p>
            @if (now() >= $e->liste_fino && ! $daConvalidare)<x-azione :url="route('elezioni.manifesto', $e)" conferma="Pubblicare il manifesto? Le candidature non cambieranno più." classe="btn btn-primary">Pubblica il manifesto</x-azione>@endif
        @elseif ($fase === 'candidature')<p class="mb-0">È tutto pronto: il voto si apre da solo. Stampa il manifesto ed esponilo.</p>
        @elseif ($fase === 'voto')<p class="mb-0">Il voto è aperto. I risultati si vedono solo dopo la chiusura. {{ $e->conSeggio() ? ($e->online() ? 'Chi vuole votare a scuola' : 'Tutti votano a scuola: chi si presenta') . ' riceve un codice al seggio.' : 'Si vota solo online.' }}@if ($senzaCredenziali) Senza credenziali: {{ $senzaCredenziali }}.@endif</p>@if ($e->conSeggio())<a class="btn btn-primary mt-3" href="{{ route('elezioni.elettori', [$e, 'tutti' => 1]) }}">Apri il seggio</a>@endif
        @elseif ($fase === 'da_scrutinare')<p>Il voto è chiuso: {{ $e->collegi->sum('hanno_votato') }} votanti, {{ $schede }} schede nell'urna.</p><x-azione :url="route('elezioni.scrutina', $e)" conferma="Aprire l'urna e contare i voti?" classe="btn btn-primary">Fai lo scrutinio</x-azione>
        @elseif ($fase === 'scrutinata')<p>Controlla i risultati e il verbale. Poi {{ $dirige ? 'proclama' : 'la dirigenza proclama' }} gli eletti.</p>
            <button type="button" class="btn btn-outline-primary" data-modale="#modale-osservazioni">Osservazioni nel verbale</button>
            @if ($dirige && $diversi->isEmpty())<x-azione :url="route('elezioni.proclama', $e)" conferma="Proclamare gli eletti? Riceveranno la nomina e i documenti saranno protocollati." classe="btn btn-primary">Proclama gli eletti</x-azione>@endif
        @endif
    </x-scheda>@endif

    @if ($candidature)@foreach ($collegi as $c)
        @php($mio = $io->get($c->id))
        @php($puo = $conduce || ($mio && $e->raccoglieCandidature()))
        <x-scheda :titolo="$c->componente_nome"><x-slot:azioni>@if ($puo && ! $e->manifesto_il && $c->modo === 'liste' && ! $c->senzaVoto())<a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.liste.nuova', $c) }}">Nuova lista</a>@elseif ($conduce && ! $e->manifesto_il && $c->modo === 'singole')<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-candidato-{{ $c->id }}">Aggiungi candidato</button>@endif </x-slot:azioni>
            @php($senza = $c->senzaVoto())
            <p>{{ $c->seggi === 1 ? 'Un posto' : "{$c->seggi} posti" }}, {{ $c->preferenze === 1 ? 'una preferenza' : "{$c->preferenze} preferenze" }}.@if ($senza) {{ $senza === 'diritto' ? 'Gli elettori non superano i posti: ne fanno parte tutti, senza voto.' : 'Gli elettori sono uno in più dei posti: si farà un sorteggio, senza voto.' }}@endif</p>
            @if ($senza)@elseif ($c->modo === 'liste')
                @forelse ($c->liste->filter(fn ($l) => $conduce || $mio) as $l)
                    @php($cura = $conduce || $l->autore_id === auth()->id())
                    <article class="lista-elettorale"><header><h3 class="h6 mb-0">{{ $l->nome }}</h3><span class="stato stato-lista-{{ $l->stato }}">{{ Lista::STATI[$l->stato] }}</span></header>
                        <ol>@foreach ($l->candidati as $x)<li>{{ $x->nome }}@if ($l->stato === 'raccolta') <small>({{ mb_strtolower(Candidato::STATI[$x->stato]) }})</small>@endif
                            @if ($x->stato === 'invitato' && $mio?->id === $x->elettore_id)<x-azione :url="route('elezioni.candidati.risposta', $x)" :dati="['accetta' => 1]" classe="btn btn-primary btn-xs">Accetta</x-azione> <x-azione :url="route('elezioni.candidati.risposta', $x)" :dati="['accetta' => 0]" classe="btn btn-outline-primary btn-xs">Rifiuta</x-azione>@endif</li>@endforeach</ol>
                        @if ($l->motivo)<p class="small">Motivo: {{ $l->motivo }}</p>@endif
                        @if ($l->stato === 'raccolta')<p class="small mb-2">Firme: {{ $l->firmeRaccolte() }} su {{ $firme[$c->id] }} necessarie. @if ($cura) {{ implode(' ', $l->mancanze()) }}@endif</p>@endif
                        <div class="d-flex flex-wrap gap-2">
                            @if ($l->stato === 'raccolta' && $mio && $e->raccoglieCandidature())<x-azione :url="route('elezioni.liste.firma', $l)" classe="btn btn-outline-primary btn-xs">{{ $l->firme->contains('id', $mio->id) ? 'Togli la firma' : 'Firma la lista' }}</x-azione>@endif
                            @if ($l->stato === 'raccolta' && $cura && $puo && ! $l->mancanze())<x-azione :url="route('elezioni.liste.presenta', $l)" classe="btn btn-primary btn-xs">Presenta</x-azione>@endif
                            @if ($conduce && $l->stato !== 'raccolta' && ! $e->manifesto_il)@if ($l->stato !== 'ammessa')<x-azione :url="route('elezioni.liste.convalida', $l)" :dati="['ammessa' => 1]" classe="btn btn-primary btn-xs">Ammetti</x-azione>@endif @if ($l->stato !== 'esclusa')<button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modale-esclusa" data-dati="{{ json_encode(['azione' => route('elezioni.liste.convalida', $l), 'titolo' => 'Non ammettere: '.$l->motto]) }}">Non ammettere</button>@endif @endif
                            @if ($cura && in_array($l->stato, ['raccolta', 'presentata']))<x-azione :url="route('elezioni.liste.elimina', $l)" metodo="delete" conferma="Ritirare questa lista?" classe="btn btn-link btn-xs">Ritira</x-azione>@endif
                        </div></article>
                @empty<p class="text-secondary mb-0">Nessuna lista.</p>@endforelse
            @else
                <ul class="lista-destinatari">@forelse ($c->candidati as $x)<li><span>{{ $x->nome }} <span class="stato stato-lista-{{ $x->stato }}">{{ Candidato::STATI[$x->stato] }}</span></span><span class="d-flex gap-2">@if ($conduce && ! $e->manifesto_il)<x-azione :url="route('elezioni.candidati.convalida', $x)" :dati="['ammessa' => $x->stato === 'ammessa' ? 0 : 1]" classe="btn btn-outline-primary btn-xs">{{ $x->stato === 'ammessa' ? 'Non ammettere' : 'Ammetti' }}</x-azione>@endif @if (! $e->manifesto_il && ($conduce || $mio?->id === $x->elettore_id))<x-azione :url="route('elezioni.candidati.ritira', $x)" metodo="delete" conferma="Ritirare la candidatura?" classe="btn btn-link btn-xs">Ritira</x-azione>@endif</span></li>@empty<li class="text-secondary">Nessuna candidatura.</li>@endforelse</ul>
                @if ($mio && $e->raccoglieCandidature() && ! $c->candidati->contains('elettore_id', $mio->id))<x-azione :url="route('elezioni.candidature.store', $c)" conferma="Presentare la tua candidatura?" classe="btn btn-primary btn-sm">Mi candido</x-azione>@endif
                @if ($conduce)<x-modale :id="'modale-candidato-'.$c->id" titolo="Aggiungi candidato" :azione="route('elezioni.candidature.store', $c)" salva="Aggiungi"><div class="col-12">@include('elezioni.persone', ['url' => route('elezioni.elettori.cerca', $c), 'nome' => 'elettori[]', 'massimo' => 1, 'scelti' => []])</div></x-modale>@endif
            @endif
        </x-scheda>
    @endforeach @endif

    @if ($scrutinato && ($conduce || $fase === 'proclamata'))<x-scheda :titolo="$fase === 'proclamata' ? 'Eletti' : 'Risultati'">
        @if ($classe)
            <div class="classi-elette">@foreach ($collegi->groupBy('classe_id') as $suoi)<section><h3 class="h6">{{ $suoi->first()->classe->nome }}</h3><div>@foreach ($suoi->sortBy(fn ($c) => $c->componente === 'studenti' ? 0 : 1) as $c)<div>@include('elezioni.risultato')</div>@endforeach</div></section>@endforeach</div>
        @else<div class="classi-elette">@foreach ($collegi as $c)<section>@include('elezioni.risultato')</section>@endforeach</div>@endif
    </x-scheda>@endif

    @if ($conduce && $fase !== 'annullata')<x-scheda titolo="Elettori"><x-slot:azioni>@if ($fase !== 'bozza')<a class="btn btn-outline-primary btn-sm" href="{{ route('elezioni.elettori', [$e, 'tutti' => 1]) }}">Elenco degli elettori</a>@endif </x-slot:azioni>
        <x-tabella :colonne="$fase === 'bozza' ? ['Chi vota', 'Posti', 'Preferenze', ''] : ['Chi vota', 'Posti', 'Elettori', 'Hanno votato']">@foreach ($e->collegi as $c)<tr><td>{{ $c->nome }}</td><td>{{ $c->seggi }}</td>
            @if ($fase === 'bozza')<td>{{ $c->preferenze }}</td><td class="text-end">@if ($dirige)<button type="button" class="btn btn-link btn-xs" data-modale="#modale-posti" data-dati="{{ json_encode(['azione' => route('elezioni.posti', $c), 'titolo' => $c->nome, 'campi' => ['seggi' => $c->seggi, 'preferenze' => $c->preferenze]]) }}">Cambia</button>@endif</td>
            @else<td>{{ $c->iscritti }}</td><td>@if ($e->aperta_il){{ $c->hanno_votato }}@if ($c->iscritti) <small>({{ (int) round($c->hanno_votato / $c->iscritti * 100) }}%)</small>@endif @else-@endif</td>@endif</tr>@endforeach</x-tabella>
    </x-scheda>
    <x-scheda titolo="Commissione elettorale"><x-slot:azioni>@if ($dirige && $fase !== 'proclamata')<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-commissione">Modifica</button>@endif </x-slot:azioni>
        <p class="mb-0">{{ $e->commissione->map(fn ($u) => $u->nominativo.' ('.mb_strtolower(config('elezioni.commissione')[$u->pivot->ruolo]).')')->join(', ') ?: 'Non ancora nominata. Di norma ne fanno parte due docenti, un ATA e, nel secondo grado, un genitore e uno studente (due genitori nel primo ciclo).' }}</p>
    </x-scheda>@endif

    @if ($dirige)
        <div class="d-flex flex-wrap gap-2">
            @if (in_array($fase, ['candidature', 'voto'], true))<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-proroga">Prolunga il voto</button>@endif
            @if (! in_array($fase, ['bozza', 'proclamata', 'annullata'], true))<button type="button" class="btn btn-outline-danger btn-sm" data-modale="#modale-annulla">Annulla l'elezione</button>@endif
            @if ($fase === 'proclamata' && ! $e->schede_eliminate_il && now() > $e->ricorsiFinoAl())<x-azione :url="route('elezioni.schede.elimina', $e)" metodo="delete" conferma="Il termine per i ricorsi è passato. Eliminare per sempre le schede?" classe="btn btn-outline-primary btn-sm">Elimina le schede</x-azione>@endif
        </div>
        @if ($fase === 'proclamata')<p class="small mt-2">{{ $e->schede_eliminate_il ? 'Schede eliminate il '.$e->schede_eliminate_il->format('d/m/Y').'.' : 'Ricorsi fino al '.$e->ricorsiFinoAl()->format('d/m/Y').'. Dopo, le schede si possono eliminare.' }}</p>@endif
        <x-modale id="modale-proroga" titolo="Prolunga il voto" :azione="route('elezioni.proroga', $e)"><x-campo nome="chiude" etichetta="Nuova fine del voto" tipo="datetime-local" :valore="$e->chiude->format('Y-m-d\TH:i')" col="col-12" required /></x-modale>
        <x-modale id="modale-annulla" titolo="Annulla l'elezione" :azione="route('elezioni.annulla', $e)" salva="Annulla l'elezione"><x-campo nome="motivo" etichetta="Motivo, visibile agli elettori" maxlength="300" col="col-12" required aiuto="I voti già espressi vengono eliminati." /></x-modale>
        <x-modale id="modale-posti" titolo="Posti" :azione="route('elezioni.show', $e)" metodo="put"><x-campo nome="seggi" etichetta="Posti" tipo="number" min="1" max="30" required /><x-campo nome="preferenze" etichetta="Preferenze" tipo="number" min="1" max="30" required /></x-modale>
        <x-modale id="modale-commissione" titolo="Commissione elettorale" :azione="route('elezioni.commissione', $e)" metodo="put"><div class="col-12">@include('elezioni.persone', ['url' => route('elezioni.persone'), 'nome' => 'persone', 'massimo' => 9, 'ruoli' => config('elezioni.commissione'), 'scelti' => $e->commissione->map(fn ($u) => ['valore' => $u->id, 'nome' => $u->nominativo, 'ruolo' => $u->pivot->ruolo])->all()])<p class="small mt-3 mb-0">Chi è candidato non può farne parte.</p></div></x-modale>
        <x-modale id="modale-sostituisci" titolo="Registra" :azione="route('elezioni.show', $e)" salva="Registra"><x-scelta nome="stato" etichetta="Che cosa è successo" :opzioni="['rinuncia' => 'Ha rinunciato', 'decaduta' => 'Non ha più i requisiti']" col="col-12" /><x-campo nome="motivo" etichetta="Nota" maxlength="200" col="col-12" /><p class="col-12 small mb-0">Subentra da solo il primo dei non eletti{{ $e->conListe() ? ' della stessa lista' : '' }}, che riceve la nomina.</p></x-modale>
    @endif
    @if ($conduce)
        <x-modale id="modale-osservazioni" titolo="Osservazioni nel verbale" :azione="route('elezioni.osservazioni', $e)" metodo="put"><x-area nome="osservazioni" etichetta="Contestazioni, sostituzioni o altro da ricordare" :valore="$e->osservazioni" righe="6" maxlength="5000" /></x-modale>
        <x-modale id="modale-esclusa" titolo="Non ammettere" :azione="route('elezioni.show', $e)" salva="Non ammettere"><input type="hidden" name="ammessa" value="0"><x-campo nome="motivo" etichetta="Motivo" maxlength="300" col="col-12" required /></x-modale>
    @endif
</x-layout>
