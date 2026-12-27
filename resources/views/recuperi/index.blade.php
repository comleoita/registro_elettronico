@php
    $u = auth()->user();
    $chiuse = $stato['classi']->count() - $stato['mancano']->count();
@endphp
<x-layout titolo="Prove di recupero" :percorso="['Scrutini' => route('scrutini.index')]">
    <x-slot:azioni>
        @if ($u->gestione() && $prove->isNotEmpty())<a class="btn btn-outline-primary btn-sm" href="{{ route('recuperi.stampa', 'calendario') }}">Calendario da esporre</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('recuperi.stampa', 'elenchi') }}">Elenchi e firme</a>@endif
        @if ($u->dirigenza() && $prove->isNotEmpty())<x-azione :url="route('recuperi.pubblica')" :conferma="$s->pubblicata_il ? 'Nascondere il calendario a docenti e famiglie?' : 'Pubblicare il calendario e avvisare docenti e famiglie?'" classe="btn btn-primary btn-sm">{{ $s->pubblicata_il ? 'Ritira il calendario' : 'Pubblica il calendario' }}</x-azione>@endif
    </x-slot:azioni>
    @if ($u->gestione())
        <div class="numeri"><div><strong>{{ $chiuse }} su {{ $stato['classi']->count() }}</strong>Scrutini finali chiusi</div><div><strong>{{ $studenti }}</strong>Studenti con giudizio sospeso</div><div><strong>{{ $voti->count() }}</strong>Insufficienze da recuperare</div></div>
        @if ($stato['mancano']->isNotEmpty())<div class="alert alert-warning">Mancano gli scrutini finali di {{ $stato['mancano']->count() > 8 ? $stato['mancano']->count().' classi' : $stato['mancano']->pluck('nome')->join(', ') }}. Fai il calcolo definitivo quando sono tutti chiusi.</div>@endif
        @if ($daConfermare)<div class="alert alert-warning"><strong>Sostituti da confermare: {{ $daConfermare }}.</strong> Apri le prove segnate e conferma la nomina, oppure scegli un altro docente.</div>@endif
        @if ($s->problemi)<div class="alert alert-warning"><ul class="mb-0">@foreach ($s->problemi as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
        @if ($s->exists && $s->oltreAgosto())<div class="alert alert-info">Le prove vanno oltre il 31 agosto: è possibile per esigenze organizzative documentate e comunque prima dell'inizio delle nuove lezioni (O.M. 92/2007, art. 8).</div>@endif
    @endif
    @if ($materie->isNotEmpty())<x-pannello titolo="Insufficienze per materia"><x-tabella :colonne="['Materia', 'Scritta', 'Orale', 'Scritta e orale', 'Pratica', 'Da indicare']">@foreach ($materie as $nome => $x)<tr><td>{{ $nome }}</td>@foreach (['scritta', 'orale', 'scritta_orale', 'pratica', null] as $t)<td>{{ $x->where('prova', $t)->count() ?: '' }}</td>@endforeach</tr>@endforeach</x-tabella></x-pannello>@endif
    @if ($u->dirigenza() && ! $esiti)
        <x-scheda :titolo="$s->calcolata_il ? 'Ricalcola il calendario' : 'Calcola il calendario'"><form method="post" action="{{ route('recuperi.calcola') }}">@csrf<div class="row">
            <x-campo nome="dal" etichetta="Dal" tipo="date" :valore="$s->dal" col="col-6 col-md-3" required /><x-campo nome="al" etichetta="Al" tipo="date" :valore="$s->al" col="col-6 col-md-3" required /><x-campo nome="ora_inizio" etichetta="Dalle ore" tipo="time" :valore="$s->ora_inizio" col="col-6 col-md-3" required /><x-campo nome="ora_fine" etichetta="Alle ore" tipo="time" :valore="$s->ora_fine" col="col-6 col-md-3" required />
            <x-campo nome="minuti_scritta" etichetta="Prova scritta (minuti)" tipo="number" min="15" max="360" :valore="$s->minuti_scritta" col="col-md-4" required /><x-campo nome="minuti_pratica" etichetta="Prova pratica (minuti)" tipo="number" min="15" max="360" :valore="$s->minuti_pratica" col="col-md-4" required /><x-campo nome="minuti_orale" etichetta="Orale (minuti per studente)" tipo="number" min="5" max="120" :valore="$s->minuti_orale" col="col-md-4" required />
            <x-campo nome="docenti_minimi" etichetta="Docenti per prova, almeno" tipo="number" min="2" max="5" :valore="$s->docenti_minimi" col="col-md-4" aiuto="Chi insegna la materia e altri del Consiglio di classe." required /><x-campo nome="riempimento" etichetta="Posti da usare in ogni aula (%)" tipo="number" min="20" max="100" :valore="$s->riempimento" col="col-md-4" aiuto="50: un banco sì e uno no." required />
        </div><p class="small text-secondary">Ogni studente ha al massimo due prove al giorno. Aule, docenti e studenti non si sovrappongono fra loro, né con lezioni, riunioni e assenze già registrate.{{ $s->calcolata_il ? ' Il nuovo calcolo sostituisce il calendario attuale e ritira la pubblicazione.' : '' }}</p><button class="btn btn-primary btn-sm">{{ $s->calcolata_il ? 'Ricalcola' : 'Calcola' }}</button></form></x-scheda>
    @endif
    @forelse ($prove as $elenco)
        <x-scheda :titolo="\Illuminate\Support\Str::ucfirst($elenco[0]->data->translatedFormat('l j F'))"><x-tabella :colonne="['Ore', 'Materia', 'Classi', 'Aula', 'Docenti', '']">
            @foreach ($elenco as $p)<tr><td>{{ $p->inizio }}-{{ $p->fine }}</td><td>{{ $p->materia->nome }}<br><small class="text-secondary">{{ etichetta('tipi_prova', $p->tipo) }}</small></td><td>{{ $p->classi }}<br><small class="text-secondary">{{ $p->studenti->count() }} {{ $p->studenti->count() === 1 ? 'studente' : 'studenti' }}</small></td><td>{{ $p->aula?->nome ?? 'da assegnare' }}</td>
                <td>@foreach ($p->docenti as $d){{ $d->docente->nominativo }}@if ($d->ruolo !== 'titolare') <small class="text-secondary">({{ mb_strtolower(\App\Models\Recuperi\Incaricato::RUOLI[$d->ruolo]) }})</small>@endif @unless ($d->confermato)<span class="badge bg-warning text-dark">da confermare</span>@endunless<br>@endforeach</td><td><a href="{{ route('recuperi.prova', $p) }}">Apri</a></td></tr>@endforeach
        </x-tabella></x-scheda>
    @empty<p>{{ $u->gestione() ? 'Il calendario non è ancora stato calcolato.' : 'Non hai prove di recupero in calendario.' }}</p>@endforelse
</x-layout>
