@use('App\Models\Magazzino\Bene')
<x-layout titolo="Beni del tuo plesso" :percorso="['Materiale e beni' => route('magazzino.mie')]">
    <x-slot:azioni><button type="button" class="btn btn-primary btn-sm" data-modale="#modale-segnala" data-dati="{{ json_encode(['titolo' => 'Segnala al DSGA', 'campi' => ['bene_id' => '']]) }}">Segnala</button></x-slot:azioni>
    <p>Sei sub-consegnatario di: <strong>{{ implode(', ', $plessi) }}</strong>. Segnala al DSGA guasti, spostamenti e mancanze.</p>
    <form class="row align-items-end"><x-campo nome="q" etichetta="Numero d'inventario o nome" :valore="request('q')" col="col-md-5" /><div class="col-md-3 mb-4"><button class="btn btn-outline-primary btn-sm">Cerca</button></div></form>
    <x-tabella :colonne="['N.', 'Bene', 'Dove', 'Stato', '']" vuoto="Nessun bene inventariato nelle aule del tuo plesso.">
        @foreach ($beni as $b)<tr><td>{{ $b->numero_inventario }}</td><td>{{ $b->nome }}<br><small class="text-secondary">{{ $b->registro->nome }}</small></td><td>{{ $b->aula->sede }}, {{ $b->dove }}</td><td>{{ Bene::STATI[$b->stato] }}</td><td><button type="button" class="btn btn-link btn-xs" data-modale="#modale-segnala" data-dati="{{ json_encode(['titolo' => 'Segnala: inv. '.$b->numero_inventario.' '.$b->nome, 'campi' => ['bene_id' => $b->id]]) }}">Segnala</button></td></tr>@endforeach
    </x-tabella>{{ $beni->links('pagine') }}
    <x-scheda titolo="Le tue segnalazioni"><ul class="da-fare">@forelse ($mie as $s)<li>{{ $s->created_at->format('d/m/Y') }}{{ $s->bene ? ', '.$s->bene->nome : '' }}: {{ $s->testo }}<br><small class="text-secondary">{{ $s->vista_il ? 'Risposta: '.$s->esito : 'In attesa di risposta' }}</small></li>@empty<li>Nessuna.</li>@endforelse</ul></x-scheda>
    <x-modale id="modale-segnala" titolo="Segnala al DSGA" :azione="route('magazzino.inventario.plesso.segnala')" salva="Invia"><input type="hidden" name="bene_id" value="{{ old('bene_id') }}"><x-scelta nome="sede" etichetta="Plesso" :opzioni="array_combine($plessi, $plessi)" :valore="$plessi[0]" col="col-12" /><x-area nome="testo" etichetta="Che cosa è successo" maxlength="500" righe="3" /></x-modale>
</x-layout>
