@php($u = auth()->user())
@use('App\Models\Erasmus\Candidatura')
@use('App\Models\Erasmus\Partecipante')
<x-layout titolo="Erasmus ed eTwinning">
    @if ($avvisi->isEmpty() && $candidature->isEmpty() && $viaggi->isEmpty() && $etwinning->isEmpty() && $tutor->isEmpty())<x-scheda><p class="mb-0">Per ora non ci sono selezioni o viaggi che ti riguardano. Quando esce un avviso lo trovi qui e ricevi una notifica.</p></x-scheda>@endif
    @if ($avvisi->isNotEmpty())<x-scheda titolo="Selezioni aperte e in corso"><x-tabella :colonne="['Avviso', 'Progetto', 'Candidature entro', 'Posti', 'Stato']">
        @foreach ($avvisi as $a)<tr><td><a href="{{ route('erasmus.avvisi.show', $a) }}"><strong>{{ $a->titolo }}</strong></a></td><td>{{ $a->progetto->titolo }}</td><td>@giorno($a->scade_il)</td><td>{{ $a->posti }}</td><td><span class="stato stato-era-{{ $a->stato }}">{{ $a::STATI[$a->stato] }}</span></td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    @if ($candidature->isNotEmpty())<x-scheda titolo="Candidature"><x-tabella :colonne="['Avviso', 'Chi', 'Codice', 'Situazione']">
        @foreach ($candidature as $c)<tr><td><a href="{{ route('erasmus.avvisi.show', $c->avviso) }}">{{ $c->avviso->titolo }}</a></td><td>{{ $c->nominativo }}</td><td>{{ $c->codice }}</td><td>
            @if ($c->ritirata_il)Ritirata @elseif (! $c->confermata_il)<span class="stato stato-era-da_confermare">Da confermare</span> @elseif ($c->avviso->graduatoria_il)<span class="stato stato-era-{{ $c->esito }}">{{ Candidatura::ESITI[$c->esito] ?? 'In valutazione' }}</span>@else Inviata @endif</td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    @if ($viaggi->isNotEmpty())<x-scheda titolo="Viaggi"><x-tabella :colonne="['Mobilità', 'Chi', 'Dove', 'Quando', 'Dati e autorizzazione']">
        @foreach ($viaggi as $p)<tr><td><a href="{{ route('erasmus.partecipanti.show', $p) }}"><strong>{{ $p->mobilita->titolo }}</strong></a></td><td>{{ $p->nominativo }}</td><td>{{ $p->mobilita->dove }}</td><td>{{ $p->mobilita->periodo }}</td><td>{{ $p->risposta_il ? ($p->alunno_id && $p->autorizzato === false ? 'Non autorizzato' : 'Completi') : 'Da completare' }}</td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    @if ($tutor->isNotEmpty())<x-scheda titolo="Studenti e colleghi che segui come tutor"><x-tabella :colonne="['Chi', 'Mobilità', 'Quando']">
        @foreach ($tutor as $p)<tr><td><a href="{{ route('erasmus.partecipanti.show', $p) }}">{{ $p->nominativo }}</a></td><td>{{ $p->mobilita->titolo }}</td><td>{{ $p->mobilita->periodo }}</td></tr>@endforeach
    </x-tabella></x-scheda>@endif
    @foreach ($etwinning as $i)
        <x-scheda titolo="eTwinning: {{ $i->progetto->titolo }}">
            <p>{{ $i->alunno->nominativo }} partecipa a un progetto con scuole di altri Paesi, su una piattaforma protetta della Commissione europea (TwinSpace). Serve il consenso {{ $i->alunno->maggiorenne() ? 'dello studente' : 'di un genitore' }}.</p>
            @if ($i->risposta_il)<p>Risposta del {{ $i->risposta_il->format('d/m/Y') }}: <strong>{{ $i->consenso ? 'consenso dato' : 'consenso negato' }}</strong>{{ $i->consenso ? ($i->immagini ? ', anche per immagini e voce' : ', senza immagini e voce') : '' }}.</p>@endif
            @if (Partecipante::firma($u, $i->alunno))<form method="post" action="{{ route('erasmus.mie.consenso', $i) }}">@csrf @method('put')
                <div class="row"><x-spunta nome="immagini" etichetta="Acconsento anche all'uso di immagini e voce nei lavori del progetto" :valore="$i->immagini" col="col-12 mb-2" />
                @unless ($i->alunno->maggiorenne())<x-spunta nome="insieme" etichetta="Dichiaro di decidere d'accordo con l'altro genitore o di essere l'unico a esercitare la responsabilità genitoriale" col="col-12 mb-3" />@else<input type="hidden" name="insieme" value="1">@endunless</div>
                <button class="btn btn-primary btn-sm" name="consenso" value="1">Do il consenso</button> <button class="btn btn-outline-primary btn-sm" name="consenso" value="0">Non do il consenso</button></form>@endif
        </x-scheda>
    @endforeach
</x-layout>
