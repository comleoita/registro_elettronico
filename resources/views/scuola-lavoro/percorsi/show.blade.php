@php($u = auth()->user())
@php($ore = fn ($m) => \App\Services\ScuolaLavoro::ore($m))
@php($s = $p->convenzione->struttura)
@php($aperto = ! $p->chiuso_il)
<x-layout :titolo="$p->titolo" :percorso="$u->famiglia() || $referente ? ['Scuola-lavoro di '.$p->alunno->nominativo => route('scuola-lavoro.alunno', $p->alunno)] : ['Percorsi in azienda' => route('scuola-lavoro.percorsi.index')]">
    <x-slot:azioni>
        @if ($p->firmata)<a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.documento', $p->firmata) }}">Patto firmato</a>@else<a class="btn btn-primary btn-sm" href="{{ route('scuola-lavoro.percorsi.patto', $p) }}">Stampa il patto</a>@endif
        <a class="btn btn-outline-primary btn-sm" href="{{ route('scuola-lavoro.percorsi.presenze', [$p, 'vuoto' => 1]) }}">Foglio presenze</a>
        @if ($gestisce && $aperto)<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#concludi">Concludi</button>@endif
        @if ($referente && ! $aperto)<x-azione :url="route('scuola-lavoro.percorsi.riapri', $p)" classe="btn btn-outline-primary btn-sm">Riapri</x-azione>@endif </x-slot:azioni>
    <p>{{ $p->alunno->nominativo }}, classe {{ $p->alunno->classe?->nome }}. Codice {{ $p->codice }}. <span class="stato">{{ $p->stato }}</span></p>
    <x-protocollo :di="$p" :tipi="$p->firmata ? ['patto_fsl'] : []" />
    @if ($avvisi)<div class="alert alert-warning"><strong>Da controllare</strong><ul class="mb-0">@foreach ($avvisi as $a)<li>{{ $a }}</li>@endforeach</ul></div>@endif
    <div class="numeri"><div><strong>{{ $ore($p->minutiConvalidati()) }}</strong>Ore svolte su {{ $p->ore_previste }} previste</div><div><strong>{{ $p->frequenza() }}%</strong>Frequenza (per la validità serve il 75%)</div></div>
    <x-scheda titolo="Il percorso">
        @if ($referente && $aperto)<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#modifica">Modifica</button></x-slot:azioni> @endif
        <dl class="row mb-0"><dt class="col-sm-4">Struttura</dt><dd class="col-sm-8">{{ $s->nome }}{{ $s->sede ? ", {$s->sede}" : '' }}</dd><dt class="col-sm-4">Periodo</dt><dd class="col-sm-8">@giorno($p->dal) - @giorno($p->al){{ $p->orario ? ", {$p->orario}" : '' }}</dd><dt class="col-sm-4">Tutor interno</dt><dd class="col-sm-8">{{ $p->tutor?->nominativo ?? 'da indicare' }}</dd><dt class="col-sm-4">Tutor esterno</dt><dd class="col-sm-8">{{ $p->tutor_esterno }}</dd>
            @if ($p->attivita)<dt class="col-sm-4">Attività e obiettivi</dt><dd class="col-sm-8 testo-libero">{{ $p->attivita }}</dd>@endif</dl>
    </x-scheda>
    <x-scheda titolo="Presenze">
        <x-slot:azioni>@if (($gestisce || $studente) && $aperto && $p->firmata && $p->dal <= today())<button type="button" class="btn btn-primary btn-xs" data-modale="#giornata">Aggiungi</button>@endif @if ($gestisce && $aperto && $p->giornate->whereNull('convalidata_il')->isNotEmpty())<x-azione :url="route('scuola-lavoro.percorsi.convalida', $p)">Convalida tutte</x-azione>@endif @if ($p->minutiConvalidati())<a class="btn btn-outline-primary btn-xs" href="{{ route('scuola-lavoro.percorsi.presenze', $p) }}">PDF</a>@endif </x-slot:azioni>
        <x-tabella :colonne="['Data', 'Orario', 'Ore', 'Attività svolta', 'Convalida', '']" :vuoto="$p->firmata ? 'Nessuna presenza.' : 'Le presenze si registrano dopo la firma del patto formativo.'">
            @foreach ($p->giornate as $g)<tr><td>@giorno($g->data)</td><td>{{ $g->dalle }} - {{ $g->alle }}</td><td>{{ $ore($g->minuti) }}</td><td>{{ $g->attivita }}</td><td>{{ $g->convalidata_il ? 'Convalidata da '.$g->convalida?->nominativo : 'Da convalidare' }}</td>
                <td>@if ($aperto)@if ($gestisce && ! $g->convalidata_il)<x-azione :url="route('scuola-lavoro.percorsi.convalida', $p)" :dati="['giornata' => $g->id]" classe="btn btn-link btn-xs p-0">Convalida</x-azione>@endif @if ($gestisce || ($studente && ! $g->convalidata_il))<x-azione :url="route('scuola-lavoro.percorsi.giornate.elimina', $g)" metodo="delete" conferma="Eliminare la presenza?" classe="btn btn-link btn-xs">Elimina</x-azione>@endif @endif</td></tr>@endforeach
        </x-tabella></x-scheda>
    <x-scheda titolo="Documenti">@if ($gestisce || $u->segreteria())<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-xs" data-modale="#carica">Carica</button></x-slot:azioni> @endif
        @if (! $p->firmata)<p>Stampa il patto, fallo firmare alla scuola, alla struttura e {{ $p->alunno->maggiorenne() ? 'allo studente' : 'allo studente con i genitori' }}, poi la copia si carica qui.</p>@endif
        @include('scuola-lavoro.file', ['documenti' => $p->documenti->reject(fn ($d) => $d->tipo === 'valutazione' && ! $valutazioni), 'dichiara' => $u->gestione()])</x-scheda>
    @if ($valutazioni && ($p->livello || $p->voto_studente || ($studente && $p->dal <= today())))<x-scheda titolo="Valutazione">
        @if ($p->livello)<p><strong>Obiettivi: {{ \App\Models\Fsl\Percorso::LIVELLI[$p->livello] }}.</strong> {{ $p->riconosciuto ? 'Ore riconosciute.' : 'Ore non riconosciute.' }}</p>@if ($p->relazione)<p class="testo-libero">{{ $p->relazione }}</p>@endif @endif
        @if ($p->voto_studente)<p class="mb-2">Parere dello studente: <strong>{{ \App\Models\Fsl\Percorso::PARERI[$p->voto_studente] }}</strong></p>@if ($p->parere_studente)<p class="testo-libero">{{ $p->parere_studente }}</p>@endif @endif
        @if ($studente && $p->dal <= today())<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#parere">{{ $p->voto_studente ? 'Cambia il tuo parere' : 'Dai il tuo parere sul percorso' }}</button>@endif
    </x-scheda>@endif
    @if ($referente && $aperto && $p->documenti->isEmpty() && $p->giornate->isEmpty())<x-azione :url="route('scuola-lavoro.percorsi.destroy', $p)" metodo="delete" conferma="Eliminare il percorso?" classe="btn btn-outline-danger btn-sm">Elimina il percorso</x-azione>@endif

    @if ($gestisce || $u->segreteria())@include('scuola-lavoro.carica', ['azione' => route('scuola-lavoro.percorsi.documenti', $p), 'digitale' => false, 'tipi' => ['firmato' => 'Patto formativo firmato'] + array_intersect_key(\App\Models\Fsl\Documento::TIPI, array_flip(['presenze', 'valutazione', 'altro']))])@endif
    @if ($aperto && ($gestisce || $studente))<x-modale id="giornata" titolo="Aggiungi una presenza" :azione="route('scuola-lavoro.percorsi.giornate', $p)">
        <x-campo nome="data" etichetta="Giorno" tipo="date" :valore="min(today(), $p->al)" min="{{ $p->dal->format('Y-m-d') }}" max="{{ min(today(), $p->al)->format('Y-m-d') }}" col="col-12" required /><x-campo nome="dalle" etichetta="Entrata" tipo="time" col="col-6 col-md-4" required /><x-campo nome="alle" etichetta="Uscita" tipo="time" col="col-6 col-md-4" required /><x-campo nome="pausa" etichetta="Pausa (minuti)" tipo="number" min="0" max="240" col="col-md-4" /><x-campo nome="attivita" etichetta="Attività svolta" maxlength="300" col="col-12" />
        @if (! $gestisce)<p class="col-12 small text-secondary mb-0">Conta dopo la convalida del tutor interno.</p>@endif</x-modale>@endif
    @if ($gestisce && $aperto)<x-modale id="concludi" titolo="Concludi il percorso" :azione="route('scuola-lavoro.percorsi.concludi', $p)" salva="Concludi">
        <x-scelta nome="livello" etichetta="Obiettivi raggiunti" :opzioni="\App\Models\Fsl\Percorso::LIVELLI" vuoto="Scegli" col="col-12" required /><x-area nome="relazione" etichetta="Valutazione dei tutor" righe="5" maxlength="5000" aiuto="Comportamento, competenze, risultati. La leggono anche lo studente e la famiglia." />
        <x-spunta nome="riconosci" etichetta="Riconosci le ore svolte" :valore="$p->frequenza() >= \App\Models\Fsl\Percorso::VALIDITA" col="col-12" :aiuto="$p->frequenza() >= \App\Models\Fsl\Percorso::VALIDITA ? null : 'La frequenza è sotto i tre quarti: riconosci le ore solo se lo decide il consiglio di classe.'" /></x-modale>@endif
    @if ($referente && $aperto)<x-modale id="modifica" titolo="Modifica il percorso" :azione="route('scuola-lavoro.percorsi.update', $p)" metodo="put" larga>@include('scuola-lavoro.percorsi.campi')@if ($p->firmata)<x-spunta nome="nuovo_patto" etichetta="Il patto firmato non vale più: ne farò firmare uno nuovo" col="col-12" required />@endif</x-modale>@endif
    @if ($studente && $p->dal <= today())<x-modale id="parere" titolo="Il tuo parere" :azione="route('scuola-lavoro.percorsi.parere', $p)"><x-scelta nome="voto_studente" etichetta="Quanto ti è stato utile" :opzioni="\App\Models\Fsl\Percorso::PARERI" :valore="$p->voto_studente" vuoto="Scegli" col="col-12" required /><x-area nome="parere_studente" etichetta="Che cosa ti è piaciuto e che cosa cambieresti" :valore="$p->parere_studente" righe="4" maxlength="2000" /></x-modale>@endif
</x-layout>
