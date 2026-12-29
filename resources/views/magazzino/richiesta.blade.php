@php
    $decide = $gestisce && in_array($r->stato, ['inviata', 'approvata'], true);
    $mia = $r->annullabileDa(auth()->user());
@endphp
<x-layout :titolo="'Richiesta di '.$r->richiedente" :percorso="$gestisce ? ['Magazzino' => route('magazzino.index'), 'Richieste di materiale' => route('magazzino.richieste.index')] : ['Materiale e beni' => route('magazzino.mie')]">
    @if ($mia)<x-slot:azioni><x-azione :url="route('magazzino.richieste.annulla', $r)" conferma="Annullare la richiesta?" classe="btn btn-outline-danger btn-sm">Annulla la richiesta</x-azione></x-slot:azioni> @endif
    <x-scheda titolo="Richiesta"><dl class="row mb-0">
        <dt class="col-sm-3">Stato</dt><dd class="col-sm-9">@include('magazzino.stato')</dd>
        <dt class="col-sm-3">Fatta il</dt><dd class="col-sm-9">{{ $r->created_at->format('d/m/Y H:i') }}</dd>
        @if ($r->destinazione)<dt class="col-sm-3">Per</dt><dd class="col-sm-9">{{ $r->destinazione }}</dd>@endif
        @if ($r->note)<dt class="col-sm-3">Note</dt><dd class="col-sm-9 testo-libero">{{ $r->note }}</dd>@endif
        @if ($r->risposta)<dt class="col-sm-3">Risposta</dt><dd class="col-sm-9 testo-libero">{{ $r->risposta }}</dd>@endif
        @if ($gestisce && $r->decisa_il)<dt class="col-sm-3">Decisa da</dt><dd class="col-sm-9">{{ $r->decisore?->nominativo }}, {{ $r->decisa_il->format('d/m/Y H:i') }}</dd>@endif
        @if ($r->consegnata_il)<dt class="col-sm-3">Consegnata il</dt><dd class="col-sm-9">{{ $r->consegnata_il->format('d/m/Y H:i') }}@if ($gestisce && $r->consegnataDa), da {{ $r->consegnataDa->nominativo }}@endif</dd>@endif
    </dl></x-scheda>
    <x-scheda titolo="Materiale">
        @if ($decide)<form method="post" action="{{ route('magazzino.richieste.approva', $r) }}">@csrf @endif
        <x-tabella :colonne="$decide ? ['Articolo', 'Chiesti', 'In magazzino', 'Approvi'] : ['Articolo', 'Chiesti', 'Approvati']">
            @foreach ($r->righe as $x)<tr><td>@if ($gestisce)<a href="{{ route('magazzino.articoli.show', $x->articolo) }}">{{ $x->articolo->nome }}</a>@else{{ $x->articolo->nome }}@endif<br><small class="text-secondary">{{ $x->articolo->unita }}</small></td><td>{{ $x->chiesti }}</td>
                @if ($decide)<td>{{ $x->articolo->giacenza }}@if ($promessi[$x->articolo_id] ?? 0)<br><small class="text-secondary">{{ $promessi[$x->articolo_id] }} già approvati per altri</small>@endif</td><td><input class="form-control magazzino-quantita" type="number" inputmode="numeric" min="0" max="{{ $x->chiesti }}" name="approvati[{{ $x->id }}]" value="{{ old('approvati.'.$x->id, $x->approvati ?? min($x->chiesti, max(0, $x->articolo->giacenza - ($promessi[$x->articolo_id] ?? 0)))) }}" aria-label="Quantità approvata di {{ $x->articolo->nome }}"></td>
                @else<td>{{ $x->approvati ?? '-' }}</td>@endif</tr>@endforeach
        </x-tabella>
        @if ($decide)<div class="row"><x-campo nome="risposta" etichetta="Nota per chi ha chiesto" :valore="$r->risposta" maxlength="500" col="col-12" /></div>
            <div class="d-flex flex-wrap gap-2">@if ($r->stato === 'inviata')<button class="btn btn-primary btn-sm">Approva</button><button class="btn btn-outline-primary btn-sm" name="consegna" value="1">Approva e consegna ora</button>@else<button class="btn btn-primary btn-sm" name="consegna" value="1">Consegna</button><button class="btn btn-outline-primary btn-sm">Cambia le quantità</button>@endif <button type="button" class="btn btn-outline-danger btn-sm" data-modale="#modale-rifiuta">Rifiuta</button></div></form>@endif
        @if ($gestisce && $r->stato === 'consegnata')<button type="button" class="btn btn-outline-danger btn-sm" data-modale="#modale-indietro">Annulla la consegna</button>@endif
    </x-scheda>
    @if ($decide)<x-modale id="modale-rifiuta" titolo="Rifiuta la richiesta" :azione="route('magazzino.richieste.respingi', $r)" salva="Rifiuta"><x-area nome="risposta" etichetta="Motivo" maxlength="500" required aiuto="Lo legge chi ha fatto la richiesta." /></x-modale>@endif
    @if ($gestisce && $r->stato === 'consegnata')<x-modale id="modale-indietro" titolo="Annulla la consegna" :azione="route('magazzino.richieste.annulla-consegna', $r)" salva="Annulla la consegna"><p class="col-12">Il materiale torna in giacenza e la richiesta è di nuovo da consegnare.</p><x-campo nome="motivo" etichetta="Motivo" maxlength="200" required col="col-12" /></x-modale>@endif
</x-layout>
