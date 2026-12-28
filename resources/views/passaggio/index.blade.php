@php
    $attesa = $passaggi->filter->incompleto()->count();
    $n = fn ($esito) => $passaggi->where('esito', $esito)->count();
@endphp
<x-layout titolo="Nuovo anno {{ $bozza->nome }}">
    <p class="lead">In preparazione: l'anno {{ $corrente->nome }} non cambia finché non attivi quello nuovo.</p>
    <div class="numeri"><div><strong>{{ $n('promosso') }}</strong>Promossi</div><div><strong>{{ $n('ripete') }}</strong>Ripetono l'anno</div><div><strong>{{ $n('esce') }}</strong>Lasciano la scuola</div><div><strong>{{ $attesa }}</strong>Senza destinazione</div></div>

    <x-scheda titolo="1. Dove vanno gli studenti">
        <x-slot:azioni><x-azione :url="route('passaggio.aggiorna')" classe="btn btn-outline-primary btn-sm">Aggiorna con gli scrutini</x-azione></x-slot:azioni>
        <p>Le destinazioni arrivano dagli scrutini finali chiusi. Apri una classe per cambiarle a mano.</p>
        <x-tabella :colonne="['Classe', 'Scrutinio finale', 'I promossi vanno in', 'Studenti', 'Senza destinazione', '']" vuoto="Nessuna classe.">
            @foreach ($classi as $c)
                @php
                    $suoi = $perClasse[$c->id] ?? collect();
                    $manca = $suoi->filter->incompleto()->count();
                    $chiuso = $c->scrutini->contains(fn ($s) => $s->periodo->finale && $s->chiuso());
                @endphp
                <tr><td><strong>{{ $c->nome }}</strong><br><small class="text-secondary">{{ $c->indirizzo }}</small></td><td>{{ $chiuso ? 'Chiuso' : 'Da chiudere' }}</td>
                    <td>{{ \App\Services\PassaggioAnno::ultimoAnno($c) ? 'Fine del corso' : ($nuove->firstWhere('precedente_id', $c->id)?->nome ?? 'Classe tolta') }}</td>
                    <td>{{ $suoi->count() }}</td><td>@if ($manca)<span class="insufficiente">{{ $manca }}</span>@else 0 @endif</td>
                    <td><a href="{{ route('passaggio.classe', $c) }}" aria-label="Apri la {{ $c->nome }}">Apri</a></td></tr>
            @endforeach
        </x-tabella>
    </x-scheda>

    <x-scheda titolo="2. Classi del nuovo anno">
        <x-slot:azioni><button type="button" class="btn btn-outline-primary btn-sm" data-modale="#nuova-classe">Aggiungi una classe</button></x-slot:azioni>
        <p>Le prime restano vuote: i nuovi iscritti si importano dopo l'attivazione. Allora potrai anche completare cattedre e coordinatori.</p>
        <x-tabella :colonne="['Classe', 'Arriva da', 'Studenti', 'Ore assegnate', 'Coordinatore', '']" vuoto="Nessuna classe.">
            @foreach ($nuove as $c)
                <tr><td><strong>{{ $c->nome }}</strong><br><small class="text-secondary">{{ $c->indirizzo }}</small></td><td>{{ $c->precedente?->nome ?? 'Nuovi iscritti' }}</td><td>{{ $nuovi[$c->id] ?? 0 }}</td><td>{{ (int) $c->cattedre_sum_ore_settimanali }}</td><td>{{ $c->coordinatore?->nominativo ?? 'Da scegliere' }}</td>
                    <td><x-azione :url="route('passaggio.eliminaClasse', $c)" metodo="delete" classe="btn btn-link btn-xs" conferma="Togliere la {{ $c->nome }} dal nuovo anno? I suoi studenti resteranno senza destinazione.">Togli</x-azione></td></tr>
            @endforeach
        </x-tabella>
    </x-scheda>

    <x-scheda titolo="3. Attiva il nuovo anno">
        @if ($controlli['blocchi'])<div class="alert alert-warning"><strong>Prima di attivare:</strong><ul class="mb-0">@foreach ($controlli['blocchi'] as $x)<li>{{ $x }}</li>@endforeach</ul></div>@endif
        @if ($controlli['avvisi'])<div class="alert alert-info"><strong>Da controllare:</strong><ul class="mb-0">@foreach ($controlli['avvisi'] as $x)<li>{{ $x }}</li>@endforeach</ul><a href="{{ route('archivio.index', ['anno' => $corrente->id]) }}">Apri l'archivio dei registri</a></div>@endif
        <p>Gli studenti passano nelle nuove classi e il registro mostra a tutti il nuovo anno. Voti, assenze e scrutini del {{ $corrente->nome }} restano conservati. L'orario e le ore a disposizione si rifanno.</p>
        @cannot('dirigente')<p class="mb-0">Solo il dirigente scolastico può attivare il nuovo anno.</p>@else
        @if (! $controlli['blocchi'])<form method="post" action="{{ route('passaggio.attiva') }}" class="pt-3" data-conferma="Attivare l'anno {{ $bozza->nome }} per tutta la scuola?">@csrf<div class="row">
            <x-spunta nome="disattiva" etichetta="Disattiva le utenze di chi lascia la scuola e dei genitori senza altri figli iscritti" col="col-12" />
            <x-campo nome="conferma" etichetta="Per confermare scrivi {{ $bozza->nome }}" col="col-md-4" autocomplete="off" required /></div>
            <button class="btn btn-primary">Attiva il {{ $bozza->nome }}</button></form>@endif
        @endcannot
    </x-scheda>

    <p><x-azione :url="route('passaggio.elimina')" metodo="delete" classe="btn btn-link btn-sm text-danger" conferma="Eliminare la preparazione del {{ $bozza->nome }}? Classi e destinazioni scelte andranno perse; l'anno in corso non cambia.">Elimina la preparazione e ricomincia</x-azione></p>

    <x-modale id="nuova-classe" titolo="Nuova classe" :azione="route('passaggio.aggiungiClasse')" salva="Aggiungi"><div class="row">
        <x-scelta nome="ordine" etichetta="Ordine di scuola" :opzioni="\App\Support\TipoScuola::ordini()" :valore="$classi->countBy('ordine')->sortDesc()->keys()->first()" col="col-12" required />
        <x-campo nome="anno" etichetta="Anno di corso" tipo="number" min="1" max="5" valore="1" col="col-4" required /><x-campo nome="sezione" etichetta="Sezione" maxlength="10" col="col-4" required /><x-campo nome="ore_settimanali" etichetta="Ore alla settimana" tipo="number" min="10" max="50" valore="30" col="col-4" required />
        <x-scelta nome="indirizzo_id" etichetta="Indirizzo di studio" :opzioni="$indirizzi->pluck('nome', 'id')" vuoto="Nessuno" col="col-12" />
        @if ($plessi = \App\Models\Plesso::scelte())<x-scelta nome="sede" etichetta="Plesso" :opzioni="$plessi" vuoto="Non indicato" col="col-12" />@endif
    </div></x-modale>
</x-layout>
