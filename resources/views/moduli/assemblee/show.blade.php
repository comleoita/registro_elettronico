@use('App\Models\Assemblea')
<x-layout :titolo="$a->titolo.($a->classe ? ' '.$a->classe->nome : '')" :percorso="['Assemblee' => route('moduli.assemblee.index')]">
    @if ($a->annullabile(auth()->user()))<x-slot:azioni><x-azione :url="route('moduli.assemblee.annulla', $a)" :conferma="$a->stato === 'accolta' ? 'Annullare l\'assemblea? Le famiglie saranno avvisate.' : 'Annullare la richiesta?'" classe="btn btn-outline-danger btn-sm">Annulla</x-azione></x-slot:azioni> @endif
    <x-protocollo :di="$a" :tipi="$a->decisa_il ? ['richiesta_assemblea', 'esito_assemblea'] : ['richiesta_assemblea']" />
    <div class="row"><div class="col-lg-7"><x-scheda titolo="Richiesta"><dl class="row mb-0">
        <dt class="col-sm-4">Stato</dt><dd class="col-sm-8"><span class="stato stato-{{ $a->stato }}">{{ Assemblea::STATI[$a->stato] }}</span>@if ($a->decisa_il) <small class="text-secondary">{{ $a->decisore?->nominativo }}, {{ $a->decisa_il->format('d/m/Y H:i') }}</small>@endif</dd>
        @if ($a->nota)<dt class="col-sm-4">Nota</dt><dd class="col-sm-8 testo-libero">{{ $a->nota }}</dd>@endif
        <dt class="col-sm-4">Giorno</dt><dd class="col-sm-8">{{ ucfirst($a->data->translatedFormat('l')) }} {{ $a->data->format('d/m/Y') }}</dd>
        <dt class="col-sm-4">Ore</dt><dd class="col-sm-8">{{ $a->orario }}</dd>
        @if ($a->luogo)<dt class="col-sm-4">Luogo</dt><dd class="col-sm-8">{{ $a->luogo }}</dd>@endif
        <dt class="col-sm-4">Ordine del giorno</dt><dd class="col-sm-8 testo-libero">{{ $a->ordine_giorno }}</dd>
        @if ($a->esperti)<dt class="col-sm-4">Esperti invitati</dt><dd class="col-sm-8 testo-libero">{{ $a->esperti }}</dd>@endif
        <dt class="col-sm-4">Chiesta da</dt><dd class="col-sm-8">{{ $a->autore->nominativo }}, {{ $a->created_at->format('d/m/Y H:i') }}</dd>
        <dt class="col-sm-4">Dichiara che</dt><dd class="col-sm-8 mb-0">@if ($a->classe_id)i docenti delle ore sono d'accordo{{ $a->docenti ? ': '.implode(', ', $a->docenti) : '' }}@else la chiede la maggioranza del comitato studentesco o almeno il 10% degli studenti @endif</dd>
    </dl></x-scheda></div>
    @if ($decide)<div class="col-lg-5"><x-scheda titolo="Decisione">
        @if ($impedimento)<div class="alert alert-danger">{{ $impedimento }}</div>@endif
        @foreach ($avvertenze as $x)<div class="alert alert-warning">{{ $x }}</div>@endforeach
        <form method="post" action="{{ route('moduli.assemblee.decidi', $a) }}">@csrf<div class="row"><x-area nome="nota" etichetta="Nota per chi l'ha chiesta" maxlength="1000" aiuto="Obbligatoria se non la approvi." /></div>
            <div class="d-flex gap-2">@if (! $impedimento)<button class="btn btn-primary btn-sm" name="esito" value="accolta">Approva</button>@endif<button class="btn btn-outline-danger btn-sm" name="esito" value="respinta">Non approvare</button></div></form>
    </x-scheda></div>@endif</div>
</x-layout>
