<x-layout :titolo="$p->titolo.' - '.$p->classe->nome" :percorso="['Pagelline' => route('pagelline.index')]">
    <x-slot:azioni>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('pagelline.pdf', $p) }}">{{ $p->pubblicata_il ? 'PDF' : 'Anteprima PDF' }}</a>
        @if ($p->pubblicata_il)<x-azione :url="route('pagelline.ritira', $p)" conferma="Ritirare la pagellina? Le famiglie non la vedranno più." classe="btn btn-outline-primary btn-sm">Ritira</x-azione>
            <x-azione :url="route('pagelline.sollecita', $p)" conferma="Mandare un avviso a chi non ha ancora confermato?" classe="btn btn-primary btn-sm">Sollecita chi manca</x-azione>
        @else<x-azione :url="route('pagelline.destroy', $p)" metodo="delete" conferma="Eliminare questa pagellina?" classe="btn btn-outline-primary btn-sm">Elimina</x-azione>@endif
    </x-slot:azioni>
    @if ($p->pubblicata_il)
        <p>{{ $p->periodo->nome }}, voti fino al @giorno($p->al). Pubblicata il {{ $p->pubblicata_il->format('d/m/Y') }}.</p>
        <x-scheda titolo="Chi ha letto">@include('scrutini.chi-ha-letto', ['righe' => $letture])</x-scheda>
    @else
        <p>Finché è in bozza i voti si aggiornano dal registro. Alla pubblicazione si fermano e la pagellina arriva a genitori e studenti.</p>
        <form method="post" action="{{ route('pagelline.update', $p) }}">@csrf @method('put')
            <x-scheda titolo="Pagellina"><div class="row">
                <x-campo nome="titolo" etichetta="Titolo" :valore="$p->titolo" maxlength="120" col="col-md-8" required />
                <x-campo nome="al" etichetta="Voti fino al" tipo="date" :valore="$p->al" :max="today()->format('Y-m-d')" col="col-md-4" required />
                <x-area nome="testo" etichetta="Comunicazione per tutta la classe" :valore="$p->testo" maxlength="2000" />
            </div></x-scheda>
            <x-scheda titolo="Note del Consiglio"><p class="text-secondary">Facoltative. Ogni famiglia legge solo la propria.</p>
                <x-tabella :colonne="['Studente', 'Nota']" vuoto="Nessuno studente nella classe.">
                    @foreach ($alunni as $a)<tr><td>{{ $a->nominativo }}<br><small><a href="{{ route('pagelline.studente', [$p, $a]) }}">Anteprima<span class="visually-hidden"> di {{ $a->nominativo }}</span></a></small></td><td><textarea class="form-control" name="note[{{ $a->id }}]" rows="2" maxlength="1000" aria-label="Nota per {{ $a->nominativo }}">{{ old("note.$a->id", $note[$a->id] ?? '') }}</textarea></td></tr>@endforeach
                </x-tabella></x-scheda>
            <button class="btn btn-outline-primary" name="azione" value="salva">Salva la bozza</button> <button class="btn btn-primary" name="azione" value="pubblica">Salva e pubblica alle famiglie</button>
        </form>
    @endif
</x-layout>
