@use('App\Models\Consultazione')
@php([$n, $tot] = $partecipazione)
<x-layout :titolo="$c->titolo" :percorso="['Consultazioni' => route('moduli.consultazioni.index')]">
    @if ($gestione)<x-slot:azioni>
        @if (! $c->pubblicata_il)<a class="btn btn-outline-primary btn-sm" href="{{ route('moduli.consultazioni.edit', $c) }}">Modifica</a><x-azione :url="route('moduli.consultazioni.pubblica', $c)" conferma="Pubblicare? Le domande non si potranno più cambiare." classe="btn btn-primary btn-sm">Pubblica</x-azione><x-azione :url="route('moduli.consultazioni.destroy', $c)" metodo="delete" conferma="Eliminare la bozza?" classe="btn btn-outline-danger btn-sm">Elimina</x-azione>
        @elseif ($c->aperta())<x-azione :url="route('moduli.consultazioni.promemoria', $c)" conferma="Inviare un promemoria a chi non ha risposto?" classe="btn btn-outline-primary btn-sm">Promemoria</x-azione><x-azione :url="route('moduli.consultazioni.chiudi', $c)" conferma="Chiudere ora? Non si potrà riaprire." classe="btn btn-outline-danger btn-sm">Chiudi ora</x-azione>@endif
        @if ($c->pubblicata_il && ! $c->chiusa())<button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-proroga">Cambia la chiusura</button>@endif
        @if ($esiti)<a class="btn btn-outline-primary btn-sm" href="{{ route('moduli.consultazioni.pdf', $c) }}">Esiti in PDF</a><x-esporta rotta="moduli.consultazioni.esporta" :parametri="['consultazione' => $c->id]" />@endif
    </x-slot:azioni> @endif
    <p class="text-secondary">Dal @giorno($c->apre) al @giorno($c->chiude). <span class="stato">{{ $c->stato }}</span></p>
    <div class="alert alert-info">@if ($c->anonima)Consultazione anonima. Il registro sa solo se hai già risposto: le risposte si sommano a quelle degli altri e non sono collegate a te. {{ $c->per_classe ? 'Gli esiti sono divisi per classe solo dove le risposte sono almeno '.$c->soglia.'.' : '' }}@else Consultazione nominale: la scuola vede il tuo nome accanto alle risposte.@endif</div>
    @if ($c->descrizione)<x-scheda><div class="testo-formattato">{!! $c->descrizione !!}</div></x-scheda>@endif
    @if ($puoRispondere)
        <x-scheda titolo="Le tue risposte"><form method="post" action="{{ route('moduli.consultazioni.rispondi', $c) }}" data-conferma="Inviare le risposte? Non potrai cambiarle.">@csrf<div class="row">@include('moduli.campi', ['campi' => $c->domande])</div>
            @if ($c->anonima && collect($c->domande)->contains('tipo', 'area'))<p class="small text-secondary">Nelle risposte scritte non indicare nomi o dettagli che ti rendano riconoscibile.</p>@endif<button class="btn btn-primary">Invia le risposte</button></form></x-scheda>
    @elseif ($risposto)<p><strong>Hai risposto.</strong></p>@endif
    @if ($gestione && ! $c->pubblicata_il)<x-scheda titolo="Anteprima"><p>Rivolta a: {{ mb_strtolower(collect($c->ruoli)->map(fn ($r) => Consultazione::RUOLI[$r])->join(', ')) }}, {{ $c->classi ? 'classi '.\App\Models\Classe::whereIn('id', $c->classi)->get()->pluck('nome')->join(', ') : 'tutta la scuola' }}.</p><fieldset disabled><div class="row">@include('moduli.campi', ['campi' => $c->domande])</div></fieldset></x-scheda>@endif
    @if ($gestione && $c->pubblicata_il)
        <div class="numeri"><div><strong>{{ $tot ? round($n * 100 / $tot) : 0 }}%</strong>Partecipazione: {{ $n }} su {{ $tot }}</div>@if (count($perRuolo) > 1)@foreach ($perRuolo as $r => [$x, $y])<div><strong>{{ round($x * 100 / max(1, $y)) }}%</strong>{{ $r }}: {{ $x }} su {{ $y }}</div>@endforeach @endif</div>
        @if (! $esiti)<p>{{ $c->chiusa() ? "Le risposte sono meno di {$c->soglia}: per tutelare l'anonimato gli esiti non si mostrano." : 'Gli esiti saranno visibili dopo la chiusura.' }}</p>@endif
    @endif
    @if ($esiti)<h2 class="h4">Esiti</h2>@foreach ($esiti as $e)<x-scheda :titolo="$e['domanda']['etichetta']">@include('moduli.consultazioni.esito')</x-scheda>@endforeach
        @if ($gestione && ! $c->anonima)<p><a href="{{ route('moduli.consultazioni.esporta', [$c, 'xlsx', 'nominale' => 1]) }}">Scarica le risposte di ciascuno (Excel)</a></p>@endif @endif
    @if ($gestione && $c->pubblicata_il && ! $c->chiusa())<x-modale id="modale-proroga" titolo="Cambia la data di chiusura" :azione="route('moduli.consultazioni.proroga', $c)"><x-campo nome="chiude" etichetta="Si chiude il" tipo="date" :valore="$c->chiude" col="col-12" required /></x-modale>@endif
</x-layout>
