<x-layout :titolo="'Prospetti e stampe '.$classe->nome" :percorso="['Registro' => route('registro.index'), $classe->nome => route('registro.show', $classe)]">
    <x-scheda titolo="Assenze giorno per giorno">
        <p>Una tabella con studenti e giorni, per settimana o per mese, da stampare o esportare.</p>
        <a class="btn btn-primary btn-sm" href="{{ route('prospetti.assenze', $classe) }}">Settimana</a>
        <a class="btn btn-outline-primary btn-sm" href="{{ route('prospetti.assenze', [$classe, 'vista' => 'mese']) }}">Mese</a>
    </x-scheda>
    <x-scheda titolo="Assenze in un periodo">
        <p>Totali e materie per studente fra due date, con ore e percentuali.</p>
        <a class="btn btn-primary btn-sm" href="{{ route('prospetti.periodo', $classe) }}">Apri</a>
    </x-scheda>
    @if ($voti && $periodi->isNotEmpty())
        <x-scheda titolo="Pagellina">
            <p>I voti fino a oggi in tutte le materie, con assenze e ritardi. Non è un documento ufficiale. Per consegnarla alle famiglie, con la conferma di lettura, usa <a href="{{ route('pagelline.index') }}">Pagelline</a>.</p>
            <form method="get" action="{{ route('prospetti.pagellina', $classe) }}"><div class="row">
                <x-scelta nome="periodo" etichetta="Periodo" :opzioni="$periodi->filter(fn ($p) => $p->inizio->lte(today()))->pluck('nome', 'id')->all()" :valore="$corrente" />
                <x-scelta nome="alunno" etichetta="Studente" :opzioni="$alunni->pluck('nominativo', 'id')->all()" vuoto="Tutta la classe" />
            </div><button class="btn btn-primary btn-sm">Scarica il PDF</button></form>
        </x-scheda>
    @endif
</x-layout>
