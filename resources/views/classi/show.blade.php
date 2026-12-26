@php($gestione = auth()->user()->gestione())
@php($osserva = \App\Models\Osservazione::accede(auth()->user(), $classe))
<x-layout :titolo="'Classe '.$classe->nome_completo" :percorso="['Classi' => route('classi.index')]">
    <x-slot:azioni>
        <a class="btn btn-primary btn-sm" href="{{ route('registro.show', $classe) }}">Registro</a>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('registro.argomenti', $classe) }}">Argomenti svolti</a>
        @if ($osserva)<a class="btn btn-outline-primary btn-sm" href="{{ route('osservazioni.index', ['classe' => $classe->id]) }}">Osservazioni</a>@endif
        @if (auth()->user()->vedeVotiClasse($classe))<a class="btn btn-outline-primary btn-sm" href="{{ route('voti.classe', $classe) }}">Quadro voti</a>@endif
        @if ($gestione)<a class="btn btn-outline-primary btn-sm" href="{{ route('classi.edit', $classe) }}">Modifica</a><a class="btn btn-outline-primary btn-sm" href="{{ route('gruppi.index', $classe) }}">{{ $classe->articolata() ? 'Gruppi e materie' : 'Rendi articolata' }}</a><x-esporta rotta="alunni.esporta" :parametri="['classe' => $classe->id]" />@endif
    </x-slot:azioni>
    <p>Coordinatore: <strong>{{ $classe->coordinatore?->nominativo ?? 'da nominare' }}</strong>. Segretario: {{ $classe->segretario?->nominativo ?? 'da nominare' }}. Monte ore annuale: {{ $classe->monteOre() }} ore, massimo {{ (int) floor($classe->monteOre() / 4) }} di assenza.</p>
    @if ($classe->articolata())<p>Classe articolata: @foreach ($classe->gruppi as $g)<strong>{{ $g->nome }}</strong> {{ $g->denominazione }}, {{ $alunni->filter(fn ($a) => $classe->gruppoDi($a)?->is($g))->count() }} studenti{{ $loop->last ? '.' : '; ' }}@endforeach</p>
        @if ($senza = $alunni->filter(fn ($a) => ! $classe->gruppoDi($a))->count())<div class="alert alert-warning">{{ $senza }} studenti senza gruppo: vedono solo le materie comuni.@if ($gestione) <a href="{{ route('gruppi.index', $classe) }}">Assegna il gruppo</a>@endif</div>@endif
        @if ($gestione && ($scoperti = app(\App\Services\Articolazione::class)->posti($classe)->filter(fn ($p) => $p->scoperte && ! $p->scelta))->isNotEmpty())<div class="alert alert-warning">Posti senza docente: {{ $scoperti->map(fn ($p) => $p->materia.' ('.($p->gruppo?->nome ?? 'tutta la classe').')')->join(', ') }}. <a href="{{ route('gruppi.index', $classe) }}#cattedre">Assegna le cattedre</a></div>@endif
    @endif
    @include('incarichi.classe')
    <x-scheda titolo="Studenti e frequenza">
        <x-tabella :colonne="['N.', 'Studente', 'Assenze', 'Ritardi', 'Uscite', 'Da giustificare', 'Ore perse', '% sul monte ore']" vuoto="Nessuno studente iscritto.">
            @foreach ($alunni as $a)
                @php($f = $frequenza[$a->id])
                <tr><td>{{ $loop->iteration }}</td><td><a href="{{ route('alunni.show', $a) }}">{{ $a->nominativo }}</a>@if ($osserva) @include('osservazioni.pulsante', ['alunno' => $a])@endif @if ($a->bes) <span class="badge bg-secondary">{{ $a->bes }}</span>@endif @if ($gr = $classe->gruppoDi($a))<small class="text-secondary">{{ $gr->nome }}</small>@endif</td><td>{{ $f['assenze'] }}</td><td>{{ $f['ritardi'] }}</td><td>{{ $f['uscite'] }}</td><td>{{ $f['da_giustificare'] }}</td><td>{{ $f['ore'] }}</td>
                    <td @class(['insufficiente' => $f['percentuale'] > 20])>{{ \App\Support\Valutazione::numero($f['percentuale'], 1) }}%{{ $f['percentuale'] > 25 ? ' - limite superato' : ($f['percentuale'] > 20 ? ' - vicino al limite' : '') }}</td></tr>
            @endforeach
        </x-tabella>
    </x-scheda>
    <x-scheda titolo="Consiglio di classe">
        @if ($classe->articolata())@foreach ($classe->gruppi as $g)<h3 class="h6">Gruppo {{ $g->nome }}</h3>@include('classi.quadro', ['gruppo' => $g])@endforeach @elseif ($classe->indirizzoStudio)@include('classi.quadro', ['gruppo' => null])@else
        <p>@if ($gestione)<a href="{{ route('classi.edit', $classe) }}">Scegli l'indirizzo di studio</a> per controllare le cattedre sul quadro orario ministeriale.@endif</p>
        <x-tabella :colonne="['Materia', 'Docente', 'Classe di concorso', 'Ore', 'Supplente']" vuoto="Nessuna cattedra assegnata.">
            @foreach ($classe->cattedre->sortBy('materia.ordine') as $c)<tr><td>{{ $c->materia->nome }}</td><td>{{ $c->docente->nominativo }}</td><td>{{ $c->classeConcorso?->codice }}</td><td>{{ $c->ore_settimanali }}</td><td>@foreach ($c->sostituzioni as $s){{ $s->supplente->nominativo }} (@giorno($s->dal) - @giorno($s->al)) @endforeach</td></tr>@endforeach
        </x-tabella>@endif
    </x-scheda>
    @if ($osserva)@include('osservazioni.modale')@endif
    @if ($gestione)
        <x-scheda titolo="Credenziali">
            <p>Crea le utenze mancanti e scarica le lettere da consegnare. Le password temporanee compaiono solo nel PDF.</p>
            <div class="d-flex flex-wrap gap-2">
                <x-azione :url="route('classi.credenziali', $classe)" :dati="['chi' => 'studenti']" classe="btn btn-outline-primary btn-sm">Lettere per gli studenti</x-azione>
                <x-azione :url="route('classi.credenziali', $classe)" :dati="['chi' => 'genitori']" classe="btn btn-outline-primary btn-sm">Lettere per i genitori</x-azione>
            </div>
        </x-scheda>
    @endif
</x-layout>
