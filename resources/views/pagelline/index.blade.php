<x-layout titolo="Pagelline per le famiglie" :percorso="['Scrutini' => route('scrutini.index')]">
    <x-slot:azioni>
        @if (auth()->user()->dirigenza() && $pagelline->whereNull('pubblicata_il')->count() > 1)<x-azione :url="route('pagelline.pubblicaTutte')" conferma="Pubblicare tutte le bozze? Genitori e studenti riceveranno un avviso." classe="btn btn-outline-primary btn-sm">Pubblica tutte le bozze</x-azione>@endif
        @if ($classi->isNotEmpty())<button type="button" class="btn btn-primary btn-sm" data-modale="#modale-pagellina">Nuova pagellina</button>@endif
    </x-slot:azioni>
    <p>Voti e presenze a metà periodo, con le note del Consiglio di classe. Genitori e studenti la leggono e ne confermano la lettura. Non sostituisce la pagella.</p>
    <x-tabella :colonne="['Classe', 'Pagellina', 'Voti fino al', 'Stato']" vuoto="Nessuna pagellina.">
        @foreach ($pagelline as $p)<tr><td>{{ $p->classe->nome }}</td><td><a href="{{ route('pagelline.show', $p) }}">{{ $p->titolo }}</a><br><small class="text-secondary">{{ $p->periodo->nome }}</small></td><td>@giorno($p->al)</td><td>{{ $p->pubblicata_il ? 'Pubblicata il '.$p->pubblicata_il->format('d/m/Y') : 'Bozza' }}</td></tr>@endforeach
    </x-tabella>
    <x-modale id="modale-pagellina" titolo="Nuova pagellina" :azione="route('pagelline.store')" salva="Prepara">
        <x-campo nome="titolo" etichetta="Titolo" valore="Pagellina" maxlength="120" col="col-md-7" required />
        <x-campo nome="al" etichetta="Voti fino al" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" col="col-md-5" required />
        <div class="col-12" data-gruppo-caselle><p class="mb-1"><strong>Classi</strong> @if ($classi->count() > 1)<button type="button" class="btn btn-link btn-xs p-0" data-tutti>Tutte le classi</button>@endif</p><div class="scelta-alunni">@foreach ($classi as $c)<label><input type="checkbox" name="classi[]" value="{{ $c->id }}" @checked($classi->count() === 1)> {{ $c->nome }}</label>@endforeach</div></div>
    </x-modale>
</x-layout>
