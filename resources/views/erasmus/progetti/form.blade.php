@use('App\Models\Erasmus\Progetto')
<x-layout :titolo="$p->exists ? 'Modifica il progetto' : 'Nuovo progetto'" :percorso="['Erasmus ed eTwinning' => route('erasmus.index')] + ($p->exists ? [$p->titolo => route('erasmus.progetti.show', $p)] : [])">
    <x-scheda><form method="post" action="{{ $p->exists ? route('erasmus.progetti.update', $p) : route('erasmus.progetti.store') }}">@csrf @if ($p->exists) @method('put') @endif
        <div class="row">
            <x-scelta nome="tipo" etichetta="Tipo" :opzioni="Progetto::TIPI" :valore="$p->tipo" required /><x-scelta nome="stato" etichetta="Stato" :opzioni="Progetto::STATI" :valore="$p->stato" required />
            <x-campo nome="titolo" etichetta="Titolo" :valore="$p->titolo" maxlength="200" col="col-12" required />
            <x-campo nome="codice" etichetta="Codice del progetto" :valore="$p->codice" maxlength="60" col="col-md-4" aiuto="Per esempio 2026-1-IT02-KA122-SCH-000…" /><x-campo nome="cup" etichetta="CUP" :valore="$p->cup" maxlength="15" col="col-md-4" /><x-campo nome="contributo" etichetta="Contributo assegnato (euro)" tipo="number" step="0.01" min="0" :valore="$p->contributo" col="col-md-4" />
            <x-campo nome="inizio" etichetta="Inizio" tipo="date" :valore="$p->inizio" col="col-md-4" /><x-campo nome="fine" etichetta="Fine" tipo="date" :valore="$p->fine" col="col-md-4" />
            <x-scelta nome="referente_id" etichetta="Docente responsabile" :opzioni="$docenti" :valore="$p->referente_id" vuoto="Nessuno in particolare" col="col-md-4" aiuto="Può gestire questo progetto anche se non è referente di istituto." />
            <x-area nome="descrizione" etichetta="Descrizione" :valore="$p->descrizione" maxlength="5000" /><x-area nome="obiettivi" etichetta="Obiettivi" :valore="$p->obiettivi" maxlength="5000" />
            <x-campo nome="twinspace" etichetta="Indirizzo del TwinSpace o del sito del progetto" tipo="url" :valore="$p->twinspace" maxlength="300" />
            @if ($minisiti->isNotEmpty())<x-scelta nome="minisito_id" etichetta="Minisito del progetto" :opzioni="$minisiti" :valore="$p->minisito_id" vuoto="Nessuno" />@endif
        </div><button class="btn btn-primary btn-sm">Salva</button></form></x-scheda>
</x-layout>
