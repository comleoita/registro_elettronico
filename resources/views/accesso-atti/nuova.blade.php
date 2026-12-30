@use('App\Models\AccessoAtti')
<x-layout titolo="Nuova richiesta di accesso">
    <x-scheda>
        <form method="post" action="{{ route('accesso-atti.store') }}" enctype="multipart/form-data">@csrf
            <div class="row">
                <x-scelta nome="tipo" etichetta="Tipo di accesso" :opzioni="AccessoAtti::TIPI" valore="documentale" required />
                <x-campo nome="arrivata_il" etichetta="Data di arrivo" tipo="date" :valore="today()" :max="today()->format('Y-m-d')" required col="col-md-3" />
                <x-scelta nome="mezzo" etichetta="Arrivata con" :opzioni="AccessoAtti::MEZZI" valore="pec" col="col-md-3" />
                <x-campo nome="richiedente" etichetta="Richiedente" required maxlength="200" />
                <x-campo nome="email" etichetta="Email o PEC" tipo="email" maxlength="200" />
                <x-area nome="recapito" etichetta="Indirizzo e altri recapiti" righe="2" maxlength="500" />
                <x-scelta nome="alunno_id" etichetta="Riguarda uno studente (facoltativo)" :opzioni="$studenti" vuoto="Nessuno" col="col-12" />
                <x-campo nome="oggetto" etichetta="Documenti o dati richiesti" required maxlength="500" col="col-12" />
                <x-area nome="motivazione" etichetta="Motivazione scritta dal richiedente" righe="4" maxlength="5000" aiuto="Obbligatoria solo per l'accesso ai documenti (L. 241/1990). Per l'accesso civico non è dovuta e non viene conservata." />
                <div class="col-12"><div class="form-group"><label class="active" for="allegati">Richiesta e allegati</label><input type="file" name="allegati[]" id="allegati" class="form-control" multiple></div></div>
            </div>
            <button class="btn btn-primary">Registra</button> <a class="btn btn-outline-primary" href="{{ route('accesso-atti.index') }}">Annulla</a>
        </form>
    </x-scheda>
</x-layout>
