@use('App\Models\Autorizzazione')
<x-layout :titolo="$a->titolo" :percorso="['Gite e autorizzazioni' => route('moduli.autorizzazioni.index')]">
    @if ($a->annullata_il)<div class="alert alert-warning">L'iniziativa è stata annullata.</div>@endif
    @foreach ($studenti as $s)
        @php
            $classe = \App\Models\Classe::find($s->pivot->classe_id);
            $sue = $a->risposte->where('alunno_id', $s->id);
            $esito = Autorizzazione::esito($sue);
            $firma = Autorizzazione::puoFirmare(auth()->user(), $s);
            $mia = $sue->where('user_id', auth()->id())->where('come', '!=', 'carta')->last();
        @endphp
        <x-scheda :titolo="$s->nominativo.($classe ? ' - '.$classe->nome : '')">
            <div class="testo-formattato mb-4">{!! $a->testoPer($s, $classe) !!}</div>
            @if ($a->allegati->isNotEmpty())<p><strong>Allegati:</strong> @foreach ($a->allegati as $f)<a class="me-2" href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a>@endforeach</p>@endif
            <p><span class="stato esito-{{ $esito }}">{{ Autorizzazione::ESITI[$esito] }}</span>@if ($esito === 'contrasto') La partecipazione è sospesa finché i genitori non danno la stessa risposta.@endif</p>
            @if ($sue->isNotEmpty())<ul class="storico">@foreach ($sue as $r)<li>{{ $r->esito ? 'Autorizza' : 'Non autorizza' }} <small class="text-secondary">{{ $r->come === 'carta' ? 'modulo su carta' : $r->user?->nominativo }}, {{ $r->created_at->format('d/m/Y H:i') }}</small></li>@endforeach</ul>@endif
            @if ($firma && $a->aperta())
                <form method="post" action="{{ route('moduli.autorizzazioni.rispondi', $a) }}">@csrf<input type="hidden" name="alunno_id" value="{{ $s->id }}"><div class="row"><x-campo nome="nota" etichetta="Nota per gli accompagnatori (facoltativa)" maxlength="500" col="col-12" /></div>
                    <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="esito" value="1">{{ $mia?->esito ? 'Confermo: autorizzo' : 'Autorizzo' }}</button><button class="btn btn-outline-danger" name="esito" value="0">Non autorizzo</button></div>
                    <p class="small text-secondary mt-2 mb-0">Puoi cambiare risposta fino al @giorno($a->scadenza).{{ $s->maggiorenne() ? '' : ' Basta la risposta di un genitore, ma se l\'altro nega la partecipazione è sospesa.' }}</p></form>
            @elseif (! $firma)<p class="mb-0">{{ $s->maggiorenne() ? 'Lo studente è maggiorenne e risponde personalmente.' : 'Risponde un genitore.' }}</p>
            @elseif (! $a->annullata_il)<p class="mb-0">Il termine per rispondere è passato: per ogni cambiamento rivolgiti alla scuola.</p>@endif
            @if ($sue->isNotEmpty())<p class="mt-3 mb-0"><a href="{{ route('moduli.autorizzazioni.pdf', [$a, $s]) }}">Scarica una copia</a></p>@endif
        </x-scheda>
    @endforeach
</x-layout>
