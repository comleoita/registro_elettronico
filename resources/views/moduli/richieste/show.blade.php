@php($mia = $r->autore_id === auth()->id())
<x-layout :titolo="$r->titolo" :percorso="['Richieste' => route('moduli.richieste.index', ['vista' => $gestisce && ! $mia ? 'gestione' : 'mie'])]">
    <x-slot:azioni>@if ($riservata)<a class="btn btn-outline-primary btn-sm" href="{{ route('moduli.richieste.pdf', $r) }}">Scarica PDF</a>@endif @if ($mia && $r->annullabile())<x-azione :url="route('moduli.richieste.annulla', $r)" conferma="Annullare la richiesta?" classe="btn btn-outline-danger btn-sm">Annulla la richiesta</x-azione>@endif</x-slot:azioni>
    <x-protocollo :di="$r" :tipi="array_values(array_unique(array_filter([\App\Services\DocumentiProtocollo::tipoRichiesta($r), $r->esito && $r->modulo?->pratica ? \App\Services\DocumentiProtocollo::tipoRichiesta($r, true) : null])))" />
    <div class="row"><div class="col-lg-7">
        <x-scheda :titolo="'Richiesta n. '.$r->id"><dl class="row mb-0">
            <dt class="col-sm-4">Stato</dt><dd class="col-sm-8"><span class="stato stato-{{ $r->esito ?? $r->stato }}">{{ $r->stato_testo }}</span></dd>
            @if ($r->alunno)<dt class="col-sm-4">Studente</dt><dd class="col-sm-8">{{ $r->alunno->nominativo }}</dd>@endif
            @if ($r->classe)<dt class="col-sm-4">Classe</dt><dd class="col-sm-8">{{ $r->classe->nome_completo }}</dd>@endif
            <dt class="col-sm-4">Inviata da</dt><dd class="col-sm-8">{{ $r->autore->nominativo }}, {{ $r->created_at->format('d/m/Y H:i') }}</dd>
            @if ($r->dal)<dt class="col-sm-4">{{ $r->al->ne($r->dal) ? 'Periodo' : 'Giorno' }}</dt><dd class="col-sm-8">{{ $r->periodo }}</dd>@endif
            @if ($r->permesso)<dt class="col-sm-4">{{ $r->personale() ? 'Orario' : 'Permesso' }}</dt><dd class="col-sm-8">{{ $r->permesso }}{{ $registrata && $r->orario() ? '. Già registrato in classe.' : '' }}</dd>@endif
            @if ($riservata)@foreach ($r->lette() as [$d, $v])<dt class="col-sm-4">{{ $d }}</dt><dd class="col-sm-8 testo-libero">{{ $v !== '' ? $v : '-' }}</dd>@endforeach
                @if ($r->allegati->isNotEmpty())<dt class="col-sm-4">Allegati</dt><dd class="col-sm-8">@foreach ($r->allegati as $f)<a href="{{ route('allegati.scarica', $f) }}">{{ $f->nome }}</a><br>@endforeach</dd>@endif
            @endif
        </dl></x-scheda>
    </div><div class="col-lg-5">
        @if ($decide && in_array($r->stato, ['inviata', 'accolta', 'respinta'], true) && ! $registrata)
            <x-scheda :titolo="$r->stato === 'inviata' ? 'Decisione' : 'Cambia la decisione'"><form method="post" action="{{ route('moduli.richieste.decidi', $r) }}">@csrf<div class="row"><x-area nome="nota" etichetta="Nota per chi l'ha inviata" maxlength="1000" aiuto="Obbligatoria se la respingi." /></div>
                <div class="d-flex gap-2">@if ($r->stato !== 'accolta')<button class="btn btn-primary btn-sm" name="esito" value="accolta">Accogli</button>@endif @if ($r->stato !== 'respinta')<button class="btn btn-outline-danger btn-sm" name="esito" value="respinta">{{ $r->stato === 'accolta' ? 'Revoca e respingi' : 'Respingi' }}</button>@endif</div></form></x-scheda>
        @endif
        @if ($r->personale() && $r->esito === 'accolta' && auth()->user()->dirigenza())<x-scheda titolo="Ore da coprire"><p>{{ $r->codice === 'scambio' ? 'Le ore scambiate risultano già coperte.' : 'Il docente risulta assente.' }}</p><a class="btn btn-outline-primary btn-sm" href="{{ route('sostituzioni.index', ['data' => $r->dal->format('Y-m-d')]) }}">Apri assenze e supplenze</a></x-scheda>@endif
        @if ($riservata)<x-scheda titolo="Storico"><ul class="storico">@foreach ($r->passaggi as $p)<li><strong>{{ \App\Models\Richiesta::STATI[$p->stato] }}</strong> <small class="text-secondary">{{ $p->created_at->format('d/m/Y H:i') }}, {{ $p->user?->nominativo }}</small>@if ($p->nota)<br><span class="testo-libero">{{ $p->nota }}</span>@endif</li>@endforeach</ul>
            @if ($gestisce && $r->stato !== 'archiviata' && ($r->stato !== 'inviata' || ! $r->modulo->pratica))<x-azione :url="route('moduli.richieste.archivia', $r)" classe="btn btn-outline-primary btn-sm">Archivia</x-azione>@endif</x-scheda>@endif
    </div></div>
</x-layout>
