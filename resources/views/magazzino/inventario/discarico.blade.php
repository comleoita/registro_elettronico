@use('App\Models\Inventario\Discarico')
@use('App\Services\Magazzino')
<x-layout :titolo="$d->emesso() ? 'Discarico n. '.$d->numero : 'Discarico in preparazione'" :percorso="['Magazzino' => route('magazzino.index'), 'Inventario' => route('magazzino.inventario.index'), 'Discarichi' => route('magazzino.inventario.discarichi.index')]">
    <x-slot:azioni>
        <a class="btn btn-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.pdf', [$d, 'provvedimento']) }}">{{ $d->emesso() ? 'Provvedimento' : 'Bozza del provvedimento' }}</a>
        @if ($d->relazione_dsga)<a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.pdf', [$d, 'relazione']) }}">Relazione del DSGA</a>@endif
        @if ($d->commissione)<a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.pdf', [$d, 'verbale']) }}">Verbale della commissione</a>@endif
        @if ($parti['avviso'])<a class="btn btn-outline-primary btn-sm" href="{{ route('magazzino.inventario.discarichi.pdf', [$d, 'avviso']) }}">Avviso di vendita</a>@endif
        @if ($d->emesso() && modulo('protocollo') && $d->protocolli->isEmpty())@can('tiene-inventario')<x-azione :url="route('magazzino.inventario.discarichi.protocolla', $d)" classe="btn btn-outline-primary btn-sm">Protocolla</x-azione>@endcan @endif
    </x-slot:azioni>
    <p><strong>{{ Discarico::CAUSE[$d->causa] }}.</strong> @if ($d->emesso())Emesso il @giorno($d->data) da {{ $d->dirigente }}. Non si modifica più. @include('protocollo.inriga', ['di' => $d])@endif</p>
    @if (! $d->emesso())
        @if ($manca)<div class="alert alert-warning"><strong>Che cosa manca</strong><ul class="mb-0">@foreach ($manca as $m)<li>{{ $m }}</li>@endforeach</ul></div>
        @else<div class="alert alert-success">C'è tutto: il dirigente può emettere il provvedimento.</div>@endif
    @endif

    @if ($scrive)<form method="post" action="{{ route('magazzino.inventario.discarichi.update', $d) }}">@csrf @method('put')@endif
    <x-scheda titolo="Beni"><x-tabella :colonne="$parti['stima'] ? ['N.', 'Bene', 'Valore in inventario', 'Valore stimato (€)'] : ['N.', 'Bene', 'Valore in inventario']">
        @foreach ($d->righe as $r)<tr><td>{{ $r->bene->numero_inventario }}</td><td><a href="{{ route('magazzino.beni.show', $r->bene_id) }}">{{ $r->bene->nome }}</a><br><small class="text-secondary">{{ $r->bene->registro->nome }}</small></td><td class="text-nowrap">{{ Magazzino::euro($r->bene->valore) }}</td>
            @if ($parti['stima'])<td>@if ($scrive)<label class="visually-hidden" for="st{{ $r->id }}">Valore stimato di {{ $r->bene->nome }}</label><input class="form-control" type="number" min="0" step="0.01" id="st{{ $r->id }}" name="stime[{{ $r->id }}]" value="{{ old('stime.'.$r->id, $r->valore_stimato) }}">@else{{ Magazzino::euro($r->valore_stimato) }}@endif</td>@endif</tr>@endforeach
    </x-tabella></x-scheda>

    @if ($scrive)
        <x-scheda titolo="Dati del provvedimento"><div class="row">
            <x-area nome="motivazione" etichetta="Motivazione" :valore="$d->motivazione" />
            @if ($parti['denuncia'])<x-campo nome="denuncia" etichetta="Denuncia: autorità, numero e data" :valore="$d->denuncia" maxlength="200" col="col-12" aiuto="La copia va caricata fra gli allegati." />@endif
            @if ($parti['relazione'])<x-area nome="relazione_dsga" etichetta="Relazione del DSGA sulle circostanze" :valore="$d->relazione_dsga" righe="5" />@endif
            @if ($parti['responsabilita'])<x-scelta nome="responsabilita" etichetta="Responsabilità" :opzioni="['esclusa' => 'Nessuna responsabilità', 'reintegro' => 'Obbligo di reintegro']" :valore="$d->responsabilita" vuoto="Da decidere" /><x-area nome="responsabilita_testo" etichetta="Perché" :valore="$d->responsabilita_testo" />@endif
            @if ($parti['commissione'])<x-area nome="commissione" etichetta="Commissione interna: un nome per riga, almeno tre" :valore="implode(PHP_EOL, $d->commissione ?? [])" /><x-area nome="verbale_commissione" etichetta="Verbale della commissione" :valore="$d->verbale_commissione" /><x-campo nome="verbale_il" etichetta="Data del verbale" tipo="date" :valore="$d->verbale_il" :max="today()->format('Y-m-d')" />@endif
            @if ($parti['avviso'])<x-campo nome="avviso_il" etichetta="Avviso sul sito e agli studenti il" tipo="date" :valore="$d->avviso_il" :max="today()->format('Y-m-d')" /><x-campo nome="offerte_entro" etichetta="Offerte entro il" tipo="date" :valore="$d->offerte_entro" />@endif
            @if ($parti['offerte'])
                <fieldset class="col-12"><legend class="h6">Offerte ricevute</legend>
                    @foreach (range(0, max(2, count($d->offerte ?? []))) as $i)<div class="row"><x-campo :nome="'offerte['.$i.'][offerente]'" etichetta="Offerente" :valore="$d->offerte[$i]['offerente'] ?? null" maxlength="150" col="col-8" /><x-campo :nome="'offerte['.$i.'][importo]'" etichetta="Importo (€)" tipo="number" min="0" step="0.01" :valore="$d->offerte[$i]['importo'] ?? null" col="col-4" /></div>@endforeach
                    <p class="small text-secondary">Salva per avere altre righe.</p></fieldset>
            @endif
            @if ($parti['deserta'])<x-spunta nome="gara_deserta" etichetta="La gara è andata deserta" :valore="$d->gara_deserta" col="col-12" />@endif
            @if ($parti['destinatario'])<x-campo nome="destinatario" etichetta="A chi va il bene" :valore="$d->destinatario" maxlength="200" col="col-12" />@endif
            @if ($parti['prezzo'])<x-campo nome="corrispettivo" etichetta="Prezzo (€)" tipo="number" min="0" step="0.01" :valore="$d->corrispettivo" /><x-campo nome="versamento" etichetta="Estremi del versamento" :valore="$d->versamento" maxlength="200" />@endif
        </div></x-scheda>
        <button class="btn btn-primary btn-sm mb-4">Salva</button></form>
    @else
        <x-scheda titolo="Dati del provvedimento"><dl class="row mb-0">
            @foreach (['Motivazione' => $d->motivazione, 'Denuncia' => $d->denuncia, 'Relazione del DSGA' => $d->relazione_dsga, 'Responsabilità' => $d->responsabilita ? ($d->responsabilita === 'reintegro' ? 'Obbligo di reintegro. ' : 'Nessuna responsabilità. ').$d->responsabilita_testo : null, 'Commissione' => implode(', ', $d->commissione ?? []), 'Verbale della commissione' => $d->verbale_commissione, 'A chi va' => $d->destinatario, 'Prezzo' => Magazzino::euro($d->corrispettivo), 'Versamento' => $d->versamento] as $n => $v)
                @if ($v)<dt class="col-sm-3">{{ $n }}</dt><dd class="col-sm-9 testo-libero">{{ $v }}</dd>@endif
            @endforeach
        </dl></x-scheda>
    @endif

    <x-scheda titolo="Allegati">
        @if ($scrive)<x-slot:azioni><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#modale-allegato">Aggiungi</button></x-slot:azioni> @endif
        <ul class="da-fare">@forelse ($d->allegati as $a)<li><a href="{{ route('allegati.scarica', $a) }}">{{ $a->nome }}</a> @if ($scrive)<x-azione :url="route('magazzino.inventario.discarichi.allegati.elimina', [$d, $a])" metodo="delete" conferma="Togliere l'allegato?" classe="btn btn-link btn-xs">Togli</x-azione>@endif</li>@empty<li>Nessun allegato.</li>@endforelse</ul>
    </x-scheda>

    @if ($scrive)
        @can('dirigente')
            <x-scheda titolo="Emissione"><p>Il provvedimento toglie i beni dall'inventario. Dopo non si modifica più. Salva le modifiche prima di emettere.</p>
                <form method="post" action="{{ route('magazzino.inventario.discarichi.emetti', $d) }}" data-conferma="Emettere il provvedimento? Dopo non si può più modificare.">@csrf<div class="row align-items-end"><x-campo nome="numero" etichetta="Numero del provvedimento" maxlength="30" required col="col-md-4" /><x-campo nome="data" etichetta="Data" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required col="col-md-4" /><x-spunta nome="conferma" etichetta="Ho controllato i beni e i dati" col="col-md-4" required /></div><button class="btn btn-primary btn-sm" @disabled($manca)>Emetti il provvedimento</button></form>
            </x-scheda>
        @endcan
        <x-azione :url="route('magazzino.inventario.discarichi.destroy', $d)" metodo="delete" conferma="Eliminare la bozza?" classe="btn btn-outline-danger btn-sm">Elimina la bozza</x-azione>
        <x-modale id="modale-allegato" titolo="Aggiungi un allegato" :azione="route('magazzino.inventario.discarichi.allegati', $d)" :file="true" salva="Carica"><div class="col-12"><label class="form-label" for="file-discarico">File</label><input type="file" id="file-discarico" name="allegati[]" multiple required class="form-control"></div></x-modale>
    @endif
</x-layout>
