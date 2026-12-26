<x-layout titolo="Nuovo anno scolastico">
    @if ($annullabile)
        <x-scheda titolo="L'anno {{ $corrente->nome }} è appena iniziato">
            <p>Se qualcosa non torna puoi ancora tornare all'anno precedente. Si può fare finché nel nuovo anno non ci sono firme, presenze, note, voti o scrutini.</p>
            @can('dirigente')<x-azione :url="route('passaggio.annulla')" classe="btn btn-outline-danger btn-sm" conferma="Tornare all'anno precedente? Le classi del nuovo anno restano in preparazione.">Annulla il passaggio</x-azione>@endcan
        </x-scheda>
    @endif
    <x-scheda titolo="Prepara il {{ $proposta['nome'] }}">
        <p>Il registro crea le classi del nuovo anno e propone dove andrà ogni studente in base agli scrutini. Finché non lo attivi, <strong>l'anno in corso non cambia</strong>: puoi iniziare quando vuoi e correggere tutto.</p>
        <form method="post" action="{{ route('passaggio.prepara') }}" class="pt-3">@csrf
            <div class="row">
                <x-campo nome="nome" etichetta="Anno scolastico" :valore="$proposta['nome']" pattern="\d{4}/\d{4}" col="col-md-3" required />
                <x-campo nome="inizio" etichetta="Inizio lezioni" tipo="date" :valore="$proposta['inizio']" col="col-md-3" required />
                <x-campo nome="fine_primo" etichetta="Fine del primo periodo" tipo="date" :valore="$proposta['fine_primo']" col="col-md-3" required />
                <x-campo nome="fine" etichetta="Fine lezioni" tipo="date" :valore="$proposta['fine']" col="col-md-3" required />
                <x-spunta nome="cattedre" etichetta="Riporta le cattedre dei docenti di ruolo" :valore="true" col="col-12" />
            </div>
            <p class="text-secondary">Le date sono quelle di quest'anno spostate di dodici mesi: correggile con il calendario regionale. Le ore dei docenti a tempo determinato restano scoperte.</p>
            <button class="btn btn-primary">Prepara il nuovo anno</button>
        </form>
    </x-scheda>
</x-layout>
