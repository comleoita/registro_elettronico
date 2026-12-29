@use('App\Models\Magazzino\Bene')
<x-layout :titolo="'Affidamento a '.$a->persona" :percorso="$gestisce ? ['Magazzino' => route('magazzino.index'), 'Affidamenti' => route('magazzino.affidamenti.index')] : ['Materiale e beni' => route('magazzino.mie')]">
    <x-slot:azioni><a class="btn btn-primary btn-sm" href="{{ route('magazzino.affidamenti.verbale', $a) }}">Verbale di consegna</a>@if ($gestisce && modulo('protocollo') && $a->protocolli->isEmpty()) <x-azione :url="route('magazzino.affidamenti.protocolla', $a)" classe="btn btn-outline-primary btn-sm">Protocolla</x-azione>@endif</x-slot:azioni>
    @if ($gestisce && $cessato && $aperte->isNotEmpty())<div class="alert alert-warning">Questa persona non risulta più in servizio: i beni vanno restituiti.</div>@endif
    <x-scheda titolo="Consegna"><dl class="row mb-0">
        <dt class="col-sm-3">Dal</dt><dd class="col-sm-9">@giorno($a->dal)</dd>@if ($a->luogo)<dt class="col-sm-3">Responsabile di</dt><dd class="col-sm-9">{{ $a->luogo }}</dd>@endif
        @if ($a->note)<dt class="col-sm-3">Note</dt><dd class="col-sm-9 testo-libero">{{ $a->note }}</dd>@endif
        <dt class="col-sm-3">Consegnato da</dt><dd class="col-sm-9">{{ $a->operatore }}</dd>
        @if ($a->protocolli->isNotEmpty())<dt class="col-sm-3">Protocollo</dt><dd class="col-sm-9">@include('protocollo.inriga', ['di' => $a])</dd>@endif
    </dl></x-scheda>
    @if (($riconsegne = $a->righe->whereNotNull('riconsegna')->groupBy('riconsegna')->sortKeys())->isNotEmpty())
        <x-scheda titolo="Verbali di riconsegna"><ul class="da-fare">@foreach ($riconsegne as $n => $righe)<li><a href="{{ route('magazzino.affidamenti.riconsegna', [$a, $n]) }}">Riconsegna n. {{ $n }} del {{ $righe->first()->restituito_il->format('d/m/Y') }}</a>: {{ $righe->count() === 1 ? 'un bene' : $righe->count().' beni' }}</li>@endforeach</ul></x-scheda>
    @endif
    <x-scheda titolo="Beni">
        @if ($gestisce && $aperte->isNotEmpty())<form method="post" action="{{ route('magazzino.affidamenti.restituisci', $a) }}">@csrf @endif
        <x-tabella :colonne="['Bene', 'Alla consegna', 'Restituzione']">
            @foreach ($a->righe as $r)<tr><td>@if ($gestisce && $r->aperto_id)<x-spunta nome="righe[]" :val="$r->id" :etichetta="$r->descrizione" :valore="$errors->isEmpty() || in_array((string) $r->id, (array) old('righe'), true)" col="" />@elseif ($gestisce)<a href="{{ route('magazzino.beni.show', $r->bene_id) }}">{{ $r->descrizione }}</a>@else{{ $r->descrizione }}@endif</td><td>{{ Bene::STATI[$r->stato_consegna] }}</td>
                <td>@if ($r->restituito_il)@giorno($r->restituito_il), {{ mb_strtolower(Bene::STATI[$r->stato_restituzione]) }}@if ($r->note_restituzione)<br><small class="text-secondary">{{ $r->note_restituzione }}</small>@endif @else Da restituire @endif</td></tr>@endforeach
        </x-tabella>
        @if ($gestisce && $aperte->isNotEmpty())
            <h3 class="h6 mt-4">Restituzione dei beni spuntati</h3>
            <div class="row"><x-campo nome="restituito_il" etichetta="Data" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" col="col-md-4" required /><x-scelta nome="stato" etichetta="Come sono tornati" :opzioni="Bene::STATI" valore="buono" col="col-md-4" required /><x-scelta nome="aula_id" etichetta="Dove vanno ora" :opzioni="$aule" :valore="$a->aula_id" vuoto="Nessuna aula" col="col-md-4" /><x-campo nome="posto" etichetta="Posto" maxlength="100" col="col-md-4" /><x-campo nome="note" etichetta="Note" maxlength="300" col="col-md-8" /></div>
            <button class="btn btn-primary btn-sm">Registra la restituzione</button></form>@endif
    </x-scheda>
</x-layout>
