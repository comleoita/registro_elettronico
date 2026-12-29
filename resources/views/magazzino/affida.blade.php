<x-layout titolo="Affida dei beni" :percorso="['Magazzino' => route('magazzino.index'), 'Beni della scuola' => route('magazzino.beni.index')]">
    @if ($fuori->isNotEmpty())<div class="alert alert-warning">Lasciati fuori perché già affidati o dismessi: {{ $fuori->map(fn ($b) => $b->codice.' '.$b->nome)->join(', ') }}.</div>@endif
    <div class="alert alert-info">Per i laboratori e le officine la persona a cui affidare i beni la indica il dirigente.</div>
    <form method="post" action="{{ route('magazzino.affidamenti.store') }}">@csrf
        <x-scheda :titolo="$beni->count() === 1 ? 'Un bene' : $beni->count().' beni'"><ul class="da-fare">@foreach ($beni as $b)<li><input type="hidden" name="beni[]" value="{{ $b->id }}">{{ $b->codice }} {{ $b->nome }}{{ $b->seriale ? ', matricola '.$b->seriale : '' }} <small class="text-secondary">{{ \App\Models\Magazzino\Bene::STATI[$b->stato] }}</small></li>@endforeach</ul></x-scheda>
        <x-scheda titolo="A chi"><div class="row">
            <x-scelta nome="user_id" etichetta="Persona" :opzioni="$persone->mapWithKeys(fn ($u) => [$u->id => $u->nominativo.' ('.mb_strtolower($u->ruolo->etichetta()).')'])" vuoto="Scegli" required /><x-campo nome="dal" etichetta="Data della consegna" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required />
            <x-scelta nome="aula_id" etichetta="Come responsabile di" :opzioni="$aule" vuoto="Nessuna aula: li tiene la persona" aiuto="Se scegli un'aula o un laboratorio, i beni risultano lì." /><x-campo nome="note" etichetta="Note per il verbale" maxlength="500" />
            @if ($protocolla !== null)<x-spunta nome="protocolla" etichetta="Protocolla il verbale di consegna" :valore="$protocolla" col="col-12" />@endif
        </div></x-scheda>
        <button class="btn btn-primary">Affida</button>
    </form>
</x-layout>
