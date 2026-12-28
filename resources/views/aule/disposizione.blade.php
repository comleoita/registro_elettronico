@php($R = \App\Models\Aule\Regola::class)
<x-layout titolo="Disposizione delle classi" :percorso="['Aule e spazi' => route('aule.index')]">
    <link rel="stylesheet" href="{{ risorsa('css/aule.css') }}">
    <p>Il registro propone un'aula per ogni classe seguendo le tue regole. Poi la ritocchi trascinando le classi: vale solo quando la confermi.</p>
    @if ($d->itineranti()->isNotEmpty())<p>Fanno lezione solo nelle <a href="{{ route('aule.dada') }}">aule per materia</a>, quindi qui non compaiono: {{ $d->itineranti()->pluck('nome')->join(', ', ' e ') }}.</p>@endif
    <x-scheda titolo="Proposte">
        @foreach ($proposte as $p)<div class="regola"><span><a href="{{ route('aule.disposizione.proposta', $p) }}"><strong>{{ $p->nome }}</strong></a>@if ($p->confermata_il) <span class="badge bg-success">In uso</span>@endif<br><small>{{ implode(', ', array_filter([$p->autore?->nominativo, $p->confermata_il?->format('\c\o\n\f\e\r\m\a\t\a \i\l d/m/Y')])) }}</small></span>
            @unless ($p->confermata_il)<x-azione :url="route('aule.disposizione.elimina', $p)" metodo="delete" conferma="Eliminare questa proposta?" classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endunless</div>@endforeach
        <form method="post" action="{{ route('aule.disposizione.proponi') }}" class="mt-3">@csrf<div class="row"><x-campo nome="nome" etichetta="Nome della proposta" maxlength="80" col="col-md-6" placeholder="Per esempio: settembre, prima prova" /></div>
            <button class="btn btn-primary btn-sm">Proponi una disposizione</button> <button class="btn btn-outline-primary btn-sm" name="attuale" value="1">Parti dalle aule attuali</button></form>
    </x-scheda>
    <x-scheda titolo="Regole">
        <p>Quelle obbligatorie non si violano mai: piuttosto una classe resta senza aula. Le altre si seguono il più possibile, secondo quanto contano.</p>
        @foreach ($regole as $r)<div @class(['regola', 'spenta' => ! $r->attiva])><span>{{ $d->descrivi($r) }}</span><div class="d-flex flex-wrap gap-2"><form method="post" action="{{ route('aule.disposizione.regola.aggiorna', $r) }}">@csrf @method('put')
            <label class="visually-hidden" for="forza-{{ $r->id }}">Quanto conta: {{ $d->descrivi($r) }}</label><select id="forza-{{ $r->id }}" name="forza"><option value="0" @selected($r->attiva && $r->obbligatoria)>Obbligatoria</option>@foreach (array_reverse($R::PESI, true) as $k => $n)<option value="{{ $k }}" @selected($r->attiva && ! $r->obbligatoria && $r->peso === $k)>{{ $n }}</option>@endforeach<option value="-1" @selected(! $r->attiva)>Spenta</option></select><button class="btn btn-outline-primary btn-xs">Salva</button></form>
            @unless ($r->base())<x-azione :url="route('aule.disposizione.regola.elimina', $r)" metodo="delete" conferma="Eliminare questa regola?" classe="btn btn-outline-danger btn-xs">Elimina</x-azione>@endunless</div></div>@endforeach
    </x-scheda>
    <x-pannello titolo="Nuova regola"><form method="post" action="{{ route('aule.disposizione.regola.crea') }}" data-regola="{{ json_encode($R::TIPI) }}">@csrf<div class="row">
        <x-scelta nome="tipo" etichetta="Regola" :opzioni="array_map(fn ($t) => $t[0], $R::TIPI)" col="col-md-8" required />
        <x-scelta nome="forza" etichetta="Quanto conta" :opzioni="[0 => 'Obbligatoria'] + array_reverse($R::PESI, true)" :valore="3" col="col-md-4" required />
        <x-scelta nome="chi[]" etichetta="Classi" :opzioni="$classi" multiple size="8" required aiuto="Ctrl o Cmd per più di una. Anno e percorso valgono insieme: per esempio le prime dei licei." />
        <x-scelta nome="altri[]" etichetta="Lontane da" :opzioni="$classi" multiple size="8" aiuto="Su un altro piano o ad almeno {{ \App\Services\Aule\Disposizione::LONTANO }} metri." />
        <x-scelta nome="dove[]" etichetta="Luoghi" :opzioni="$luoghi" multiple size="8" aiuto="I piani compaiono dopo il disegno della scuola." /></div>
        <button class="btn btn-primary btn-sm">Aggiungi la regola</button></form></x-pannello>
    <script src="{{ risorsa('js/aule.js') }}" defer></script>
</x-layout>
