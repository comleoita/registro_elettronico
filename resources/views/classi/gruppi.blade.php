@php
    $gruppi = $classe->gruppi;
    $pronta = $gruppi->count() > 1;
    $senza = $alunni->filter(fn ($a) => ! $classe->gruppoDi($a));
    $anno = $classe->anno;
@endphp
<x-layout :titolo="($pronta ? 'Classe articolata ' : 'Rendi articolata la ').$classe->nome" :percorso="['Classi' => route('classi.index'), $classe->nome => route('classi.show', $classe)]">
    @if (! $pronta)
        <p>In una classe articolata convivono studenti di indirizzi diversi: seguono insieme le materie comuni e divisi in gruppi quelle del proprio indirizzo. Le altre classi non ne hanno bisogno.</p>
        <x-scheda titolo="Quali indirizzi ci sono nella classe?"><form method="post" action="{{ route('gruppi.articola', $classe) }}">@csrf<div class="row">
            @foreach ([0 => 'Primo indirizzo', 1 => 'Secondo indirizzo', 2 => 'Terzo indirizzo, se c\'è'] as $n => $e)<x-scelta :nome="'indirizzi['.$n.']'" :etichetta="$e" :opzioni="$indirizzi" :valore="$n ? null : ($gruppi->first()?->indirizzo_id ?? $classe->indirizzo_id)" :vuoto="$n === 2 ? 'Nessuno' : 'Scegli'" col="col-lg-4" />@endforeach
        </div><p class="text-secondary">Il registro confronta i quadri orari di {{ $anno }}ª e propone le materie comuni e quelle separate: potrai cambiarle con un clic.</p><button class="btn btn-primary btn-sm">Crea i gruppi</button></form></x-scheda>
    @else
        @php($scoperti = $posti->filter(fn ($p) => $p->scoperte && ! $p->scelta))
        <ol class="passi"><li class="fatto">1. {{ $gruppi->count() }} gruppi</li><li class="fatto">2. <a href="#materie">{{ $quadro->where('insieme', true)->count() }} materie insieme, {{ $quadro->where('insieme', false)->count() }} separate</a></li>
            <li @class([$senza->isEmpty() && $alunni->isNotEmpty() ? 'fatto' : 'attuale'])>3. <a href="#studenti">{{ $alunni->isEmpty() ? 'Nessuno studente iscritto' : ($senza->isEmpty() ? 'Studenti assegnati' : $senza->count().' studenti senza gruppo') }}</a></li>
            <li @class([$scoperti->isEmpty() ? 'fatto' : 'attuale'])>4. <a href="#cattedre">{{ $scoperti->isEmpty() ? 'Cattedre complete' : $scoperti->sum('scoperte').' ore senza docente' }}</a></li>
            @if (modulo('orario'))<li>5. <a href="{{ route('orario.index', $classe) }}">Orario</a></li>@endif</ol>
    @endif
    @if ($gruppi->isNotEmpty())
        <x-scheda titolo="Gruppi">
            @foreach ($gruppi as $g)
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><div><strong>{{ $g->nome }}</strong> <span class="text-secondary">{{ $g->denominazione }}, {{ $g->ore_settimanali ?? $classe->ore_settimanali }} ore settimanali, {{ $alunni->filter(fn ($a) => $classe->gruppoDi($a)?->is($g))->count() }} studenti, {{ $usati[$g->id] ?? 0 }} cattedre proprie</span></div>
                    <x-azione :url="route('gruppi.destroy', $g)" metodo="delete" conferma="Eliminare il gruppo? Gli studenti restano nella classe." classe="btn btn-link btn-xs">Elimina</x-azione></div>
                <details class="mb-3"><summary>Modifica nome, indirizzo e ore</summary><form method="post" action="{{ route('gruppi.update', $g) }}" class="pt-4">@csrf @method('put')<div class="row">
                    @include('classi.gruppo', ['g' => $g])
                </div><button class="btn btn-primary btn-sm">Salva</button></form></details>
            @endforeach
            <details><summary>Aggiungi un gruppo</summary><form method="post" action="{{ route('gruppi.store', $classe) }}" class="pt-4">@csrf<div class="row">
                @include('classi.gruppo', ['g' => null])
            </div><button class="btn btn-primary btn-sm">Crea il gruppo</button></form></details>
        </x-scheda>
    @endif
    @if ($pronta)
        <x-scheda titolo="Materie insieme e separate" id="materie">
            <p>Proposta dal confronto dei quadri orari di {{ $anno }}ª: insieme le materie con le stesse ore in ogni gruppo, separate le altre. La tua scelta resta salvata.</p>
            <x-tabella :colonne="['Materia', ...$gruppi->map(fn ($g) => 'Ore '.$g->nome)->all(), 'Come si svolge', '']">
                @foreach ($quadro->sortByDesc('insieme') as $m)
                    <tr><td>{{ $m->materia }}</td>@foreach ($gruppi as $g)<td>{{ $m->righe->has($g->id) ? $m->righe[$g->id]->ore($anno) : '-' }}</td>@endforeach
                        <td><span @class(['stato', 'stato-in_corso' => $m->insieme, 'stato-convocata' => ! $m->insieme])>{{ $m->insieme ? 'Insieme' : 'Separata' }}</span>@if ($m->insieme !== $m->proposta) <small class="text-secondary">scelta della scuola</small>@endif
                            @if ($m->insieme && ($extra = $m->righe->filter(fn ($r) => $r->oreProposte($anno) > $m->comune->oreProposte($anno)))->isNotEmpty())<br><small class="text-secondary">{{ $m->comune->oreProposte($anno) }} ore insieme; in più {{ $extra->map(fn ($r, $id) => $gruppi->firstWhere('id', $id)->nome.' '.($r->oreProposte($anno) - $m->comune->oreProposte($anno)))->join(', ') }}</small>@endif</td>
                        <td>@if ($m->inTutti)<x-azione :url="route('gruppi.materia', $classe)" metodo="put" :dati="['materia' => $m->materia, 'insieme' => $m->insieme ? 0 : 1]" aria-label="{{ $m->insieme ? 'Separa' : 'Fai insieme' }} {{ $m->materia }}">{{ $m->insieme ? 'Separa' : 'Fai insieme' }}</x-azione>@else<small class="text-secondary">Non è in tutti i gruppi</small>@endif</td></tr>
                @endforeach
            </x-tabella>
            @php($separate = $gruppi->mapWithKeys(fn ($g) => [$g->nome => $posti->filter(fn ($p) => $p->gruppo?->is($g) && ! $p->scelta)->sum('ore')]))
            <p class="mb-0">Ore insieme: <strong>{{ $posti->whereNull('gruppo')->where('scelta', false)->sum('ore') }}</strong>. Ore separate: {{ $separate->map(fn ($o, $n) => "$n $o")->join(', ') }}.@if ($separate->unique()->count() > 1) Le ore separate non sono uguali: in quelle in più solo un gruppo avrà lezione: il calcolo dell'orario le mette, se può, a fine giornata.@endif</p>
        </x-scheda>
        <x-scheda titolo="Studenti" id="studenti">
            @if ($alunni->isEmpty())<p class="mb-0">Nessuno studente iscritto. <a href="{{ route('alunni.create') }}">Iscrivi uno studente</a> scegliendo già il gruppo, oppure usa l'importazione con la colonna Gruppo.</p>@else
            <form method="post" action="{{ route('gruppi.studenti', $classe) }}">@csrf @method('put')
                @if ($senza->isNotEmpty())<div class="alert alert-warning">Senza gruppo: {{ $senza->map->nominativo->join(', ') }}. Vedono solo le materie comuni.</div>@endif
                {{-- Il primo pulsante è quello usato con Invio: salva senza spostare nessuno. --}}
                <div class="d-flex flex-wrap gap-2 mb-3"><button class="btn btn-primary btn-xs">Salva i gruppi</button>
                    @foreach ($senza->isEmpty() ? [] : $gruppi as $g)<button class="btn btn-outline-primary btn-xs" name="mancanti" value="{{ $g->id }}">{{ $senza->count() === $alunni->count() ? 'Tutti' : 'Chi manca' }} in {{ $g->nome }}</button>@endforeach</div>
                <x-tabella :colonne="['Studente', ...$gruppi->pluck('nome')->all(), 'Nessun gruppo']" class="scelta-gruppi">
                    @foreach ($alunni as $a)@php($suo = $classe->gruppoDi($a)?->id)<tr @class(['table-warning' => ! $suo])><th scope="row">{{ $a->nominativo }}</th>@foreach ([...$gruppi->all(), null] as $g)<td><label><input type="radio" name="gruppi[{{ $a->id }}]" value="{{ $g?->id }}" @checked($suo === $g?->id)><span class="visually-hidden">{{ $a->nominativo }}: {{ $g?->nome ?? 'nessun gruppo' }}</span></label></td>@endforeach</tr>@endforeach
                </x-tabella>
                <button class="btn btn-primary btn-sm">Salva i gruppi</button>
            </form>@endif
        </x-scheda>
        <x-scheda titolo="Cattedre" id="cattedre">
            @foreach ($fuori as $f)
                <div class="alert alert-warning">{{ $f->cattedra->materia->nome }} di {{ $f->cattedra->docente->nominativo }} è assegnata {{ $f->cattedra->gruppo ? "al gruppo {$f->cattedra->gruppo->nome}, ma la materia si svolge insieme" : 'a tutta la classe, ma la materia è separata' }}.
                    <span class="d-inline-flex flex-wrap gap-2">@forelse ($f->gruppi as $g)<x-azione :url="route('gruppi.sposta', $f->cattedra)" metodo="put" :dati="['gruppo_id' => $g->id]">Passala a {{ $g->nome }}</x-azione>@empty<x-azione :url="route('gruppi.sposta', $f->cattedra)" metodo="put">Passala a tutta la classe</x-azione>@endforelse</span></div>
            @endforeach
            <form method="post" action="{{ route('gruppi.cattedre', $classe) }}">@csrf
                <x-tabella :colonne="['Per chi', 'Materia', 'Ore', 'Classi di concorso', 'Docente']">
                    @foreach ($posti as $p)
                        <tr @class(['table-warning' => $p->scoperte && ! $p->scelta])><td>{{ $p->gruppo?->nome ?? 'Tutta la classe' }}</td><td>{{ $p->materia }}</td><td>{{ $p->ore }}</td><td>{{ implode(', ', $p->codici) }}</td>
                            <td>@foreach ($p->cattedre as $c)<div>{{ $c->docente->nominativo }} <small class="text-secondary">{{ $c->ore_settimanali }} h</small></div>@endforeach
                                @if ($p->scoperte && $p->materia_id)
                                    @php([$adatti, $altri] = $docenti->partition(fn ($d) => in_array($d->codice, $p->codici, true)))
                                    <select class="scelta-docente" name="posti[{{ $p->chiave }}]" aria-label="Docente di {{ $p->materia }} per {{ $p->gruppo?->nome ?? 'tutta la classe' }}"><option value="">{{ $p->scelta ? 'Materia a scelta' : "Scoperte {$p->scoperte} ore: scegli" }}</option>
                                        @if ($adatti->isNotEmpty())<optgroup label="Classe di concorso ammessa">@foreach ($adatti as $d)<option value="{{ $d->id }}">{{ $d->nome }}</option>@endforeach</optgroup>@endif
                                        <optgroup label="Altri docenti">@foreach ($altri as $d)<option value="{{ $d->id }}">{{ $d->nome }}</option>@endforeach</optgroup></select>
                                @endif</td></tr>
                    @endforeach
                </x-tabella>
                @if ($posti->contains(fn ($p) => $p->scoperte && $p->materia_id))<button class="btn btn-primary btn-sm">Assegna i docenti scelti</button>@endif
                <a class="btn btn-link btn-sm" href="{{ route('cattedre.index', ['classe' => $classe->id]) }}">Tutte le cattedre della classe</a>
            </form>
        </x-scheda>
    @endif
</x-layout>
